<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/** Receita, ordem e venda gravadas direto, fora do código testado. */
final class FabricacaoFixture
{
    /** @param array<int, float> $insumos variação => quantidade para fazer uma unidade */
    public static function receita(EstoqueProduto $pronto, array $insumos, float $rende = 1, float $extra = 0): int
    {
        $r = (int) DB::table('mfg_recipes')->insertGetId(['product_id' => $pronto->productId, 'variation_id' => $pronto->variationId(), 'ingredients_cost' => 0, 'final_price' => 0, 'total_quantity' => $rende, 'waste_percent' => 0,
            'extra_cost' => $extra, 'production_cost_type' => 'fixed', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($insumos as $variacao => $q) {
            DB::table('mfg_recipe_ingredients')->insert(['mfg_recipe_id' => $r, 'variation_id' => $variacao, 'quantity' => $q * $rende, 'waste_percent' => 0]);
        }

        return $r;
    }

    public static function custo(EstoqueProduto $p, float $custo): EstoqueProduto
    {
        DB::table('variations')->where('id', $p->variationId())->update(['default_purchase_price' => $custo, 'dpp_inc_tax' => $custo]);

        return $p;
    }

    public static function alerta(EstoqueProduto $p, float $minimo): EstoqueProduto
    {
        DB::table('products')->where('id', $p->productId)->update(['alert_quantity' => $minimo]);

        return $p;
    }

    /** Venda já entregue, numa data. Não mexe no saldo: só faz história. */
    public static function venda(EstoqueProduto $p, int $local, float $q, \DateTimeInterface $quando): void
    {
        $t = (int) DB::table('transactions')->insertGetId(['business_id' => $p->businessId, 'location_id' => $local, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid', 'invoice_no' => 'H'.uniqid(), 'transaction_date' => $quando,
            'final_total' => $q, 'total_before_tax' => $q, 'created_by' => EstoqueFixture::userId($p->businessId), 'essentials_duration' => 0, 'created_at' => $quando, 'updated_at' => $quando]);
        DB::table('transaction_sell_lines')->insert(['transaction_id' => $t, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => $q, 'unit_price' => 1, 'unit_price_inc_tax' => 1, 'item_tax' => 0, 'created_at' => $quando, 'updated_at' => $quando]);
    }

    /** Termina a ordem pela tela de sempre. @return array<string, mixed> resposta */
    public static function terminar(object $t, int $ordem, float $q): array
    {
        return $t->post("/manufacturing/production/{$ordem}/terminar-parte", ['quantidade' => $q], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json();
    }

    /** Quanto vale o que resta na filial: Σ quantidade × custo dos lotes que restam. */
    public static function valorEmEstoque(int $empresa, int $local): float
    {
        return round((float) DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $empresa)->where('t.location_id', $local)->where('t.status', 'received')
            ->sum(DB::raw('(l.quantity - l.quantity_sold - l.quantity_adjusted - l.quantity_returned - l.mfg_quantity_used) * l.purchase_price_inc_tax')), 2);
    }
}
