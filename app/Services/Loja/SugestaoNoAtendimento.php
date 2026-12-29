<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;

/**
 * O que ajuda a vendedora com a cliente na frente (IA-M01 e IA-M05). Conta simples sobre as vendas da empresa, sem IA:
 *
 *  - combina: peças que saíram na mesma venda da peça escolhida, em pelo menos 2 vendas dos últimos 6 meses, e que têm
 *    saldo na loja. Sem histórico, as da mesma coleção e de outra categoria;
 *  - tamanho: o que a cliente levou e não devolveu nos últimos 2 anos, na mesma categoria da peça; sem compra parecida,
 *    vale o da ficha dela.
 *
 * Só lê. Tier 0: venda, peça e cliente da empresa recebida.
 */
final class SugestaoNoAtendimento
{
    private const DIAS = 180;

    private const VENDAS_MINIMAS = 2;

    private const LIMITE = 8;

    /** @param  list<int>  $lojas @return array{base: string, pecas: list<array{product_id: int, peca: string, vendas: int|null, tamanhos: list<string>}>} */
    public function combina(int $biz, int $produto, array $lojas): array
    {
        $juntas = DB::table('transaction_sell_lines as a')->join('transactions as t', 't.id', '=', 'a.transaction_id')->join('transaction_sell_lines as b', 'b.transaction_id', '=', 'a.transaction_id')
            ->join('products as p', 'p.id', '=', 'b.product_id')->where('t.business_id', $biz)->where('p.business_id', $biz)->where('t.type', 'sell')->where('t.status', 'final')
            ->where('t.transaction_date', '>=', now()->subDays(self::DIAS))->where('a.product_id', $produto)->where('b.product_id', '<>', $produto)->whereNull('b.parent_sell_line_id')
            ->whereRaw('a.quantity > a.quantity_returned AND b.quantity > b.quantity_returned')->whereNull('p.deleted_at')->where('p.is_inactive', 0)->where('p.not_for_selling', 0)->where('p.type', '!=', 'modifier')
            ->groupBy('b.product_id')->havingRaw('vendas >= ?', [self::VENDAS_MINIMAS])->orderByDesc('vendas')->orderBy('b.product_id')->limit(40)
            ->selectRaw('b.product_id as id, COUNT(DISTINCT t.id) as vendas')->pluck('vendas', 'id')->all();
        $achadas = $this->comSaldo($biz, array_keys($juntas), $lojas);
        if ($achadas !== []) {
            usort($achadas, fn ($x, $y) => $juntas[$y['product_id']] <=> $juntas[$x['product_id']]);

            return ['base' => 'vendas', 'pecas' => array_map(fn ($p) => ['product_id' => $p['product_id'], 'peca' => $p['peca'], 'vendas' => (int) $juntas[$p['product_id']], 'tamanhos' => $p['tamanhos']], array_slice($achadas, 0, self::LIMITE))];
        }
        $peca = DB::table('products')->where('business_id', $biz)->where('id', $produto)->first(['colecao', 'category_id']);
        if ($peca === null || (string) $peca->colecao === '' || $peca->category_id === null) {
            return ['base' => 'nada', 'pecas' => []];
        }
        $ids = DB::table('products')->where('business_id', $biz)->where('colecao', $peca->colecao)->where('category_id', '<>', $peca->category_id)->whereNull('deleted_at')
            ->where('is_inactive', 0)->where('not_for_selling', 0)->orderByDesc('id')->limit(60)->pluck('id')->all();
        $achadas = array_slice($this->comSaldo($biz, $ids, $lojas), 0, self::LIMITE);

        return ['base' => $achadas === [] ? 'nada' : 'colecao', 'pecas' => array_map(fn ($p) => $p + ['vendas' => null], $achadas)];
    }

