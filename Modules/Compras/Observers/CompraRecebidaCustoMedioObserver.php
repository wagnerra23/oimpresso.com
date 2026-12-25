<?php

declare(strict_types=1);

namespace Modules\Compras\Observers;

use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Compras\Services\CustoMedioMovel;

/**
 * Compra recebida recalcula o custo médio móvel; compra que deixa de ser recebida estorna
 * (US-PROD-024 fase 2 · D5 da auditoria de 2026-11-05).
 *
 * Dispara quando uma compra nasce recebida, passa a recebida, sai de recebida ou é excluída, por
 * qualquer caminho (tela de compra, recebimento parcial, entrada por XML): é um observer do
 * Transaction, não do controller. Roda DEPOIS do commit, porque na hora do `created` as linhas da
 * compra ainda não existem e o estoque ainda não subiu.
 *
 * Desligado pela flag `compras.custo_medio_movel`: cancelamento com a flag desligada não estorna.
 * Nunca derruba a compra: erro vai para o log. Vale também para a devolução ao fornecedor. A edição que
 * não muda o total da compra não passa por aqui: quem avisa é `ProductUtil::createOrUpdatePurchaseLines`.
 */
final class CompraRecebidaCustoMedioObserver
{
    public function created(Transaction $tx): void
    {
        $this->talvezRegistrar($tx);
    }

    public function updated(Transaction $tx): void
    {
        $this->talvezRegistrar($tx, ! $tx->wasChanged('status') || $tx->status !== 'received');
    }

    public function deleted(Transaction $tx): void
    {
        $this->talvezEstornar($tx);
    }

    private function talvezRegistrar(Transaction $tx, bool $soSeJaConta = false): void
    {
        if (! in_array($tx->type, ['purchase', 'purchase_return'], true)) {
            return;
        }
        $id = (int) $tx->id;
        $this->depoisDoCommit((int) $tx->business_id, $id, fn (CustoMedioMovel $s) => $s->sincronizar($id, $soSeJaConta));
    }

    private function talvezEstornar(Transaction $tx): void
    {
        if (! in_array($tx->type, ['purchase', 'purchase_return'], true)) {
            return;
        }
        $id = (int) $tx->id;
        $biz = (int) $tx->business_id;
        $this->depoisDoCommit($biz, $id, fn (CustoMedioMovel $s) => $s->estornarEntrada($biz, $id));
    }

    private function depoisDoCommit(int $empresa, int $id, callable $acao): void
    {
        $servico = app(CustoMedioMovel::class);
        if (! $servico->ligado($empresa)) {
            return;
        }

        DB::afterCommit(function () use ($servico, $id, $acao) {
            try {
                $acao($servico);
            } catch (\Throwable $e) {
                Log::warning('custo médio móvel não recalculado', ['transaction_id' => $id, 'erro' => $e->getMessage()]);
            }
        });
    }
}
