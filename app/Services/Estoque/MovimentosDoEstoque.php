<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Todo movimento de saldo da empresa numa consulta só: variação, filial, dia, hora, documento, tipo e quantidade com sinal (US-ESTOQUE-011).
 * As regras são as do extrato do produto (`ProductUtil::getVariationStockHistory`); o teste compara os dois.
 * Só lê. Tier 0 (ADR 0093): a empresa é sempre explícita.
 */
final class MovimentosDoEstoque
{
    /** Saídas para cliente ou para a produção: o que diz se a mercadoria gira. */
    public const CONSUMO = ['sell', 'production_sell'];

    /** Linha → tipos de lançamento com a situação que vale (nulo = qualquer) e a conta da quantidade. */
    private const PARTES = [
        ['transaction_sell_lines', 'id', ['sell' => 'final', 'sell_transfer' => 'final', 'production_sell' => 'final'], '-l.quantity'],
        ['purchase_lines', 'id', ['purchase' => 'received', 'purchase_transfer' => 'received', 'production_purchase' => 'received', 'opening_stock' => null], 'l.quantity'],
        ['purchase_lines', 'id', ['purchase_return' => null], '-l.quantity_returned'],
        ['purchase_lines', 'return_parent_id', ['purchase_return' => null], '-l.quantity_returned'],
        ['transaction_sell_lines', 'return_parent_id', ['sell_return' => null], 'l.quantity_returned'],
        ['stock_adjustment_lines', 'id', ['stock_adjustment' => null], '-l.quantity'],
    ];

    /** @param  list<int>|null  $filiais  nulo = todas */
    public function consulta(int $businessId, ?array $filiais = null): Builder
    {
        $uniao = null;
        foreach (self::PARTES as [$tabela, $chave, $tipos, $conta]) {
            $q = DB::table("$tabela as l")->join('transactions as t', "t.$chave", '=', 'l.transaction_id')->where('t.business_id', $businessId)
                ->where(function ($w) use ($tipos): void {
                    foreach ($tipos as $tipo => $situacao) {
                        $w->orWhere(fn ($x) => $x->where('t.type', $tipo)->when($situacao !== null, fn ($y) => $y->where('t.status', $situacao)));
                    }
                })
                // Cancelada, a venda sai da conta inteira: a devolução que ela teve antes também.
                ->when(array_key_exists('sell_return', $tipos), fn ($w) => $w->whereNotExists(fn ($v) => $v->from('transactions as v')->whereColumn('v.id', 't.return_parent_id')->where('v.status', 'cancelled')))
                ->when($filiais !== null, fn ($w) => $w->whereIn('t.location_id', $filiais))
                ->selectRaw("l.variation_id, t.location_id, DATE(t.transaction_date) as dia, t.transaction_date as quando, t.id as documento, t.type as tipo, $conta as qtd");
            $uniao = $uniao === null ? $q : $uniao->unionAll($q);
        }

        return DB::query()->fromSub($uniao, 'm');
    }
}
