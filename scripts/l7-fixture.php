<?php
// Fixture da medição do lote 7. Só roda no app efêmero do CI, tenant fictício 98 (ADR 0358).
use Illuminate\Support\Facades\DB;
if (! app()->environment('testing') || DB::connection()->getDatabaseName() !== 'oimpresso_test') { throw new RuntimeException('só no CI'); }
$b = 98; $u = 98; $t = now();
DB::table('subscriptions')->insert(['id' => 900096, 'business_id' => $b, 'package_id' => 900001, 'start_date' => '2026-01-01', 'end_date' => '2099-12-31', 'package_price' => 0,
    'package_details' => json_encode(['name' => 'Fixture Vestuário', 'vestuario_module' => '1']), 'created_id' => $u, 'status' => 'approved']);
app(Modules\Vestuario\Services\VestuarioSettingsResolver::class)->forBusiness($b)->set('remarcacao.enabled', true);
$un = DB::table('units')->insertGetId(['business_id' => $b, 'actual_name' => 'Unidade', 'short_name' => 'Un', 'allow_decimal' => 0, 'created_by' => $u]);
$cat = DB::table('categories')->insertGetId(['name' => 'Camisetas', 'business_id' => $b, 'parent_id' => 0, 'created_by' => $u, 'category_type' => 'product', 'created_at' => $t, 'updated_at' => $t]);
foreach (['Verão24' => 'V', 'Inverno24' => 'I'] as $col => $s) {
    foreach ([['Camiseta básica', 'CB', ['P', 'M', 'G'], 59.9], ['Regata canelada', 'RC', ['Único'], 49.9], ['Camiseta estampa', 'CE', ['M', 'G'], 79.9]] as [$n, $k, $tams, $preco]) {
        $p = DB::table('products')->insertGetId(['name' => "$col $n", 'business_id' => $b, 'type' => 'variable', 'unit_id' => $un, 'category_id' => $cat, 'sku' => "$k-$s", 'barcode_type' => 'C128',
            'enable_stock' => 0, 'not_for_selling' => 0, 'is_inactive' => 0, 'tax_type' => 'exclusive', 'created_by' => $u]);
        $pv = DB::table('product_variations')->insertGetId(['product_id' => $p, 'name' => 'Tamanho', 'is_dummy' => 0]);
        foreach ($tams as $tam) { DB::table('variations')->insert(['name' => $tam, 'product_id' => $p, 'product_variation_id' => $pv, 'sub_sku' => "$k-$s-".mb_substr($tam, 0, 1),
            'default_purchase_price' => 20, 'dpp_inc_tax' => 20, 'profit_percent' => 0, 'default_sell_price' => $preco, 'sell_price_inc_tax' => $preco]); }
    }
}
echo 'fixture ok variacoes='.DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $b)->count().PHP_EOL;
