<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Dividir a compra que chegou num lugar (o centro, a matriz) entre as lojas, por tamanho e cor (chave `distribuir_compra`).
 * Só lê e sugere; quem grava é a transferência de sempre, uma por loja.
 *
 *   para dividir = o que a compra trouxe − devolvido − já dividido desta compra, e nunca mais que o saldo livre da origem.
 *
 * Duas sugestões, em peças inteiras:
 *  - `vendas`: na proporção do que cada loja vendeu do tamanho em 60 dias (sem venda dele, do produto; sem venda nenhuma,
 *    partes iguais). A loja que recebeu a compra entra na conta com o que ela vende, e a parte dela fica;
 *  - `minimo`: completa até o máximo quem está no mínimo ou abaixo, começando por quem falta mais.
 */
final class DistribuirCompra
{
    public const REGRA = 'distribuir_compra';

    public const DIAS = 60;

    public function __construct(private readonly SaldosDaRede $saldos) {}

    /**
     * @param  list<int>  $lojas
     * @return list<array{id: int, ref: string, fornecedor: string, loja: string, data: string, pecas: float, divididas: float}>
     */
    public function compras(int $businessId, array $lojas): array
    {
        $divididas = $this->divididas($businessId)->whereColumn('d.compra_id', 't.id')->selectRaw('COALESCE(SUM(l.quantity), 0)');

        return DB::table('transactions as t')->join('purchase_lines as p', 'p.transaction_id', '=', 't.id')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->leftJoin('business_locations as b', 'b.id', '=', 't.location_id')
            ->where('t.business_id', $businessId)->where('t.type', 'purchase')->where('t.status', 'received')->whereIn('t.location_id', $lojas)->where('t.transaction_date', '>=', now()->subDays(120))
            ->groupBy('t.id', 't.ref_no', 't.transaction_date', 'c.name', 'c.supplier_business_name', 'b.name')->orderByDesc('t.transaction_date')->orderByDesc('t.id')->limit(100)
            ->select('t.id', 't.ref_no', 't.transaction_date', 'c.name', 'c.supplier_business_name', 'b.name as loja', DB::raw('SUM(p.quantity - p.quantity_returned) as pecas'))->selectSub($divididas, 'divididas')->get()
            ->map(fn (object $t) => ['id' => (int) $t->id, 'ref' => (string) $t->ref_no, 'fornecedor' => (string) ($t->supplier_business_name ?: $t->name), 'loja' => (string) $t->loja,
                'data' => substr((string) $t->transaction_date, 0, 10), 'pecas' => (float) $t->pecas, 'divididas' => (float) $t->divididas])->all();
    }

