<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * O que comprar e o que fabricar para atender os pedidos e o mínimo, em todos os níveis da receita (US-ESTOQUE-012).
 *
 * Por filial e produto:
 *   previsto = saldo + a chegar (compra, pedido e ordem em rascunho) − prometido (reserva, pedido de venda e insumo de ordem em rascunho)
 *   abaixo do ponto (ou do mínimo do cadastro), falta até o máximo (ou até o ponto, quando não há máximo)
 * Produto com receita vira ordem, e os insumos dela entram como prometido na conta do nível seguinte. Só lê.
 */
final class PlanoDeEstoque
{
    private const NIVEIS = 10;

    public function __construct(private readonly RegrasDeSuprimentos $regras, private readonly PrevisaoDeVenda $previsao) {}

    /**
     * @param  list<int>|null  $filiais
     * @return Collection<string, \stdClass> "filial-variação" => saldo, chega, prometido, previsto, alvo, falta, fabricar (bool), nivel
     */
    public function calcular(int $empresa, ?array $filiais): Collection
    {
        $l = $this->situacao($empresa, $filiais);
        $receitas = $this->receitas($empresa);
        $falta = [];
        // Nível a nível: a falta do pronto vira prometido do insumo. Receita em círculo para no limite de níveis.
        $novas = $l->map(fn ($x) => $x->falta)->filter()->all();
        for ($nivel = 0; $novas !== [] && $nivel < self::NIVEIS; $nivel++) {
            $insumos = [];
            foreach ($novas as $chave => $quanto) {
                $falta[$chave] = ($falta[$chave] ?? 0) + $quanto;
                [$filial, $variacao] = explode('-', $chave);
                foreach ($receitas[(int) $variacao] ?? [] as $insumo => $porUm) {
                    $insumos["{$filial}-{$insumo}"] = ($insumos["{$filial}-{$insumo}"] ?? 0) + $quanto * $porUm;
                }
            }
            $novas = [];
            foreach ($insumos as $chave => $precisa) {
                $x = $l[$chave] ?? null;
                if ($x === null) {
                    [$filial, $variacao] = array_map('intval', explode('-', $chave));
                    $x = (object) ['location_id' => $filial, 'variation_id' => $variacao, 'saldo' => 0.0, 'chega' => 0.0, 'prometido' => 0.0, 'minimo' => 0.0, 'ponto' => 0.0, 'maximo' => 0.0, 'nivel' => $nivel + 1];
                    $l[$chave] = $x;
                }
                $x->prometido = round($x->prometido + $precisa, 4);
                $x->nivel = max($x->nivel, $nivel + 1);
                $mais = round($this->falta($x) - ($falta[$chave] ?? 0), 4);
                if ($mais > 0) {
                    $novas[$chave] = $mais;
                }
            }
        }
        foreach ($l as $chave => $x) {
            $x->previsto = round($x->saldo + $x->chega - $x->prometido, 4);
            $x->falta = round($falta[$chave] ?? 0, 4);
            $x->fabricar = isset($receitas[$x->variation_id]);
        }

        return $l;
    }

    /**
     * O que a outra filial pode ceder: o previsto dela menos o que precisa guardar (o maior entre o máximo, o ponto e 30 dias de saída).
     *
     * @return Collection<int, \stdClass> de, para, variation_id, quantidade, falta
     */
    public function entreFiliais(int $empresa): Collection
    {
        $l = $this->calcular($empresa, null);
        $saida = $this->previsao->calcular($empresa, null);
        $sugestoes = collect();
        $porProduto = $l->groupBy('variation_id');
        foreach ($l->filter(fn ($x) => $x->falta > 0)->sortByDesc('falta') as $x) {
            $precisa = $x->falta;
            $sobras = $porProduto[$x->variation_id]->where('location_id', '<>', $x->location_id)
                ->map(fn ($o) => (object) ['o' => $o, 'sobra' => round(min($o->saldo, $o->previsto) - max($o->maximo, $o->ponto, $saida["{$o->location_id}-{$o->variation_id}"]->dias30 ?? 0) - ($o->cedido ?? 0), 4)])
                ->filter(fn ($o) => $o->sobra > 0)->sortByDesc('sobra');
            foreach ($sobras as $s) {
                $vai = min($precisa, $s->sobra);
                if ($vai <= 0) {
                    break;
                }
                $s->o->cedido = ($s->o->cedido ?? 0) + $vai;
                $precisa = round($precisa - $vai, 4);
                $sugestoes->push((object) ['de' => $s->o->location_id, 'para' => $x->location_id, 'variation_id' => $x->variation_id, 'quantidade' => $vai, 'falta' => $x->falta]);
            }
        }

        return $sugestoes;
    }

