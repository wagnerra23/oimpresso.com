<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Events\TituloQuitacaoMudou;
use Modules\RecurringBilling\Events\InvoicePaid;
use Modules\RecurringBilling\Jobs\CancelarCobrancasDaFaturaPagaJob;
use Modules\RecurringBilling\Models\Invoice;

/**
 * US-RB-066 · Mensalidade recebida fora do banco (dinheiro, Pix direto) marca a fatura paga.
 *
 * A fatura gera o título `recurring:{fatura}` no Financeiro (US-RB-058). A baixa manual desse
 * título não mexia na fatura: ela ficava aberta/vencida, o `InvoicePaid` não saía e a NFS-e
 * automática não era emitida. Este listener escuta a porta pública do Financeiro
 * (`TituloQuitacaoMudou`) e:
 *  - título quitado → fatura `paid` + `InvoicePaid` uma vez;
 *  - o boleto que ela ainda tem em aberto cai no banco (US-FIN-103);
 *  - título que deixou de ser quitado (estorno) → fatura paga volta a `open`
 *    (vencida é derivada do vencimento, não é status gravado).
 *
 * VALOR (regra mestre) — o que grava e o que recusa:
 *  - só marca paga se o líquido baixado no título (centavos inteiros, estornos descontados,
 *    retenção incluída) cobre o valor BRUTO da fatura. O título nasce no bruto e a retenção
 *    entra como baixa própria, então a conta fecha no bruto. Baixou menos (parcial) → não marca;
 *  - o `InvoicePaid` leva o líquido baixado; não cria baixa, título nem saldo;
 *  - quitação sem dinheiro (agrupada em outra parcela, ou perda) não solta o `InvoicePaid`: ele emite
 *    nota. O da agrupada sai quando a parcela do agrupamento é recebida.
 *
 *  - título todo dado como perda → a fatura sai como perdida (`canceled` com `metadata.perda`), e não como
 *    paga: paga ela entrava no recebido e na comissão. Estornar a perda reabre a fatura (US-RB-079).
 *
 * Sem laço: a fatura paga pelo banco dispara `InvoicePaid`, que baixa o título
 * (BaixarTituloDaFaturaRecorrente); o título quitado volta aqui e acha a fatura já `paid` → nada.
 *
 * Tier 0 (ADR 0093): fatura lida com o business_id do evento. Falha vai para o log: a baixa no
 * Financeiro nunca cai por isto.
 */
final class MarcarFaturaPagaDoTitulo
{
    public function handle(TituloQuitacaoMudou $event): void
    {
        if ($event->quitado && $event->origemChave !== null) {
            $this->agrupadoRecebido($event);
        }
        if (! self::eDaFatura($event)) {
            return;
        }

        try {
            $event->quitado ? $this->marcarPaga($event) : $this->reabrir($event);
        } catch (\Throwable $e) {
            Log::error('recurringbilling.fatura: falha ao seguir a quitação do título', [
                'business_id' => $event->businessId, 'titulo_id' => $event->tituloId, 'erro' => $e->getMessage(),
            ]);
        }
    }

    /** @return string paga | ja_paga | perdida | valor_insuficiente | ignorado */
    public function marcarPaga(TituloQuitacaoMudou $event): string
    {
        if (! self::eDaFatura($event)) {
            return 'ignorado';
        }
        $biz = $event->businessId;

        [$status, $fatura] = DB::transaction(function () use ($biz, $event) {
            // SUPERADMIN: roda fora da sessão da empresa (fila/observer); filtra pelo business_id do evento.
            $fatura = Invoice::withoutGlobalScopes()->where('business_id', $biz)
                ->lockForUpdate()->find((int) $event->origemId);
            if ($fatura === null || in_array($fatura->status, ['canceled', 'refunded'], true)) {
                return ['ignorado', null];
            }
            if ($fatura->status === 'paid') {
                return ['ja_paga', null];
            }
            $meta = (array) $fatura->metadata;
            $perda = $event->perdaCentavos();
            if ($perda > 0 && $perda >= $event->baixadoCentavos()) {
                $fatura->forceFill(['status' => 'canceled', 'metadata' => ['perda' => ['em' => $event->data(), 'motivo' => 'Dada como perda no financeiro', 'centavos' => $perda]] + $meta])->save();

                return ['perdida', null];
            }
            if ($event->baixadoCentavos() < self::centavos((string) $fatura->getRawOriginal('valor'))) {
                return ['valor_insuficiente', null];
            }

            $fatura->forceFill(['status' => 'paid', 'pago_em' => $event->data().' 00:00:00']
                + ($event->semDinheiro() ? [] : $this->doBoletoJaPago($biz, (int) $fatura->id, $meta)))->save();

            return ['paga', $fatura];
        });

        // US-FIN-103: recebida por aqui, o boleto dela não pode seguir valendo no banco.
        if (in_array($status, ['paga', 'ja_paga'], true) && ! $event->semDinheiro()) {
            CancelarCobrancasDaFaturaPagaJob::seHouver($biz, (int) $event->origemId);
        }
        if ($status === 'valor_insuficiente') {
            Log::warning('recurringbilling.fatura: título quitado com menos que a fatura — não marcada paga', [
                'business_id' => $biz, 'titulo_id' => $event->tituloId, 'fatura_id' => $event->origemId,
            ]);
        }
        // Agrupada em outra parcela, ou perdida: não entrou dinheiro, e o InvoicePaid emite nota. Na
        // agrupada ele sai quando a parcela do agrupamento é recebida (agrupadoRecebido).
        if ($status === 'paga' && $fatura !== null && ! $event->semDinheiro()) {
            event(new InvoicePaid(
                businessId: $biz,
                invoiceRef: (string) $fatura->numero_documento,
                valor: $event->baixadoCentavos() / 100,
                paidAt: $event->data(),
            ));
        }

        return $status;
    }