    /**
     * @param  array<int, string>  $lojas  as do usuário
     * @return array<string, mixed>|null
     */
    public function detalhe(int $businessId, array $lojas, int $compraId): ?array
    {
        $compra = DB::table('transactions')->where('business_id', $businessId)->where('type', 'purchase')->where('status', 'received')->where('id', $compraId)->first(['id', 'ref_no', 'location_id']);
        if ($compra === null || ! isset($lojas[(int) $compra->location_id])) {
            return null;
        }
        $origem = (int) $compra->location_id;
        $chegou = DB::table('purchase_lines')->where('transaction_id', $compraId)->groupBy('variation_id')->selectRaw('variation_id, SUM(quantity - quantity_returned) as q')->pluck('q', 'variation_id');
        $ja = $this->divididas($businessId)->where('d.compra_id', $compraId)->groupBy('l.variation_id')->selectRaw('l.variation_id, SUM(l.quantity) as q')->pluck('q', 'variation_id');
        $rede = $this->saldos->ler($businessId, array_keys($lojas), self::DIAS, fn ($q) => $q->whereIn('v.id', $chegou->keys()));
        $regras = DB::table('loja_minimo_maximo')->where('business_id', $businessId)->whereIn('variation_id', $chegou->keys())->get()->groupBy('variation_id')
            ->map(fn ($r) => $r->keyBy('location_id'));
        $vendasDoProduto = [];
        foreach ($rede as $peca) {
            foreach ($peca['lojas'] as $loja => $x) {
                $vendasDoProduto[$peca['produto']][$loja] = ($vendasDoProduto[$peca['produto']][$loja] ?? 0.0) + max(0.0, $x['vendeu']);
            }
        }

        // US-ESTOQUE-020: não se sugere mandar para o local que não vende. A loja que recebeu a compra fica na conta.
        $fora = array_diff_key(array_flip(app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($businessId)), [$origem => true]);
        $linhas = [];
        foreach ($rede as $id => $peca) {
            $trouxe = (float) $chegou[$id];
            $tem = max(0.0, min($trouxe - (float) ($ja[$id] ?? 0), $peca['lojas'][$origem]['livre']));
            $destinos = array_diff_key($peca['lojas'], [$origem => true]);
            $linhas[] = ['variation_id' => $id, 'product_id' => $peca['produto'], 'produto' => $peca['nome'], 'grade' => $peca['grade'], 'sku' => $peca['sku'], 'unit_id' => $peca['unidade'], 'custo' => $peca['custo'],
                'chegou' => $trouxe, 'para_dividir' => $tem, 'ordem' => TamanhoECor::separar($peca['grade']),
                'lojas' => array_map(fn (array $x) => ['tem' => $x['saldo'], 'vem' => $x['chegando'], 'vendeu' => $x['vendeu']], $destinos),
                'vendas' => (object) array_diff_key($this->pelasVendas($tem, array_diff_key($peca['lojas'], $fora), array_diff_key($vendasDoProduto[$peca['produto']], $fora)), [$origem => true]),
                'minimo' => (object) $this->peloMinimo($tem, array_diff_key($destinos, $fora), $regras->get($id))];
        }
        usort($linhas, fn ($a, $b) => [$a['produto'], $a['product_id'], $a['ordem'][1], TamanhoECor::ordem($a['ordem'][0])] <=> [$b['produto'], $b['product_id'], $b['ordem'][1], TamanhoECor::ordem($b['ordem'][0])]);

        return ['id' => $compraId, 'ref' => (string) $compra->ref_no, 'origem' => ['id' => $origem, 'nome' => $lojas[$origem]], 'temMinimo' => $regras->isNotEmpty(),
            'linhas' => array_map(fn ($l) => array_diff_key($l, ['ordem' => 1]), $linhas)];
    }

    /**
     * Peças inteiras pela maior sobra: a soma nunca passa do que há.
     *
     * @param  array<int, array{vendeu: float}>  $lojas
     * @param  array<int, float>  $doProduto
     * @return array<int, int>
     */
    private function pelasVendas(float $tem, array $lojas, array $doProduto): array
    {
        $pecas = (int) floor($tem);
        $pesos = array_map(fn (array $x) => max(0.0, $x['vendeu']), $lojas);
        if (array_sum($pesos) <= 0) {
            $pesos = array_sum($doProduto) > 0 ? $doProduto : array_fill_keys(array_keys($lojas), 1.0);
        }
        $soma = array_sum($pesos);
        $partes = $restos = [];
        foreach ($pesos as $loja => $peso) {
            $exata = $pecas * $peso / $soma;
            $partes[$loja] = (int) floor($exata + 1e-9);
            $restos[$loja] = round($exata - $partes[$loja], 9);
        }
        arsort($restos);
        foreach (array_slice(array_keys($restos), 0, $pecas - array_sum($partes)) as $loja) {
            $partes[$loja]++;
        }

        return $partes;
    }

    /**
     * @param  array<int, array{livre: float, chegando: float}>  $destinos
     * @param  \Illuminate\Support\Collection<array-key, \stdClass>|null  $regras  por loja
     * @return array<int, float>
     */
    private function peloMinimo(float $tem, array $destinos, $regras): array
    {
        $falta = [];
        foreach ($destinos as $loja => $x) {
            $r = $regras?->get($loja);
            $posicao = $x['livre'] + $x['chegando'];
            if ($r !== null && $posicao <= (float) $r->minimo) {
                $falta[$loja] = round((float) $r->maximo - $posicao, 4);
            }
        }
        arsort($falta);
        $saida = [];
        foreach ($falta as $loja => $q) {
            $saida[$loja] = min($q, $tem);
            $tem = round($tem - $saida[$loja], 4);
        }

        return array_filter($saida);
    }

    /** As linhas das transferências que saíram de uma compra. */
    private function divididas(int $businessId): Builder
    {
        return DB::table('loja_distribuicoes as d')->join('transactions as s', 's.id', '=', 'd.transferencia_id')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 's.id')->where('d.business_id', $businessId)->where('s.business_id', $businessId);
    }
}
