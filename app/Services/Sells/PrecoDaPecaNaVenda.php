<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Contracts\Grafica\PrecoPorMedida;
use App\Services\Loja\CompraDaFuncionaria;
use App\Services\Loja\PedidoPorGrade;
use App\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Quanto custa hoje cada peça desta venda, antes de qualquer desconto da vendedora (UC-VLOJ-634 a 639). É contra este preço
 * que o preço digitado é medido.
 *
 * O que a loja baixou não é desconto dela: a tabela escolhida na venda, o preço por quantidade, a promoção do dia, o desconto
 * do grupo do cliente e o preço da funcionária. Só lê.
 */
final class PrecoDaPecaNaVenda
{
    public function __construct(private readonly PedidoPorGrade $grade, private readonly PrecoPorMedida $medida) {}

    /**
     * @param  list<array<string, mixed>>  $itens
     * @param  array<string, mixed>  $input  o pedido da tela
     * @param  array<int, array{preco: float, ...}>  $promocoes  de `PromocaoNoCaixa::naVenda`
     * @param  callable(mixed): float  $n  o `num_uf` de quem grava
     * @return array<int, float> posição do item => preço, na mesma unidade e no mesmo campo (`unit_price`) que a tela manda. Item
     *                           sem preço para comparar (material por medida, peça de outra empresa) não vem.
     */
    public function precos(int $biz, array $itens, array $input, array $promocoes, ?Transaction $antes, callable $n): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn ($i) => (int) ($i['variation_id'] ?? 0), $itens))));
        if ($ids === []) {
            return [];
        }
        $cliente = (int) (($input['contact_id'] ?? 0) ?: ($antes?->contact_id ?? 0));
        $tabela = (int) (($input['price_group'] ?? 0) ?: (($input['default_price_group'] ?? 0) ?: ($antes?->selling_price_group_id ?? 0)));
        $tabela = $tabela > 0 ? (int) DB::table('selling_price_groups')->where('business_id', $biz)->where('id', $tabela)->value('id') : 0;
        $pecas = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variation_group_prices as g', fn ($j) => $j->on('g.variation_id', '=', 'v.id')->where('g.price_group_id', '=', $tabela))
            ->where('p.business_id', $biz)->whereIn('v.id', $ids)
            ->get(['v.id', 'v.product_id', 'v.default_sell_price', 'v.sell_price_inc_tax', 'v.updated_at', 'g.price_inc_tax', 'g.price_type', 'g.updated_at as tabela_em'])->keyBy('id');
        $gravadas = $antes === null ? collect() : DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $biz)->where('t.id', $antes->id)->get(['l.id', 'l.unit_price_before_discount', 'l.discount_id', 'l.created_at'])->keyBy('id');
        $daFaixa = $this->grade->pctPorPeca($biz, $itens, $n);
        // Grupo com percentual negativo baixa o preço; grupo por tabela já vem em `price_group`.
        $grupo = min(0.0, (float) (DB::table('contacts as c')->join('customer_groups as g', 'g.id', '=', 'c.customer_group_id')->where('c.business_id', $biz)
            ->where('c.id', $cliente)->where(fn ($q) => $q->whereNull('g.price_calculation_type')->orWhere('g.price_calculation_type', 'percentage'))->value('g.amount') ?? 0));
        $daFuncionaria = $this->daFuncionaria($biz, (int) (($input['location_id'] ?? 0) ?: ($antes?->location_id ?? 0)), $cliente, $ids);

        // Só a peça ligada a material de verdade tem preço por medida; o campo na linha, sozinho, não dispensa a conferência.
        $porMedida = empty($input['producao_linhas']) ? [] : ($this->medida->catalogo($biz)['materiais'] ?? []);

        $saida = [];
        foreach ($itens as $i => $item) {
            $id = (int) ($item['variation_id'] ?? 0);
            $v = $pecas->get($id);
            if ($v === null || (isset($porMedida[(int) $v->product_id]) && ! empty(((array) $input['producao_linhas'])[$i]))) {
                continue;
            }
            $mult = AlcadaDaVenda::multiplicador($item);
            $digitado = $n($item['unit_price'] ?? 0) / $mult;
            $linha = $gravadas->get((int) ($item['transaction_sell_lines_id'] ?? 0));
            // Linha que já estava na venda pelo preço da promoção, ou cujo preço a loja mudou depois: vale o que foi gravado.
            if ($linha !== null && abs($digitado - (float) $linha->unit_price_before_discount) <= 0.01
                && ($linha->discount_id !== null || (string) max($v->updated_at, $v->tabela_em) > (string) $linha->created_at)) {
                $saida[$i] = $digitado * $mult;

                continue;
            }
            $deLoja = (float) $v->sell_price_inc_tax;
            $preco = $v->price_inc_tax === null ? $deLoja
                : ($v->price_type === 'percentage' ? ((float) $v->price_inc_tax * $deLoja / 100 ?: $deLoja) : (float) $v->price_inc_tax);
            $preco = $preco * (100 - ($daFaixa[$id] ?? 0.0)) / 100;
            $preco = min($preco, isset($promocoes[$id]) ? (float) $promocoes[$id]['preco'] : $preco) * (100 + $grupo) / 100;
            $preco = min($preco, $daFuncionaria[$id] ?? $preco);
            // A tela antiga manda `unit_price` sem o imposto da peça.
            if ($n($item['item_tax'] ?? 0) > 0 && $deLoja > 0 && (float) $v->default_sell_price > 0) {
                $preco *= min(1.0, (float) $v->default_sell_price / $deLoja);
            }
            $saida[$i] = round($preco, 2) * $mult;
        }

        return $saida;
    }

    /** @param list<int> $variacoes @return array<int, float> */
    private function daFuncionaria(int $biz, int $loja, int $cliente, array $variacoes): array
    {
        $compra = app(CompraDaFuncionaria::class); // Só aqui: ela depende da condicional, que depende da alçada.
        $f = $cliente > 0 && $compra->ligada($biz) ? DB::table('loja_funcionarias')->where('business_id', $biz)->where('contact_id', $cliente)->first() : null;

        return $f === null ? [] : array_map(fn (array $p) => $p['dela'], $compra->precos($biz, $loja, $f, $variacoes));
    }
}
