<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Em que centro de custo cai cada linha comprada. A regra mais específica vence: categoria e filial, só categoria, só
 * filial, e por fim a regra sem nenhuma das duas. Linha sem regra fica fora de todo orçamento.
 */
final class CentroDeCustoDaCompra
{
    /** @return array<int, float> centro => valor */
    public function doPedido(int $empresa, int $pedidoId): array
    {
        return $this->somar($empresa, fn ($q) => $q->where('t.id', $pedidoId));
    }

    /**
     * O comprado no mês: pedidos pela data do pedido e compras feitas sem pedido. O pedido encerrado conta só o que chegou.
     *
     * @return array<int, float> centro => valor
     */
    public function compradoNoMes(int $empresa, string $mes): array
    {
        return $this->somar($empresa, fn ($q) => $q->whereBetween('t.transaction_date', [$mes.'-01 00:00:00', date('Y-m-t', (int) strtotime($mes.'-01')).' 23:59:59'])
            ->where(fn ($w) => $w->where('t.type', 'purchase_order')->orWhere(fn ($p) => $p->where('t.type', 'purchase')->whereNull('l.purchase_order_line_id'))));
    }

    private function somar(int $empresa, callable $quais): array
    {
        $regras = DB::table('compras_centro_regras')->where('business_id', $empresa)->get(['centro_custo_id', 'category_id', 'location_id']);
        $linhas = $quais(DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('t.business_id', $empresa)->whereIn('t.type', ['purchase', 'purchase_order']))
            ->groupBy('p.category_id', 't.location_id')
            ->selectRaw("p.category_id, t.location_id, SUM(IF(t.type = 'purchase_order' AND t.pedido_encerrado_em IS NOT NULL, l.po_quantity_purchased, l.quantity - IF(t.type = 'purchase', l.quantity_returned, 0)) * l.purchase_price_inc_tax) as valor")
            ->get();
        $soma = [];
        foreach ($linhas as $l) {
            $centro = $this->centro($regras, $l->category_id === null ? null : (int) $l->category_id, (int) $l->location_id);
            if ($centro !== null) {
                $soma[$centro] = round(($soma[$centro] ?? 0) + (float) $l->valor, 2);
            }
        }

        return $soma;
    }

    private function centro(Collection $regras, ?int $categoria, int $filial): ?int
    {
        $serve = $regras->filter(fn ($r) => ($r->category_id === null || (int) $r->category_id === $categoria) && ($r->location_id === null || (int) $r->location_id === $filial))
            ->sortByDesc(fn ($r) => ($r->category_id !== null ? 2 : 0) + ($r->location_id !== null ? 1 : 0))->first();

        return $serve === null ? null : (int) $serve->centro_custo_id;
    }
}