    private function falta(\stdClass $x): float
    {
        $previsto = $x->saldo + $x->chega - $x->prometido;
        // Com limite da filial, chegar ao ponto já é hora de pedir; o alerta do cadastro só vale abaixo dele.
        if ($previsto > $x->ponto - (($x->limite ?? false) ? -0.00005 : 0.00005) && $previsto > -0.00005) {
            return 0.0;
        }

        return max(0.0, round(max($x->maximo, $x->ponto) - $previsto, 4));
    }

    /** @param list<int>|null $filiais */
    private function situacao(int $empresa, ?array $filiais): Collection
    {
        $mapa = fn (Builder $q) => $q->when($filiais !== null, fn ($w) => $w->whereIn('t.location_id', $filiais))->groupBy('t.location_id', 'l.variation_id');
        $compras = fn () => DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $empresa);
        $vendas = fn () => DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $empresa);
        $chega = $this->somar(
            $mapa($compras()->where('t.type', 'purchase')->whereIn('t.status', ['ordered', 'pending']))->selectRaw('t.location_id, l.variation_id, SUM(l.quantity - l.quantity_returned) as q'),
            $mapa($compras()->where('t.type', 'purchase_order')->whereIn('t.status', ['ordered', 'partial'])->whereNull('t.pedido_encerrado_em'))->selectRaw('t.location_id, l.variation_id, SUM(GREATEST(l.quantity - l.po_quantity_purchased, 0)) as q'),
            $mapa($compras()->whereIn('t.type', ['production_purchase', 'purchase_transfer'])->whereIn('t.status', ['pending', 'in_transit']))->selectRaw('t.location_id, l.variation_id, SUM(l.quantity) as q'),
        );
        $reservado = DB::table('stock_reservations')->where('business_id', $empresa)->where('status', 'active')->when($filiais !== null, fn ($q) => $q->whereIn('location_id', $filiais));
        $prometido = $this->somar(
            (clone $reservado)->groupBy('location_id', 'variation_id')->selectRaw('location_id, variation_id, SUM(qty_reserved) as q'),
            // Pedido de venda sem reserva: com reserva ele já está na linha de cima.
            $mapa($vendas()->where('t.type', 'sales_order')->whereIn('t.status', ['ordered', 'partial'])->whereNotIn('t.id', (clone $reservado)->whereNotNull('transaction_id')->select('transaction_id')))
                ->selectRaw('t.location_id, l.variation_id, SUM(GREATEST(l.quantity - l.so_quantity_invoiced, 0)) as q'),
            $mapa($vendas()->where(fn ($q) => $q->where(fn ($w) => $w->where('t.type', 'production_sell')->where('t.status', 'draft'))->orWhere(fn ($w) => $w->where('t.type', 'sell_transfer')->where('t.status', 'pending'))))
                ->selectRaw('t.location_id, l.variation_id, SUM(l.quantity) as q'),
        );
        $limites = $this->regras->ligada($empresa, 'limites_por_filial')
            ? DB::table('estoque_limites')->where('business_id', $empresa)->get()->keyBy(fn ($x) => "{$x->location_id}-{$x->variation_id}") : collect();

        $chaves = DB::table('variation_location_details as s')->join('products as p', 'p.id', '=', 's.product_id')->join('business_locations as f', 'f.id', '=', 's.location_id')->join('variations as v', 'v.id', '=', 's.variation_id')
            ->where('p.business_id', $empresa)->where('f.business_id', $empresa)->where('p.enable_stock', 1)->where('p.is_inactive', 0)->whereNull('v.deleted_at')->when($filiais !== null, fn ($q) => $q->whereIn('s.location_id', $filiais))
            ->groupBy('s.location_id', 's.variation_id', 'p.alert_quantity')->selectRaw('s.location_id, s.variation_id, SUM(s.qty_available) as saldo, p.alert_quantity')->get()->keyBy(fn ($x) => "{$x->location_id}-{$x->variation_id}");
        // Prometido, a chegar ou com limite em filial onde o produto nunca entrou.
        foreach (array_diff(array_keys($chega + $prometido + $limites->all()), $chaves->keys()->all()) as $k) {
            [$filial, $variacao] = array_map('intval', explode('-', (string) $k));
            if ($filiais === null || in_array($filial, $filiais, true)) {
                $chaves[$k] = (object) ['location_id' => $filial, 'variation_id' => $variacao, 'saldo' => 0, 'alert_quantity' => 0];
            }
        }

        return $chaves->map(function ($s, $k) use ($chega, $prometido, $limites): \stdClass {
            $lim = $limites[$k] ?? null;
            $x = (object) ['location_id' => (int) $s->location_id, 'variation_id' => (int) $s->variation_id, 'saldo' => (float) $s->saldo, 'chega' => (float) ($chega[$k] ?? 0), 'prometido' => (float) ($prometido[$k] ?? 0),
                'minimo' => (float) ($lim->minimo ?? $s->alert_quantity), 'ponto' => (float) ($lim === null ? $s->alert_quantity : max($lim->ponto, $lim->minimo)), 'maximo' => (float) ($lim->maximo ?? 0), 'limite' => $lim !== null, 'nivel' => 0];
            $x->falta = $this->falta($x);

            return $x;
        });
    }

    /** @return array<string, float> */
    private function somar(Builder ...$consultas): array
    {
        $soma = [];
        foreach ($consultas as $q) {
            foreach ($q->get() as $x) {
                $k = "{$x->location_id}-{$x->variation_id}";
                $soma[$k] = round(($soma[$k] ?? 0) + (float) $x->q, 4);
            }
        }

        return $soma;
    }

    /** Quanto de cada insumo vai em uma unidade do produto pronto, na unidade de estoque. @return array<int, array<int, float>> */
    public function receitas(int $empresa): array
    {
        $r = [];
        foreach (DB::table('mfg_recipes as r')->join('variations as rv', 'rv.id', '=', 'r.variation_id')->join('products as rp', 'rp.id', '=', 'rv.product_id')->join('mfg_recipe_ingredients as i', 'i.mfg_recipe_id', '=', 'r.id')
            ->join('variations as v', 'v.id', '=', 'i.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('units as ru', 'ru.id', '=', 'r.sub_unit_id')->leftJoin('units as iu', 'iu.id', '=', 'i.sub_unit_id')
            ->where('rp.business_id', $empresa)->where('p.business_id', $empresa)->where('p.enable_stock', 1)->where('r.total_quantity', '>', 0)
            ->whereRaw('r.id = (SELECT MIN(x.id) FROM mfg_recipes x WHERE x.variation_id = r.variation_id AND x.total_quantity > 0)')->groupBy('r.variation_id', 'i.variation_id', 'r.total_quantity', 'ru.base_unit_multiplier')
            ->selectRaw('r.variation_id as pronto, i.variation_id as insumo, SUM(i.quantity * COALESCE(iu.base_unit_multiplier, 1)) / (r.total_quantity * COALESCE(ru.base_unit_multiplier, 1)) as q')->get() as $x) {
            $r[(int) $x->pronto][(int) $x->insumo] = (float) $x->q;
        }

        return $r;
    }
}
