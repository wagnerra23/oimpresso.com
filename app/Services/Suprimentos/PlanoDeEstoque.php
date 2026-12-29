<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Services\Estoque\CompromissosDoEstoque;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * O que comprar e o que fabricar para atender os pedidos e o mínimo, em todos os níveis da receita (US-ESTOQUE-012).
 *
 * Por filial e produto:
 *   previsto = saldo − bloqueada + a chegar (compra, pedido e ordem em rascunho) − prometido (reserva, pedido de venda e insumo de ordem em rascunho)
 *   bloqueada = em endereço bloqueado, nunca além do saldo. O que só espera (inspeção, conferência, volta do terceiro) conta como
 *   disponível para comprar e fabricar, como o que está a chegar, mas não pode ser cedido a outra filial agora (MercadoriaPresa)
 *   abaixo do ponto (ou do mínimo do cadastro), falta até o máximo (ou até o ponto, quando não há máximo)
 * Produto com receita vira ordem, e os insumos dela entram como prometido na conta do nível seguinte. Só lê.
 */
final class PlanoDeEstoque
{
    private const NIVEIS = 10;

    public function __construct(private readonly RegrasDeSuprimentos $regras, private readonly PrevisaoDeVenda $previsao, private readonly CompromissosDoEstoque $compromissos, private readonly MercadoriaPresa $presa) {}

    /**
     * @param  list<int>|null  $filiais
     * @return Collection<string, \stdClass> "filial-variação" => saldo (físico), presa (não sai agora), bloqueada (parte da presa), chega, prometido, previsto, alvo, falta, fabricar (bool), nivel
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
                    $x = (object) ['location_id' => $filial, 'variation_id' => $variacao, 'saldo' => 0.0, 'presa' => 0.0, 'bloqueada' => 0.0, 'chega' => 0.0, 'prometido' => 0.0, 'minimo' => 0.0, 'ponto' => 0.0, 'maximo' => 0.0, 'nivel' => $nivel + 1];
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
            $x->previsto = round($x->saldo - $x->bloqueada + $x->chega - $x->prometido, 4);
            $x->falta = round($falta[$chave] ?? 0, 4);
            $x->fabricar = isset($receitas[$x->variation_id]);
        }

        return $l;
    }

    /**
     * O que a outra filial pode ceder: o previsto dela, sem passar do que está livre lá, menos o que precisa guardar (o maior entre o máximo, o ponto e 30 dias de saída).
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
                ->map(fn ($o) => (object) ['o' => $o, 'sobra' => round(min($o->saldo - $o->presa, $o->previsto) - max($o->maximo, $o->ponto, $saida["{$o->location_id}-{$o->variation_id}"]->dias30 ?? 0) - ($o->cedido ?? 0), 4)])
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
        $previsto = $x->saldo - $x->bloqueada + $x->chega - $x->prometido;
        // Com limite da filial, chegar ao ponto já é hora de pedir; o alerta do cadastro só vale abaixo dele.
        if ($previsto > $x->ponto - (($x->limite ?? false) ? -0.00005 : 0.00005) && $previsto > -0.00005) {
            return 0.0;
        }

        return max(0.0, round(max($x->maximo, $x->ponto) - $previsto, 4));
    }

    /** @param list<int>|null $filiais */
    private function situacao(int $empresa, ?array $filiais): Collection
    {
        $porChave = fn (Builder $q): array => $q->get()->mapWithKeys(fn ($x) => ["{$x->location_id}-{$x->variation_id}" => (float) $x->qtd])->all();
        $chega = $porChave($this->compromissos->aChegar($empresa, $filiais));
        $prometido = $porChave($this->compromissos->prometido($empresa, $filiais));
        $presas = $this->presa->porFilial($empresa, $filiais);
        $limites = $this->regras->ligada($empresa, 'limites_por_filial')
            ? DB::table('estoque_limites')->where('business_id', $empresa)->get()->keyBy(fn ($x) => "{$x->location_id}-{$x->variation_id}") : collect();

        // US-ESTOQUE-020: o local que não vende não falta nem sobra; `entreFiliais` lê daqui.
        $fora = app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($empresa);
        $chaves = DB::table('variation_location_details as s')->join('products as p', 'p.id', '=', 's.product_id')->join('business_locations as f', 'f.id', '=', 's.location_id')->join('variations as v', 'v.id', '=', 's.variation_id')
            ->where('p.business_id', $empresa)->where('f.business_id', $empresa)->where('p.enable_stock', 1)->where('p.is_inactive', 0)->whereNotIn('s.location_id', $fora)->whereNull('v.deleted_at')->when($filiais !== null, fn ($q) => $q->whereIn('s.location_id', $filiais))
            ->groupBy('s.location_id', 's.variation_id', 'p.alert_quantity')->selectRaw('s.location_id, s.variation_id, SUM(s.qty_available) as saldo, p.alert_quantity')->get()->keyBy(fn ($x) => "{$x->location_id}-{$x->variation_id}");
        // Prometido, a chegar ou com limite em filial onde o produto nunca entrou.
        foreach (array_diff(array_keys($chega + $prometido + $limites->all()), $chaves->keys()->all()) as $k) {
            [$filial, $variacao] = array_map('intval', explode('-', (string) $k));
            if (($filiais === null || in_array($filial, $filiais, true)) && ! in_array($filial, $fora, true)) {
                $chaves[$k] = (object) ['location_id' => $filial, 'variation_id' => $variacao, 'saldo' => 0, 'alert_quantity' => 0];
            }
        }

        return $chaves->map(function ($s, $k) use ($chega, $prometido, $limites, $presas): \stdClass {
            $lim = $limites[$k] ?? null;
            $x = (object) ['location_id' => (int) $s->location_id, 'variation_id' => (int) $s->variation_id, 'saldo' => (float) $s->saldo,
                // Endereço que a saída já esvaziou pode guardar mais do que o saldo: o desconto para no zero.
                'presa' => min($presas[$k]['total'] ?? 0.0, max(0.0, (float) $s->saldo)), 'bloqueada' => min($presas[$k]['bloqueada'] ?? 0.0, max(0.0, (float) $s->saldo)), 'chega' => (float) ($chega[$k] ?? 0), 'prometido' => (float) ($prometido[$k] ?? 0),
                'minimo' => (float) ($lim->minimo ?? $s->alert_quantity), 'ponto' => (float) ($lim === null ? $s->alert_quantity : max($lim->ponto, $lim->minimo)), 'maximo' => (float) ($lim->maximo ?? 0), 'limite' => $lim !== null, 'nivel' => 0];
            $x->falta = $this->falta($x);

            return $x;
        });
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
