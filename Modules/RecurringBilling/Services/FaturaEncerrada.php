<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\TituloDaMensalidade;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Lancamento;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Models\SubscriptionEvent;

/**
 * US-RB-079 — dois fins que a fatura não tinha: dada como perda, quando ninguém mais espera receber, e devolvida, quando
 * o cliente pagou e o valor volta. Nenhum dos dois move dinheiro: a perda fecha a conta a receber, e a devolução vira
 * crédito na próxima fatura ou uma conta a pagar que o financeiro paga. Cada um tem a sua função, desligada por padrão.
 */
final class FaturaEncerrada
{
    public function __construct(private readonly FuncoesDaMensalidade $funcoes, private readonly AssinaturaCobrancaService $cobrancas, private readonly TituloDaMensalidade $titulos) {}

    /**
     * A cobrança cai no banco primeiro; se ele não cancelar, a perda não vale, porque o cliente ainda poderia pagar. A conta a
     * receber fecha como perda junto com o cancelamento da fatura (`CancelarTituloDaFaturaRecorrente`). O banco é chamado fora
     * de transação: a cobrança que já caiu lá fica gravada como cancelada, mesmo que a seguinte falhe.
     */
    public function perder(int $businessId, int $faturaId, string $motivo, int $usuario): Invoice
    {
        $this->exigir($businessId, 'perda');
        [$f, $centavos] = DB::transaction(function () use ($businessId, $faturaId, $motivo, $usuario): array {
            $f = $this->travar($businessId, $faturaId);
            if (! in_array($f->status, ['open', 'overdue'], true) || $f->vencimento->gte(Carbon::today())) {
                throw new DomainException('Só fatura vencida e em aberto pode ser dada como perda.');
            }
            if (isset($f->metadata['no_acordo'])) {
                throw new DomainException('Esta fatura já virou acordo: a dívida está nas parcelas.');
            }
            if (($f->metadata['perda']['em'] ?? null) === now()->toDateString()) {
                throw new DomainException('A perda desta fatura já está sendo registrada.');
            }
            $centavos = FaturaEmAberto::devido($f);
            $f->update(['metadata' => ['perda' => ['em' => now()->toDateString(), 'motivo' => $motivo, 'por' => $usuario, 'centavos' => $centavos]] + (array) $f->metadata]);

            return [$f, $centavos];
        });
        try {
            $r = $this->cobrancas->cancelInvoice($businessId, $faturaId, 'ACERTOS');
        } catch (\Throwable $e) {
            report($e);
            $r = [];
        }
        if (! ($r['ok'] ?? false)) {
            DB::transaction(function () use ($businessId, $faturaId): void {
                $f = $this->travar($businessId, $faturaId);
                $f->update(['metadata' => array_diff_key((array) $f->metadata, ['perda' => 1])]);
            });
            throw new DomainException(($r['ja_paga'] ?? false)
                ? 'O cliente já pagou esta fatura, então ela não é perda. Assim que o aviso do banco chegar, ela aparece como paga.'
                : 'O banco não cancelou a cobrança desta fatura, e o cliente ainda poderia pagar. Cancele no banco e tente de novo.');
        }
        $this->registrar($f, sprintf('Fatura %s dada como perda, %s: %s.', $f->numero_documento, ContratoDaMensalidade::reais($centavos), $motivo), $usuario);

        return $f->refresh();
    }