    /**
     * O boleto já constava como pago e a conta seguia em aberto (a baixa automática estava desligada): quem recebe à mão
     * está lançando esse mesmo dinheiro. Marca a cobrança na fatura, e ela não conta como um segundo pagamento (US-FIN-103).
     *
     * @param  array<string, mixed>  $meta
     * @return array{metadata?: array<string, mixed>}
     */
    private function doBoletoJaPago(int $biz, int $faturaId, array $meta): array
    {
        $id = Schema::hasTable('fin_pagamentos_sem_destino') ? DB::table('cobrancas as c')->where('c.business_id', $biz)
            ->where('c.origem_type', 'invoice')->where('c.origem_id', $faturaId)->where('c.status', 'paga')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fin_titulo_baixas as b')->whereColumn('b.cobranca_id', 'c.id')->where('b.business_id', $biz))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fin_pagamentos_sem_destino as p')->whereColumn('p.cobranca_id', 'c.id')->where('p.business_id', $biz))
            ->orderBy('c.id')->value('c.id') : null;

        return $id === null ? [] : ['metadata' => [MarcarFaturaPagaDaCobranca::PAGA_PELA => (int) $id] + $meta];
    }

    /**
     * A parcela que juntou mensalidades foi recebida: agora sim cada fatura dela teve o dinheiro.
     * Agrupamento dentro de agrupamento desce até as mensalidades.
     */
    private function agrupadoRecebido(TituloQuitacaoMudou $event, int $nivel = 0): void
    {
        try {
            if ($nivel >= 5 || ($nivel === 0 && $event->semDinheiro())) {
                return;
            }
            foreach ($event->parcelasAgrupadas() as $parcela) {
                if (! self::eDaFatura($parcela)) {
                    $this->agrupadoRecebido($parcela, $nivel + 1);

                    continue;
                }
                // SUPERADMIN: roda fora da sessão da empresa; filtra pelo business_id do evento.
                $fatura = Invoice::withoutGlobalScopes()->where('business_id', $event->businessId)
                    ->where('status', 'paid')->find((int) $parcela->origemId);
                if ($fatura !== null) {
                    event(new InvoicePaid(
                        businessId: $event->businessId,
                        invoiceRef: (string) $fatura->numero_documento,
                        valor: $parcela->baixadoCentavos() / 100,
                        paidAt: $event->data(),
                    ));
                }
            }
        } catch (\Throwable $e) {
            Log::error('recurringbilling.fatura: falha ao avisar as mensalidades do agrupamento recebido', [
                'business_id' => $event->businessId, 'titulo_id' => $event->tituloId, 'erro' => $e->getMessage(),
            ]);
        }
    }

    /** @return string reaberta | nao_estava_paga | ignorado */
    public function reabrir(TituloQuitacaoMudou $event): string
    {
        if (! self::eDaFatura($event)) {
            return 'ignorado';
        }

        return DB::transaction(function () use ($event): string {
            // SUPERADMIN: idem — business_id do evento.
            $fatura = Invoice::withoutGlobalScopes()->where('business_id', $event->businessId)
                ->lockForUpdate()->find((int) $event->origemId);
            if ($fatura === null) {
                return 'ignorado';
            }
            if ($fatura->status === 'canceled' && isset($fatura->metadata['perda'])) {
                $fatura->forceFill(['status' => 'open', 'metadata' => array_diff_key((array) $fatura->metadata, ['perda' => 1])])->save();

                return 'reaberta';
            }
            if ($fatura->status !== 'paid') {
                return 'nao_estava_paga';
            }
            $fatura->forceFill(['status' => 'open', 'pago_em' => null])->save();

            return 'reaberta';
        });
    }

    /**
     * Só o título que a `TituloDaFatura` lançou: origem_chave exatamente `recurring:{fatura}`, fora da
     * empresa dona do SaaS. A empresa 1 tem ~25,8 mil títulos `recurring` do legado (origem_chave
     * nula, origem_id de outro sistema): 3.793 deles têm o origem_id igual ao id de alguma
     * rb_invoices, e só 653 do mesmo contato (medido em 2026-12-20). Sem esta trava a baixa à mão
     * de um título antigo marcaria paga a fatura de outro cliente e soltaria a nota.
     */
    public static function eDaFatura(TituloQuitacaoMudou $event): bool
    {
        return $event->origem === 'recurring'
            && $event->origemId !== null
            && $event->origemChave === 'recurring:'.$event->origemId
            && $event->businessId !== (int) config('app.saas_owner_business_id');
    }

    /** decimal(…,2) vindo do banco como texto ("123.45") → centavos, sem float. */
    private static function centavos(string $valor): int
    {
        $neg = str_starts_with($valor, '-');
        [$int, $dec] = array_pad(explode('.', ltrim($valor, '-')), 2, '0');
        $c = (int) $int * 100 + (int) str_pad(substr($dec, 0, 2), 2, '0');

        return $neg ? -$c : $c;
    }
}
