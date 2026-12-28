<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use App\Transaction;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;

/**
 * Função `cobranca`: uma OS com mais de uma conta. Etapa: "SO-{id}-E{n}". Franquia: "SO-{id}-F".
 * Complemento da seguradora: "SO-{id}-C{n}". Glosa repassada ao cliente: "SO-{id}-G{n}".
 * A soma das contas é sempre o total da OS.
 */
final class CobrancaDaOs
{
    public function __construct(private readonly VendaDaOsOficina $venda, private readonly FichaDaOs $ficha) {}

    /** Cobra já os itens prontos de uma OS longa. O que foi cobrado não entra de novo na conclusão. @param list<int> $itens */
    public function etapa(ServiceOrder $os, array $itens, int $userId): Transaction
    {
        return DB::transaction(function () use ($os, $itens, $userId): Transaction {
            $os = ServiceOrder::query()->where('business_id', $os->business_id)->lockForUpdate()->findOrFail($os->id);
            if ($os->itensFechados()) {
                throw new RegraDaOficina('Esta OS já foi concluída ou cancelada.');
            }
            if ($this->ficha->os($os)->seguradora_id !== null) {
                throw new RegraDaOficina('OS de seguradora é cobrada inteira, na conclusão.');
            }
            $livres = $this->ficha->itens($os)->filter(fn ($p) => $p->ficha->cobrado_em === null)->pluck('item.id')->map(fn ($id) => (int) $id)->all();
            if ($itens === [] || array_diff($itens, $livres) !== []) {
                throw new RegraDaOficina('Escolha itens desta OS que ainda não foram cobrados.');
            }
            $venda = $this->venda->criar($os, $this->dados($os, $this->referencia($os, 'E'), $os->clienteDaCobranca(), $userId), $itens);
            DB::table('oficina_os_item_fichas')->where('business_id', $os->business_id)->whereIn('item_id', $this->garantirFichas($os, $itens))
                ->update(['cobrado_em' => $venda->id, 'updated_at' => now()]);

            return $venda;
        });
    }

    /** Conclusão: o que falta cobrar e, com seguradora, a franquia numa conta do cliente. */
    public function concluir(ServiceOrder $os, array $dados): Transaction
    {
        $etapas = $this->ficha->itens($os)->pluck('ficha.cobrado_em');
        if ($etapas->isNotEmpty() && ! $etapas->contains(null)) {
            return Transaction::query()->where('business_id', $os->business_id)->findOrFail($etapas->max()); // tudo já cobrado por etapa
        }
        $ficha = $this->ficha->os($os);
        if ($ficha->seguradora_id === null) {
            return $this->venda->criar($os, $dados);
        }
        $franquia = round((float) $ficha->franquia, 2);
        $total = round((float) $os->total_items, 2);
        if ($franquia > $total) {
            throw new RegraDaOficina('A franquia é maior que o total da OS: cobre direto do cliente.');
        }
        $venda = $this->venda->criar($os, ['contact_id' => (int) $ficha->seguradora_id] + $dados);
        if ($franquia > 0) {
            $this->abater($venda, $franquia);
            $this->contaSimples($os, "SO-{$os->id}-F", (int) $os->clienteDaCobranca(), 'Franquia do seguro', $franquia, (int) $dados['created_by']);
        }
        $this->repetirGlosas($os, $venda, (int) $dados['created_by']);

        return $venda;
    }

    /** OS reaberta e concluída de novo: o que a seguradora já tinha recusado continua recusado. */
    private function repetirGlosas(ServiceOrder $os, Transaction $venda, int $userId): void
    {
        foreach ($this->ficha->eventos((int) $os->business_id, ['service_order_id' => (int) $os->id, 'tipo' => 'glosa']) as $g) {
            $valor = round(min((float) $g->dados['valor'], (float) $venda->final_total), 2);
            $valor <= 0 ?: $this->aplicarGlosa($os, $venda, $valor, (string) $g->dados['quem_paga'], $userId);
        }
    }

    private function aplicarGlosa(ServiceOrder $os, Transaction $venda, float $valor, string $quemPaga, int $userId): void
    {
        $this->abater($venda, $valor);
        if ($quemPaga === 'cliente') {
            $this->contaSimples($os, $this->referencia($os, 'G'), (int) $os->clienteDaCobranca(), 'Valor não coberto pelo seguro', $valor, $userId);
        }
    }

