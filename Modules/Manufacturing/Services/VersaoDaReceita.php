<?php

declare(strict_types=1);

namespace Modules\Manufacturing\Services;

use App\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Versões da receita e o previsto contra o realizado da ordem (US-ESTOQUE-010, UC-EST-63).
 *
 * Previsto de cada insumo, na unidade do estoque:
 *   quantidade da receita × (produzidas boas + perdidas) ÷ rendimento da receita
 * com a versão que valia quando a ordem nasceu; mudar a receita depois não muda a conta da ordem.
 * Tier 0 (ADR 0093): a empresa é sempre explícita.
 */
final class VersaoDaReceita
{
    /** Guarda a receita como está; se nada mudou desde a última versão, devolve a mesma. Nulo quando não é da empresa. */
    public function guardar(int $businessId, int $recipeId): ?int
    {
        $r = DB::table('mfg_recipes as r')->join('products as p', 'p.id', '=', 'r.product_id')->leftJoin('units as u', 'u.id', '=', 'r.sub_unit_id')
            ->where('p.business_id', $businessId)->where('r.id', $recipeId)
            ->first(['r.id', 'r.variation_id', 'r.total_quantity', 'r.waste_percent', 'r.extra_cost', 'r.production_cost_type', 'r.instructions', 'u.base_unit_multiplier']);
        if ($r === null) {
            return null;
        }
        $dados = [
            'variation_id' => (int) $r->variation_id, 'instrucoes' => $r->instructions, 'perda_percentual' => (float) $r->waste_percent,
            'custo_extra' => (float) $r->extra_cost, 'tipo_do_custo_extra' => $r->production_cost_type,
            'rendimento' => (float) $r->total_quantity * ((float) $r->base_unit_multiplier ?: 1.0),
            'insumos' => DB::table('mfg_recipe_ingredients as i')->join('variations as v', 'v.id', '=', 'i.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')
                ->leftJoin('units as u', 'u.id', '=', 'i.sub_unit_id')->where('i.mfg_recipe_id', $recipeId)->where('p.business_id', $businessId)
                ->orderBy('i.sort_order')->orderBy('i.id')->get(['i.variation_id', 'p.name', 'i.quantity', 'i.waste_percent', 'u.base_unit_multiplier'])
                ->map(fn ($i) => ['variation_id' => (int) $i->variation_id, 'nome' => (string) $i->name, 'perda_percentual' => (float) $i->waste_percent,
                    'quantidade' => (float) $i->quantity * ((float) $i->base_unit_multiplier ?: 1.0)])->all(),
        ];
        $json = json_encode($dados, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        return DB::transaction(function () use ($businessId, $recipeId, $json): int {
            DB::table('mfg_recipes')->where('id', $recipeId)->lockForUpdate()->value('id');
            $ultima = DB::table('mfg_recipe_versions')->where('business_id', $businessId)->where('mfg_recipe_id', $recipeId)->orderByDesc('versao')->first(['id', 'versao', 'impressao']);
            if ($ultima !== null && $ultima->impressao === sha1($json)) {
                return (int) $ultima->id;
            }

            return (int) DB::table('mfg_recipe_versions')->insertGetId([
                'business_id' => $businessId, 'mfg_recipe_id' => $recipeId, 'versao' => (int) ($ultima->versao ?? 0) + 1, 'impressao' => sha1($json),
                'dados' => $json, 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    /** Anota com qual versão a ordem nasceu. */
    public function daOrdem(int $businessId, int $ordemId, int $recipeId): void
    {
        $versao = $this->guardar($businessId, $recipeId);
        if ($versao !== null) {
            DB::table('mfg_ordem_receita')->updateOrInsert(['transaction_id' => $ordemId], ['business_id' => $businessId, 'mfg_recipe_version_id' => $versao]);
        }
    }

    /**
     * Previsto e realizado por insumo. Nulo quando a ordem é de antes de as versões serem guardadas.
     *
     * @return array{versao: int, insumos: list<array{variation_id: int, nome: string, previsto: float, realizado: float, diferenca_custo: float}>}|null
     */
    public function previstoRealizado(int $businessId, Transaction $ordem): ?array
    {
        $v = DB::table('mfg_ordem_receita as o')->join('mfg_recipe_versions as v', 'v.id', '=', 'o.mfg_recipe_version_id')
            ->where('o.business_id', $businessId)->where('v.business_id', $businessId)->where('o.transaction_id', $ordem->id)->first(['v.versao', 'v.dados']);
        if ($v === null) {
            return null;
        }
        $dados = json_decode((string) $v->dados, true, 512, JSON_THROW_ON_ERROR);
        $pronto = DB::table('purchase_lines as l')->leftJoin('units as u', 'u.id', '=', 'l.sub_unit_id')->where('l.transaction_id', $ordem->id)->first(['l.quantity', 'u.base_unit_multiplier']);
        // As perdidas são digitadas na unidade da ordem; a linha já está na do estoque.
        $produzidas = (float) ($pronto->quantity ?? 0) + (float) $ordem->getAttribute('mfg_wasted_units') * ((float) ($pronto->base_unit_multiplier ?? 0) ?: 1.0);
        $vezes = $dados['rendimento'] > 0 ? $produzidas / $dados['rendimento'] : 0.0;

        $insumos = [];
        foreach ($dados['insumos'] as $i) {
            $insumos[$i['variation_id']] ??= ['variation_id' => $i['variation_id'], 'nome' => $i['nome'], 'previsto' => 0.0, 'realizado' => 0.0, 'gasto' => 0.0];
            $insumos[$i['variation_id']]['previsto'] += round($i['quantidade'] * $vezes, 4);
        }
        $consumo = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('t.business_id', $businessId)->where('t.type', 'production_sell')->where('t.mfg_parent_production_purchase_id', $ordem->id)->get(['l.variation_id', 'p.name', 'l.quantity', 'l.unit_price_inc_tax']);
        foreach ($consumo as $l) {
            $insumos[(int) $l->variation_id] ??= ['variation_id' => (int) $l->variation_id, 'nome' => (string) $l->name, 'previsto' => 0.0, 'realizado' => 0.0, 'gasto' => 0.0];
            $insumos[(int) $l->variation_id]['realizado'] += (float) $l->quantity;
            $insumos[(int) $l->variation_id]['gasto'] += (float) $l->quantity * (float) $l->unit_price_inc_tax;
        }
        // Quanto a diferença custou: pelo preço que o insumo teve nesta ordem; o que não foi usado, pelo do cadastro.
        $cadastro = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)->whereIn('v.id', array_keys($insumos))->pluck('v.dpp_inc_tax', 'v.id');
        foreach ($insumos as $id => $i) {
            $unitario = $i['realizado'] > 0 ? $i['gasto'] / $i['realizado'] : (float) ($cadastro[$id] ?? 0);
            $insumos[$id] = array_diff_key($i, ['gasto' => 1]) + ['diferenca_custo' => round(($i['realizado'] - $i['previsto']) * $unitario, 4)];
        }

        return ['versao' => (int) $v->versao, 'insumos' => array_values($insumos)];
    }
}
