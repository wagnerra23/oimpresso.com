<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Facades\DB;

/**
 * O que comprar somando as OS abertas (US-COMVIS-041). Só lê e sugere; não cria pedido nem mexe no estoque.
 *
 *  precisa  m² que falta imprimir de cada material (a mesma falta da fila) com a perda do cadastro
 *  tem      saldo do produto ligado ao material, somando as lojas; sem produto ligado, não se sabe
 *  comprar  precisa + estoque mínimo − tem, quando dá mais que zero
 *
 * Peça com material do cliente não entra. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class MaterialParaComprar
{
    public function __construct(private readonly FilaDaProducao $fila) {}

    /** @return list<array{material_id: int, material: string, precisa_m2: float, tem_m2: float|null, minimo_m2: float, comprar_m2: float|null, os: list<string>}> */
    public function listar(int $businessId): array
    {
        $fila = collect($this->fila->montar($businessId, null))->keyBy('item_id');
        if ($fila->isEmpty()) {
            return [];
        }
        $itens = DB::table('comvis_os_itens as i')
            ->join('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'i.material_id')->on('m.business_id', '=', 'i.business_id'))
            ->leftJoin('comvis_orcamento_itens as oi', fn ($j) => $j->on('oi.id', '=', 'i.orcamento_item_id')->on('oi.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->whereIn('i.id', $fila->keys()->all())->where(fn ($q) => $q->whereNull('oi.material_do_cliente')->orWhere('oi.material_do_cliente', false))
            ->get(['i.id', 'm.id as material_id', 'm.nome', 'm.perda_pct', 'm.estoque_minimo_m2', 'm.product_id']);
        $saldos = DB::table('variation_location_details as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)
            ->whereNotIn('v.location_id', app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($businessId)) // US-ESTOQUE-020
            ->whereIn('v.product_id', $itens->pluck('product_id')->filter()->unique()->all())->groupBy('v.product_id')
            ->selectRaw('v.product_id, SUM(v.qty_available) as tem')->pluck('tem', 'product_id');

        return $itens->groupBy('material_id')->map(function ($grupo) use ($fila, $saldos) {
            $m = $grupo->first();
            $precisa = round($grupo->sum(fn ($i) => $fila[$i->id]['falta_m2'] * (1 + (float) $m->perda_pct / 100)), 3);
            $tem = $m->product_id === null ? null : round((float) ($saldos[$m->product_id] ?? 0), 3);
            $minimo = (float) $m->estoque_minimo_m2;

            return ['material_id' => (int) $m->material_id, 'material' => (string) $m->nome, 'precisa_m2' => $precisa, 'tem_m2' => $tem, 'minimo_m2' => $minimo,
                'comprar_m2' => $tem === null ? null : max(0.0, round($precisa + $minimo - $tem, 3)),
                'os' => $grupo->map(fn ($i) => $fila[$i->id]['numero'])->unique()->sort()->values()->all()];
        })->sortByDesc(fn (array $l) => $l['comprar_m2'] ?? 0)->values()->all();
    }
}
