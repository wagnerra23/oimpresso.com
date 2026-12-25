<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\TransactionPayment;
use Illuminate\Support\Facades\DB;

/**
 * Quanto de um pagamento feito com o saldo da pessoa veio de devolução (vale-troca do cliente ou crédito com o fornecedor),
 * e quanto veio de dinheiro que ela adiantou (US-FIN-104). O saldo é um só no cadastro; a origem sai dos lançamentos, na
 * ordem em que foram gravados. O crédito da devolução é usado antes do adiantamento, como em `CreditoDoCliente::consumir`.
 */
final class CreditoDeDevolucao
{
    public function parteDoPagamento(TransactionPayment $tp): float
    {
        $pessoa = (int) $tp->payment_for;
        $biz = (int) $tp->business_id;
        // Lido cru: o tipo do modelo não conhece 'advance', e no evento da criação o valor original ainda está vazio.
        if (($tp->getAttributes()['method'] ?? null) !== 'advance' || $pessoa === 0 || $biz === 0) {
            return 0.0;
        }
        $linhas = DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')
            ->where('p.business_id', $biz)->where('t.business_id', $biz)->where('p.payment_for', $pessoa)->where('p.method', 'advance')
            ->where('p.id', '<', $tp->id)->orderBy('p.id')->get(['t.type', 'p.created_at',
                DB::raw('p.amount + COALESCE(p.acrescimo_multa, 0) + COALESCE(p.acrescimo_juros, 0) as amount')]); // multa e juros também gastam o vale
        if (! $linhas->contains(fn (object $l) => in_array($l->type, ['sell_return', 'purchase_return'], true))) {
            return 0.0;
        }
        // O crédito que venceu saiu do saldo sem virar pagamento.
        $fatos = $linhas->map(fn (object $l) => [(string) $l->created_at, in_array($l->type, ['sell_return', 'purchase_return'], true) ? (float) $l->amount : -1 * (float) $l->amount])
            ->concat(DB::table('cliente_creditos')->where('business_id', $biz)->where('contact_id', $pessoa)->whereNotNull('vencido_em')->get(['vencido_em', 'vencido'])
                ->map(fn (object $c) => [(string) $c->vencido_em, -1 * (float) $c->vencido]));
        $vale = 0.0;
        foreach ($fatos->sortBy(fn (array $f) => $f[0])->values() as [, $valor]) {
            $vale = max(0.0, round($vale + $valor, 4));
        }

        return round(min($vale, (float) $tp->amount), 4);
    }
}
