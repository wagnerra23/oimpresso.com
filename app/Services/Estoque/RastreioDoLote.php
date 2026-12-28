<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * De um número de lote, de onde veio e tudo o que foi feito e vendido com ele (US-ESTOQUE-011). Só lê.
 *
 * Para trás: o fornecedor da compra, ou os lotes dos insumos quando o lote foi fabricado aqui.
 * Para a frente: as vendas que saíram dele; a ordem que o consumiu leva ao lote do produto pronto, e a transferência ao
 * mesmo lote na outra filial, quantos níveis houver. Tier 0: cada passo filtra pela empresa.
 */
final class RastreioDoLote
{
    /**
     * @param  list<int>|null  $filiais  a filial de onde a busca parte; o caminho segue pela empresa toda
     * @return array{origens: list<array<string, mixed>>, ordens: list<array<string, mixed>>, vendas: list<array<string, mixed>>, em_estoque: list<array<string, mixed>>}|null
     */
    public function rastrear(int $businessId, ?array $filiais, string $lote): ?array
    {
        $inicio = $this->lotes($businessId)->where('l.lot_number', $lote)->when($filiais !== null, fn ($q) => $q->whereIn('t.location_id', $filiais))->get();
        if ($inicio->isEmpty()) {
            return null;
        }

        $todos = $inicio->keyBy('id');
        $fila = $inicio;
        $ordens = collect();
        $vendas = collect();
        while ($fila->isNotEmpty()) {
            $saidas = $this->saidas($businessId, $fila->pluck('id'));
            $vendas = $vendas->concat($saidas->where('tipo', 'sell'));
            $feitas = $saidas->where('tipo', 'production_sell');
            $ordens = $ordens->concat($feitas);
            $destinos = $this->lotes($businessId)->where(function ($q) use ($feitas, $saidas): void {
                $q->whereIn('t.id', $feitas->pluck('ordem_id')->filter());
                foreach ($saidas->where('tipo', 'sell_transfer') as $s) {
                    $q->orWhere(fn ($w) => $w->where('t.transfer_parent_id', $s->transaction_id)->where('l.variation_id', $s->variation_id));
                }
            })->get();
            // O mesmo lote por dois caminhos entra uma vez: também é o que garante o fim.
            $fila = $destinos->reject(fn ($l) => $todos->has($l->id))->unique('id');
            $todos = $todos->union($fila->keyBy('id'));
        }

        return [
            'origens' => $this->origens($businessId, $inicio),
            'ordens' => $this->doPronto($businessId, $ordens->pluck('ordem_id')->unique()),
            'vendas' => $vendas->unique('id')->sortBy('data')->map(fn ($v) => [
                'id' => (int) $v->transaction_id, 'numero' => (string) $v->invoice_no, 'data' => substr((string) $v->data, 0, 10), 'cliente' => (string) $v->contato,
                'produto' => (string) $v->produto, 'quantidade' => (float) $v->quantidade, 'unidade' => (string) $v->unidade,
            ])->values()->all(),
            'em_estoque' => $todos->filter(fn ($l) => (float) $l->sobra > 0)->map(fn ($l) => [
                'produto' => (string) $l->produto, 'lote' => $l->lot_number, 'local' => (string) $l->local, 'quantidade' => (float) $l->sobra, 'unidade' => (string) $l->unidade,
            ])->values()->all(),
        ];
    }

    private function lotes(int $businessId): \Illuminate\Database\Query\Builder
    {
        return DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->leftJoin('business_locations as f', 'f.id', '=', 't.location_id')
            ->where('t.business_id', $businessId)
            ->where(fn ($q) => $q->where('t.type', 'opening_stock')->orWhere(fn ($w) => $w->whereIn('t.type', ['purchase', 'production_purchase', 'purchase_transfer'])->where('t.status', 'received')))
            ->selectRaw("l.id, l.lot_number, l.exp_date, l.quantity, l.variation_id, t.id as transaction_id, t.type as tipo, t.ref_no, t.transaction_date as data, p.name as produto,
                u.short_name as unidade, f.name as local, COALESCE(NULLIF(c.supplier_business_name, ''), c.name) as contato,
                l.quantity - l.quantity_sold - l.quantity_adjusted - l.quantity_returned - l.mfg_quantity_used as sobra");
    }

    /** @param  Collection<int, int>  $lotes */
    private function saidas(int $businessId, Collection $lotes): Collection
    {
        return DB::table('transaction_sell_lines_purchase_lines as m')->join('transaction_sell_lines as s', 's.id', '=', 'm.sell_line_id')->join('transactions as t', 't.id', '=', 's.transaction_id')
            ->join('products as p', 'p.id', '=', 's.product_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('t.business_id', $businessId)->whereIn('m.purchase_line_id', $lotes)->whereRaw('m.quantity > m.qty_returned')
            ->selectRaw('m.id, t.id as transaction_id, t.type as tipo, t.invoice_no, t.transaction_date as data, t.mfg_parent_production_purchase_id as ordem_id, s.variation_id,
                p.name as produto, u.short_name as unidade, c.name as contato, m.quantity - m.qty_returned as quantidade')->get();
    }

    /**
     * De onde veio cada lote procurado; o fabricado aqui abre os lotes dos insumos.
     *
     * @param  Collection<int, \stdClass>  $lotes
     * @return list<array<string, mixed>>
     */
    private function origens(int $businessId, Collection $lotes): array
    {
        return $lotes->map(fn ($l) => [
            'tipo' => (string) $l->tipo, 'referencia' => (string) $l->ref_no, 'data' => substr((string) $l->data, 0, 10), 'fornecedor' => $l->contato, 'produto' => (string) $l->produto,
            'quantidade' => (float) $l->quantity, 'unidade' => (string) $l->unidade, 'local' => (string) $l->local, 'validade' => $l->exp_date === null ? null : substr((string) $l->exp_date, 0, 10),
            'insumos' => $l->tipo !== 'production_purchase' ? [] : DB::table('transaction_sell_lines_purchase_lines as m')
                ->join('transaction_sell_lines as s', 's.id', '=', 'm.sell_line_id')->join('transactions as o', 'o.id', '=', 's.transaction_id')
                ->joinSub($this->lotes($businessId), 'i', 'i.id', '=', 'm.purchase_line_id')
                ->where('o.business_id', $businessId)->where('o.type', 'production_sell')->where('o.mfg_parent_production_purchase_id', $l->transaction_id)
                ->get(['i.produto', 'i.lot_number', 'i.contato', 'i.ref_no', 'm.quantity', 'i.unidade'])
                ->map(fn ($i) => ['produto' => (string) $i->produto, 'lote' => $i->lot_number, 'fornecedor' => $i->contato, 'referencia' => (string) $i->ref_no,
                    'quantidade' => (float) $i->quantity, 'unidade' => (string) $i->unidade])->all(),
        ])->values()->all();
    }

    /** @param  Collection<int, int|null>  $ordens */
    private function doPronto(int $businessId, Collection $ordens): array
    {
        return $this->lotes($businessId)->whereIn('t.id', $ordens->filter())->orderBy('t.transaction_date')->get()->map(fn ($o) => [
            'referencia' => (string) $o->ref_no, 'data' => substr((string) $o->data, 0, 10), 'produto' => (string) $o->produto, 'lote' => $o->lot_number,
            'quantidade' => (float) $o->quantity, 'unidade' => (string) $o->unidade,
        ])->all();
    }
}