    /** @return array{tamanho: string|null, porque: string, voltou: list<string>} */
    public function tamanho(int $biz, int $cliente, int $produto): array
    {
        $peca = DB::table('products')->where('business_id', $biz)->where('id', $produto)->first(['category_id', 'sub_category_id']);
        $compras = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('variations as v', 'v.id', '=', 'l.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('t.business_id', $biz)->where('t.contact_id', $cliente)->where('t.type', 'sell')->where('t.status', 'final')->where('t.transaction_date', '>=', now()->subYears(2))
            ->where('p.category_id', $peca?->category_id)->orderBy('t.transaction_date')->get(['l.product_id', 'v.name', 'l.quantity', 'l.quantity_returned']);
        $grade = DB::table('variations')->where('product_id', $produto)->whereNull('deleted_at')->pluck('name')->map(fn ($n) => mb_strtoupper(TamanhoECor::separar((string) $n)[0]))->filter()->unique()->all();
        $ficou = $voltou = [];
        foreach ($compras as $c) {
            $tamanho = mb_strtoupper(TamanhoECor::separar((string) $c->name)[0]);
            if ($tamanho === '' || ! in_array($tamanho, $grade, true)) {
                continue; // numeração que esta peça não tem
            }
            if ((float) $c->quantity > (float) $c->quantity_returned) {
                $ficou[$tamanho] = ($ficou[$tamanho] ?? 0) + 1;
            }
            if ((float) $c->quantity_returned > 0 && (int) $c->product_id === $produto) {
                $voltou[$tamanho] = $tamanho;
            }
        }
        // Empate: o que ela comprou por último (a lista está em ordem de data).
        $melhor = null;
        foreach ($ficou as $tamanho => $vezes) {
            if ($melhor === null || $vezes >= $ficou[$melhor]) {
                $melhor = (string) $tamanho;
            }
        }
        if ($melhor !== null) {
            $n = $ficou[$melhor];

            return ['tamanho' => $melhor, 'porque' => $n === 1 ? 'Ela comprou 1 peça parecida neste tamanho e ficou com ela.' : "Ela comprou {$n} vezes peça parecida neste tamanho e não devolveu.", 'voltou' => array_values($voltou)];
        }
        $ficha = DB::table('contacts')->where('business_id', $biz)->where('id', $cliente)->first(['tamanho_blusa', 'tamanho_calca', 'tamanho_calcado']);
        $daFicha = array_values(array_unique(array_filter(array_map(fn ($t) => mb_strtoupper(trim((string) $t)), (array) $ficha), fn ($t) => $t !== '' && in_array($t, $grade, true))));

        // Dois tamanhos da ficha servem nesta grade (blusa 40 e calça 42): não dá para saber qual é.
        return count($daFicha) === 1 ? ['tamanho' => $daFicha[0], 'porque' => 'É o tamanho anotado na ficha dela.', 'voltou' => array_values($voltou)]
            : ['tamanho' => null, 'porque' => 'Ela ainda não comprou peça parecida, e a ficha não diz o tamanho para esta peça.', 'voltou' => array_values($voltou)];
    }

    /** @return list<array{product_id: int, peca: string, tamanhos: list<string>}> na ordem do nome, só com saldo nas lojas */
    private function comSaldo(int $biz, array $produtos, array $lojas): array
    {
        $pecas = [];
        foreach (DB::table('variation_location_details as d')->join('variations as v', 'v.id', '=', 'd.variation_id')->join('products as p', 'p.id', '=', 'd.product_id')->where('p.business_id', $biz)
            ->whereIn('p.id', $produtos ?: [0])->whereIn('d.location_id', $lojas)->whereNull('v.deleted_at')->groupBy('p.id', 'p.name', 'v.id', 'v.name')->havingRaw('SUM(d.qty_available) > 0')
            ->orderBy('p.name')->orderBy('v.id')->get(['p.id', 'p.name', 'v.name as grade']) as $l) {
            $pecas[(int) $l->id] ??= ['product_id' => (int) $l->id, 'peca' => (string) $l->name, 'tamanhos' => []];
            $pecas[(int) $l->id]['tamanhos'][] = $l->grade === 'DUMMY' ? 'Único' : (string) $l->grade;
        }

        return array_values($pecas);
    }
}