    /**
     * @param  'credito'|'dinheiro'  $modo  crédito na próxima fatura, ou conta a pagar ao cliente
     * @return array{centavos: int, resta: int, espera: bool} resta: quanto da fatura ainda pode ser devolvido
     */
    public function devolver(int $businessId, int $faturaId, int $centavos, string $modo, string $motivo, int $usuario, ?string $envio = null): array
    {
        $this->exigir($businessId, 'devolucao');

        return DB::transaction(function () use ($businessId, $faturaId, $centavos, $modo, $motivo, $usuario, $envio): array {
            $f = $this->travar($businessId, $faturaId);
            if ($f->status !== 'paid') {
                throw new DomainException('Só fatura paga tem valor para devolver.');
            }
            $feitas = (array) ($f->metadata['devolucoes'] ?? []);
            $pago = FaturaEmAberto::devido($f);
            $resta = $pago - (int) array_sum(array_column($feitas, 'centavos'));
            foreach ($feitas as $d) {
                if ($envio !== null && ($d['envio'] ?? null) === $envio) {
                    return ['centavos' => (int) $d['centavos'], 'resta' => $resta, 'espera' => (bool) ($d['espera'] ?? false)];
                }
            }
            if ($centavos <= 0 || $centavos > $resta) {
                throw new DomainException($resta <= 0 ? 'Esta fatura já foi toda devolvida.' : 'O valor vai até '.ContratoDaMensalidade::reais($resta).'.');
            }
            // Crédito mexe na próxima fatura sem passar pelo financeiro: com a segunda aprovação ligada, espera outra pessoa.
            $espera = $modo === 'credito' && $this->funcoes->ligada($businessId, 'segunda_aprovacao');
            $feita = ['em' => now()->toDateString(), 'centavos' => $centavos, 'modo' => $modo, 'motivo' => $motivo, 'por' => $usuario, 'envio' => $envio, 'espera' => $espera];
            if ($modo === 'credito') {
                $contrato = Subscription::query()->where('business_id', $businessId)->find($f->subscription_id);
                if ($contrato === null || $contrato->status === 'canceled' || $contrato->cancelar_em !== null) {
                    throw new DomainException('O contrato não tem próxima fatura para receber o crédito. Devolva em dinheiro.');
                }
                $feita['lancamento'] = (int) Lancamento::create(['business_id' => $businessId, 'subscription_id' => $f->subscription_id, 'tipo' => 'credito', 'descricao' => "Devolução da fatura {$f->numero_documento}",
                    'valor_centavos' => $centavos, 'origem' => sprintf('acerto:devolucao:%d:%d', $f->id, count($feitas) + 1), 'created_by' => $usuario, 'aguarda_aprovacao' => $espera])->id;
            } else {
                $feita['conta_a_pagar'] = $this->titulos->aDevolver($businessId, $f->contact_id === null ? null : (int) $f->contact_id, $centavos, "Devolução da fatura {$f->numero_documento}: {$motivo}", (int) $f->id, $usuario);
            }
            $f->update(['metadata' => ['devolucoes' => [...$feitas, $feita]] + (array) $f->metadata]);
            $this->registrar($f, sprintf('Devolução de %s da fatura %s, %s: %s.', ContratoDaMensalidade::reais($centavos), $f->numero_documento, $modo === 'credito' ? 'em crédito na próxima' : 'em dinheiro, a pagar pelo financeiro', $motivo), $usuario);

            return ['centavos' => $centavos, 'resta' => $resta - $centavos, 'espera' => $espera];
        });
    }

    private function exigir(int $businessId, string $funcao): void
    {
        if (! $this->funcoes->ligada($businessId, $funcao)) {
            throw new DomainException('Função desligada nesta empresa: '.rtrim(FuncoesDaMensalidade::CATALOGO[$funcao], '.').'.');
        }
    }

    private function travar(int $businessId, int $id): Invoice
    {
        return Invoice::query()->where('business_id', $businessId)->lockForUpdate()->find($id) ?? throw new DomainException('Fatura não encontrada.');
    }

    private function registrar(Invoice $f, string $texto, int $usuario): void
    {
        if ($f->subscription_id !== null) {
            SubscriptionEvent::create(['business_id' => $f->business_id, 'subscription_id' => $f->subscription_id, 'kind' => SubscriptionEvent::KIND_CHARGE,
                'by_actor' => (string) (DB::table('users')->where('id', $usuario)->value('first_name') ?? 'sistema'), 'body' => $texto, 'occurred_at' => now()]);
        }
    }
}
