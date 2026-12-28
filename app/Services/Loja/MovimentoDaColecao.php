<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * O que cada loja recebeu, vendeu e tem de cada tamanho e cor das peças com coleção (chave `colecao`). Só lê.
 *
 *   recebido = compras, estoque inicial e produção recebidos − devolvido ao fornecedor + transferências que chegaram
 *              − transferências que saíram. Assim a peça que foi do depósito para a loja conta uma vez, na loja, e
 *              recebido − vendido ± ajustes = saldo;
 *   vendido  = vendas finalizadas − o que a cliente devolveu;
 *   receita  = o que a cliente pagou nessas peças: preço da linha com o desconto do item, o desconto geral da venda
 *              rateado e os pontos usados. Frete e imposto da nota ficam fora;
 *   custo    = custo do lote de onde a peça saiu; peça vendida sem lote usa o custo do cadastro.
 *
 * Tier 0: produto, loja e movimento são sempre da empresa recebida, e só das lojas pedidas (as do usuário).
 */
final class MovimentoDaColecao
{
    public function __construct(private readonly PrecoPagoDaLinha $precoPago) {}

    /**
     * @param  list<int>  $lojas
     * @return list<array{loja: int, variacao: int, produto: int, nome: string, grade: string, sku: string, colecao: string, recebido: float, vendido: float, receita: float, custo: float, saldo: float, primeira: ?string}>
     */
    public function linhas(int $biz, array $lojas, ?string $colecao = null): array
    {
        $m = [];
        $somar = function (iterable $registros, string $campo, int $sinal = 1) use (&$m): void {
            foreach ($registros as $r) {
                $k = $r->loja.':'.$r->variacao;
                $m[$k][$campo] = ($m[$k][$campo] ?? 0.0) + $sinal * (float) $r->q;
                if (! empty($r->primeira) && (! isset($m[$k]['primeira']) || $r->primeira < $m[$k]['primeira'])) {
                    $m[$k]['primeira'] = $r->primeira;
                }
            }
        };

        $entrada = fn () => $this->mexidas('purchase_lines', $biz, $lojas, $colecao);
        $somar($entrada()->whereIn('t.type', ['purchase', 'opening_stock', 'production_purchase'])->where('t.status', 'received')
            ->get([...$this->chave(), DB::raw('SUM(l.quantity - COALESCE(l.quantity_returned, 0)) as q'), DB::raw('MIN('.ChegadaDaPeca::DIA.') as primeira')]), 'recebido');
        $somar($entrada()->where('t.type', 'purchase_return')->get([...$this->chave(), DB::raw('SUM(COALESCE(l.quantity_returned, 0)) as q')]), 'recebido', -1);
        $somar($entrada()->where('t.type', 'purchase_transfer')->where('t.status', 'received')
            ->get([...$this->chave(), DB::raw('SUM(l.quantity) as q'), DB::raw('MIN(t.transaction_date) as primeira')]), 'recebido');
        $somar($this->mexidas('transaction_sell_lines', $biz, $lojas, $colecao)->where('t.type', 'sell_transfer')
            ->where(fn ($q) => $q->where('t.status', 'final')->orWhere('t.sub_status', EstoqueEmTransito::MARCA))
            ->get([...$this->chave(), DB::raw('SUM(l.quantity) as q')]), 'recebido', -1);

        $venda = fn () => $this->mexidas('transaction_sell_lines', $biz, $lojas, $colecao)->where('t.type', 'sell')->where('t.status', 'final');
        $somar($venda()->get([...$this->chave(), DB::raw('SUM(l.quantity - l.quantity_returned) as q')]), 'vendido');
        $this->receita($venda, $biz, $somar);

        // O lote de onde a peça saiu diz o custo; `sem_lote` acerta o que foi vendido sem lote (estoque negativo).
        $lotes = $venda()->join('transaction_sell_lines_purchase_lines as r', 'r.sell_line_id', '=', 'l.id')
            ->join('purchase_lines as lote', 'lote.id', '=', 'r.purchase_line_id')
            ->get([...$this->chave(), DB::raw('SUM(r.quantity - r.qty_returned) as q'), DB::raw('SUM((r.quantity - r.qty_returned) * lote.purchase_price_inc_tax) as custo')]);
        $somar($lotes, 'com_lote');
        foreach ($lotes as $r) {
            $m[$r->loja.':'.$r->variacao]['custo'] = (float) $r->custo;
        }

        return $this->montar($m, $biz, $lojas, $colecao);
    }

