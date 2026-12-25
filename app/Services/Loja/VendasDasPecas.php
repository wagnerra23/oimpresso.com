<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Quanto cada tamanho e cor vendeu, por loja e período, já sem o que voltou. É a conta que as telas de mais vendidas, de
 * previsão, de sortimento e do resumo dividem. Só lê.
 *
 *   peças = quantidade − devolvida, das vendas finalizadas; o valor é peças × preço da linha (com o desconto do item, sem o
 *   desconto dado no total da venda). A devolução volta para o dia da venda, como nos outros relatórios.
 *
 * Tier 0: venda, produto e loja da empresa recebida.
 */
final class VendasDasPecas
{
    /**
     * @param  list<int>  $lojas
     * @param  callable(Builder): mixed|null  $quais  filtro sobre `products as p`, `variations as v` e `transactions as t`
     */
    public function linhas(int $biz, array $lojas, CarbonInterface $de, CarbonInterface $ate, ?callable $quais = null): Builder
    {
        $q = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->join('variations as v', 'v.id', '=', 'l.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('t.business_id', $biz)->where('p.business_id', $biz)->where('t.type', 'sell')->where('t.status', 'final')->whereIn('t.location_id', $lojas)
            ->whereBetween('t.transaction_date', [$de->copy()->startOfDay(), $ate->copy()->endOfDay()])->whereNull('l.parent_sell_line_id')->where('p.type', '!=', 'modifier');
        if ($quais !== null) {
            $quais($q);
        }

        return $q;
    }

    /**
     * @param  list<int>  $lojas
     * @return array<int, array{pecas: float, valor: float}> por variação
     */
    public function porPeca(int $biz, array $lojas, CarbonInterface $de, CarbonInterface $ate, ?callable $quais = null): array
    {
        $saida = [];
        foreach ($this->linhas($biz, $lojas, $de, $ate, $quais)->groupBy('l.variation_id')->selectRaw('l.variation_id as v, SUM(l.quantity - l.quantity_returned) as pecas,
            SUM((l.quantity - l.quantity_returned) * l.unit_price_inc_tax) as valor')->get() as $r) {
            $saida[(int) $r->v] = ['pecas' => round((float) $r->pecas, 4), 'valor' => round((float) $r->valor, 2)];
        }

        return $saida;
    }
}
