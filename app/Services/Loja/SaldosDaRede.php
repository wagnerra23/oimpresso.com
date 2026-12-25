<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Quanto cada loja tem de cada tamanho e cor, e o que já está prometido ou a caminho. Base do remanejamento, do
 * recolhimento e do mínimo e máximo. Só lê. Tier 0: produto e loja da empresa recebida.
 *
 *   livre    = saldo − reservado (venda ou ordem de serviço) − o que já está em transferência pendente de sair;
 *   chegando = transferências que ainda não chegaram.
 */
final class SaldosDaRede
{
    /**
     * @param  list<int>  $lojas
     * @param  callable(Builder): mixed|null  $quais  filtro sobre `products as p` (e `variations as v`)
     * @return array<int, array{produto: int, nome: string, grade: string, sku: string, unidade: ?int, custo: float, lojas: array<int, array{saldo: float, livre: float, chegando: float, vendeu: float}>}> por variação
     */
    public function ler(int $biz, array $lojas, int $dias, ?callable $quais = null): array
    {
        $pecas = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $biz)->whereNull('p.deleted_at')->whereNull('v.deleted_at')->where('p.is_inactive', 0)
            ->where('p.enable_stock', 1)->whereIn('p.type', ['single', 'variable']);
        if ($quais !== null) {
            $quais($pecas);
        }
        $ids = (clone $pecas)->select('v.id');

        $rede = [];
        foreach ($pecas->orderBy('p.name')->orderBy('v.id')->get(['v.id', 'v.name as grade', 'v.sub_sku', 'v.dpp_inc_tax', 'p.id as produto', 'p.name', 'p.unit_id']) as $v) {
            $rede[(int) $v->id] = [
                'produto' => (int) $v->produto, 'nome' => (string) $v->name, 'grade' => $v->grade === 'DUMMY' ? '' : (string) $v->grade,
                'sku' => (string) $v->sub_sku, 'unidade' => $v->unit_id === null ? null : (int) $v->unit_id, 'custo' => round((float) $v->dpp_inc_tax, 4),
                'lojas' => array_fill_keys($lojas, ['saldo' => 0.0, 'livre' => 0.0, 'chegando' => 0.0, 'vendeu' => 0.0]),
            ];
        }
        if ($rede === [] || $lojas === []) {
            return $rede;
        }

        $somar = function (iterable $registros, array $efeitos) use (&$rede): void {
            foreach ($registros as $r) {
                foreach ($efeitos as $campo => $sinal) {
                    if (isset($rede[(int) $r->v]['lojas'][(int) $r->loja])) {
                        $rede[(int) $r->v]['lojas'][(int) $r->loja][$campo] = round($rede[(int) $r->v]['lojas'][(int) $r->loja][$campo] + $sinal * (float) $r->q, 4);
                    }
                }
            }
        };
        $mexidas = fn (string $tabela) => DB::table("{$tabela} as l")->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $biz)->whereIn('t.location_id', $lojas)->whereIn('l.variation_id', $ids)->groupBy('t.location_id', 'l.variation_id');
        $soma = fn (string $conta) => ['t.location_id as loja', 'l.variation_id as v', DB::raw("SUM({$conta}) as q")];

        $somar(DB::table('variation_location_details as d')->whereIn('d.location_id', $lojas)->whereIn('d.variation_id', $ids)
            ->groupBy('d.location_id', 'd.variation_id')->get(['d.location_id as loja', 'd.variation_id as v', DB::raw('SUM(d.qty_available) as q')]), ['saldo' => 1, 'livre' => 1]);
        $somar(DB::table('stock_reservations as r')->where('r.business_id', $biz)->where('r.status', 'active')->whereIn('r.location_id', $lojas)
            ->whereIn('r.variation_id', $ids)->groupBy('r.location_id', 'r.variation_id')
            ->get(['r.location_id as loja', 'r.variation_id as v', DB::raw('SUM(r.qty_reserved) as q')]), ['livre' => -1]);
        // Transferência que ainda não baixou a origem (pendente, ou em trânsito com a chave `transito_fora_do_saldo` desligada).
        $somar($mexidas('transaction_sell_lines')->where('t.type', 'sell_transfer')->whereIn('t.status', ['pending', 'in_transit'])
            ->where(fn ($q) => $q->whereNull('t.sub_status')->orWhere('t.sub_status', '<>', EstoqueEmTransito::MARCA))->get($soma('l.quantity')), ['livre' => -1]);
        $somar($mexidas('purchase_lines')->where('t.type', 'purchase_transfer')->whereIn('t.status', ['pending', 'in_transit'])->get($soma('l.quantity')), ['chegando' => 1]);
        $somar($mexidas('transaction_sell_lines')->where('t.type', 'sell')->where('t.status', 'final')->where('t.transaction_date', '>=', now()->subDays($dias))
            ->get($soma('l.quantity - l.quantity_returned')), ['vendeu' => 1]);

        return $rede;
    }
}