    /** @param  callable(): Builder  $venda */
    private function receita(callable $venda, int $biz, callable $somar): void
    {
        $temDesconto = 'EXISTS (SELECT 1 FROM transaction_sell_lines d WHERE d.transaction_id = t.id AND d.line_discount_amount > 0)';
        $valor = '(l.quantity - l.quantity_returned) * l.unit_price_inc_tax';
        // Venda sem desconto no item: o desconto geral (% ou R$) e os pontos usados são rateados pelo total das peças.
        $geral = 'GREATEST(0, LEAST(1, 1 - (CASE WHEN t.discount_type = \'percentage\' THEN COALESCE(t.discount_amount, 0) / 100'
            .' WHEN t.total_before_tax > 0 THEN COALESCE(t.discount_amount, 0) / t.total_before_tax ELSE 0 END)'
            .' - (CASE WHEN t.total_before_tax > 0 THEN t.rp_redeemed_amount / t.total_before_tax ELSE 0 END)))';
        $somar($venda()->whereRaw("NOT {$temDesconto}")->get([...$this->chave(), DB::raw("SUM({$valor} * {$geral}) as q")]), 'receita');

        // Com desconto no item: o preço gravado pode ser o cheio ou o já descontado, conforme a tela que vendeu.
        $linhas = $venda()->whereRaw($temDesconto)->groupBy('l.id', 't.id')
            ->get([...$this->chave(), 'l.id as linha', 't.id as venda', DB::raw("SUM({$valor}) as q")]);
        $fatores = $linhas->isEmpty() ? [] : $this->precoPago->fatoresDasVendas($biz, $linhas->pluck('venda')->map(fn ($v) => (int) $v)->all());
        foreach ($linhas as $r) {
            $r->q = (float) $r->q * ($fatores[(int) $r->linha] ?? 1.0);
        }
        $somar($linhas, 'receita');
    }

    private function mexidas(string $tabela, int $biz, array $lojas, ?string $colecao): Builder
    {
        return $this->pecas(DB::table("{$tabela} as l")->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->join('products as p', 'p.id', '=', 'l.product_id'), $biz, $colecao)
            ->where('t.business_id', $biz)->whereIn('t.location_id', $lojas)
            ->groupBy('t.location_id', 'l.variation_id');
    }

    /** Peça com coleção e estoque controlado; kit não entra (as peças dele entram). */
    private function pecas(Builder $q, int $biz, ?string $colecao): Builder
    {
        return $q->where('p.business_id', $biz)->whereNull('p.deleted_at')->where('p.enable_stock', 1)->whereIn('p.type', ['single', 'variable'])
            ->whereNotNull('p.colecao')->when($colecao !== null, fn ($x) => $x->where('p.colecao', $colecao));
    }

    /** @return list<string> */
    private function chave(): array
    {
        return ['t.location_id as loja', 'l.variation_id as variacao'];
    }

    private function montar(array $m, int $biz, array $lojas, ?string $colecao): array
    {
        $saldos = $this->pecas(DB::table('variation_location_details as d')->join('products as p', 'p.id', '=', 'd.product_id'), $biz, $colecao)
            ->whereIn('d.location_id', $lojas)->groupBy('d.location_id', 'd.variation_id')
            ->get(['d.location_id as loja', 'd.variation_id as variacao', DB::raw('SUM(d.qty_available) as q')]);
        foreach ($saldos as $s) {
            $m[$s->loja.':'.$s->variacao]['saldo'] = (float) $s->q;
        }
        $fichas = $this->pecas(DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id'), $biz, $colecao)
            ->get(['v.id', 'v.name as grade', 'v.sub_sku', 'v.dpp_inc_tax', 'p.id as produto', 'p.name', 'p.colecao'])->keyBy('id');
        $saida = [];
        foreach ($m as $k => $x) {
            [$loja, $variacao] = array_map('intval', explode(':', (string) $k));
            $f = $fichas->get($variacao);
            $x += ['recebido' => 0.0, 'vendido' => 0.0, 'receita' => 0.0, 'custo' => 0.0, 'saldo' => 0.0, 'com_lote' => 0.0, 'primeira' => null];
            if ($f === null || ($x['recebido'] === 0.0 && $x['vendido'] === 0.0 && $x['saldo'] === 0.0)) {
                continue;
            }
            $saida[] = [
                'loja' => $loja, 'variacao' => $variacao, 'produto' => (int) $f->produto, 'nome' => (string) $f->name,
                'grade' => $f->grade === 'DUMMY' ? '' : (string) $f->grade, 'sku' => (string) $f->sub_sku, 'colecao' => (string) $f->colecao,
                'recebido' => round($x['recebido'], 4), 'vendido' => round($x['vendido'], 4), 'receita' => $x['receita'],
                'custo' => $x['custo'] + max(0.0, round($x['vendido'] - $x['com_lote'], 4)) * (float) $f->dpp_inc_tax,
                'saldo' => round($x['saldo'], 4), 'primeira' => $x['primeira'] === null ? null : substr((string) $x['primeira'], 0, 10),
            ];
        }

        return $saida;
    }
}