    /** A seguradora pediu ou aceitou serviço a mais depois da conclusão. */
    public function complemento(ServiceOrder $os, string $descricao, float $valor, int $userId): Transaction
    {
        $this->exigirSeguradoraCobrada($os);

        return $this->contaSimples($os, $this->referencia($os, 'C'), (int) $this->ficha->os($os)->seguradora_id, mb_substr($descricao, 0, 190), $valor, $userId);
    }

    /** A seguradora pagou a menos. `cliente` leva a diferença para o cliente; `oficina` assume a perda. */
    public function glosa(ServiceOrder $os, float $valor, string $quemPaga, string $motivo, int $userId): void
    {
        DB::transaction(function () use ($os, $valor, $quemPaga, $motivo, $userId): void {
            $venda = $this->exigirSeguradoraCobrada($os);
            $pago = (float) DB::table('transaction_payments')->where('business_id', $os->business_id)->where('transaction_id', $venda->id)->sum('amount');
            if ($valor <= 0 || $valor > round((float) $venda->final_total - $pago, 2)) {
                throw new RegraDaOficina('A glosa não pode passar do que a seguradora ainda deve nesta OS.');
            }
            $this->aplicarGlosa($os, $venda, $valor, $quemPaga, $userId);
            $this->ficha->evento((int) $os->business_id, 'glosa', ['valor' => $valor, 'quem_paga' => $quemPaga, 'motivo' => $motivo], (int) $os->id);
        });
    }

    private function exigirSeguradoraCobrada(ServiceOrder $os): Transaction
    {
        $venda = $os->transaction_id === null ? null : Transaction::query()->where('business_id', $os->business_id)->where('status', 'final')->lockForUpdate()->find($os->transaction_id);
        if ($venda === null || $this->ficha->os($os)->seguradora_id === null) {
            throw new RegraDaOficina('Só vale para OS de seguradora já concluída.');
        }

        return $venda;
    }

    /** Desconto fixo na conta: a soma das linhas fica como estava e o total cai. O título acompanha pelo observer do Financeiro. */
    private function abater(Transaction $venda, float $valor): void
    {
        $venda->discount_type = 'fixed';
        $venda->discount_amount = round((float) $venda->discount_amount + $valor, 2);
        $venda->final_total = round((float) $venda->final_total - $valor, 2);
        $venda->save();
    }

    private function contaSimples(ServiceOrder $os, string $ref, int $contactId, string $rotulo, float $valor, int $userId): Transaction
    {
        $local = app(EstoqueDaOs::class)->localDaOs($os);

        return Transaction::create($this->dados($os, $ref, $contactId, $userId) + [
            'invoice_no' => $this->venda->numero((int) $os->business_id, $local), 'location_id' => $local, 'total_before_tax' => 0, 'final_total' => round($valor, 2),
            'additional_expense_key_1' => $rotulo, 'additional_expense_value_1' => round($valor, 2),
        ]);
    }

    private function dados(ServiceOrder $os, string $ref, ?int $contactId, int $userId): array
    {
        if ($contactId === null) {
            throw new RegraDaOficina('A OS está sem cliente: informe o cliente para cobrar.');
        }

        return ['business_id' => $os->business_id, 'contact_id' => $contactId, 'type' => 'sell', 'status' => 'final', 'sub_type' => null,
            'payment_status' => 'due', 'source' => 'oficina', 'os_ref' => $ref, 'transaction_date' => now(), 'created_by' => $userId];
    }

    private function referencia(ServiceOrder $os, string $letra): string
    {
        $n = Transaction::query()->where('business_id', $os->business_id)->where('os_ref', 'like', "SO-{$os->id}-{$letra}%")->count() + 1;

        return "SO-{$os->id}-{$letra}{$n}";
    }

    /** @param list<int> $itens @return list<int> */
    private function garantirFichas(ServiceOrder $os, array $itens): array
    {
        foreach ($this->ficha->itens($os) as $p) {
            if (in_array((int) $p->item->id, $itens, true) && $p->ficha->id === null) {
                $this->ficha->salvarItem($p->item, []);
            }
        }

        return $itens;
    }
}
