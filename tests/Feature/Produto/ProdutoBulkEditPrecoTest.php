<?php

declare(strict_types=1);

// Cobre UC-PBULK-09 (resources/js/Pages/Produto/BulkEdit.casos.md). G-2 rastreabilidade caso↔teste (ADR 0264).

use App\Product;
use App\Variation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Na edição em massa, o preço que a pessoa não mexeu não muda; o que ela digitou é o que fica gravado.
 *
 * ÂNCORA (contrato, não implementação): REGRA MESTRE de valor (proibicoes.md) + a conta que o Blade e o
 * Editar já fazem: com imposto = sem imposto + alíquota; margem = (venda ÷ compra − 1) × 100, sem imposto;
 * trocar o imposto mantém o preço sem imposto. Os números esperados foram feitos à mão.
 *
 * O envio é o da tela React: só o preço mexido (`default_purchase_price` e `sell_price_inc_tax`), e o que a
 * tela manda está travado em `tests/js/produto-edicao-em-massa-preco.test.tsx`.
 *
 * ⛔ Tenant 98 (ADR 0358). NUNCA biz=4.
 * ⚠️ SKIP sem schema MySQL: leia assertions, não "0 failed" (LC-13).
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente — roda na lane MySQL / CT 100.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente — rode com DB_CONNECTION=mysql no CT 100.');
    }
    $user = \App\User::where('business_id', $this->biz)->first();
    if (! $user) {
        $this->markTestSkipped('Sem user no business seeded.');
    }
    $this->actingAs($user);
    session(['user.business_id' => $this->biz, 'user.id' => $user->id, 'business.id' => $this->biz]);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    Permission::findOrCreate('product.update', 'web');
    $user->givePermissionTo('product.update');
});

function pbpImposto(int $biz, float $aliquota): ?int
{
    return $aliquota === 0.0 ? null : (int) DB::table('tax_rates')->insertGetId(['business_id' => $biz, 'name' => 'PBP ' . uniqid(), 'amount' => $aliquota, 'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now()]);
}

/** Grava os cinco preços: compra, compra com imposto, margem, venda, venda com imposto. */
function pbpGravar(int $variacao, array $p): void
{
    DB::table('variations')->where('id', $variacao)->update(array_combine(['default_purchase_price', 'dpp_inc_tax', 'profit_percent', 'default_sell_price', 'sell_price_inc_tax'], $p));
}

/** Os mesmos cinco, como o banco devolve. */
function pbpLer(int $variacao): array
{
    $v = DB::table('variations')->where('id', $variacao)->first();

    return array_map('floatval', [$v->default_purchase_price, $v->dpp_inc_tax, $v->profit_percent, $v->default_sell_price, $v->sell_price_inc_tax]);
}

/** Abre a matriz e devolve a linha do produto como a tela React a recebe. */
function pbpAbrir(mixed $t, int $produto): array
{
    $manifest = public_path('build-inertia/manifest.json');
    $r = $t->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1'])
        ->post('/products/bulk-edit', ['selected_products' => (string) $produto]);
    $t->flushHeaders();

    return $r->assertOk()->json('props.products.0');
}

/** Abre e salva pela tela, com os preços mexidos em `$mexidos` ([variação => campos]) e o imposto em `$imposto`. */
function pbpSalvar(mixed $t, int $produto, array $mexidos = [], int|null|false $imposto = false): void
{
    $linha = pbpAbrir($t, $produto);
    $t->postJson('/products/bulk-update', ['products' => [$produto => [
        'category_id' => $linha['categoryId'], 'sub_category_id' => $linha['subCategoryId'], 'brand_id' => $linha['brandId'],
        'tax' => $imposto === false ? $linha['tax'] : $imposto, 'product_locations' => $linha['productLocations'],
        'variations' => collect($linha['variations'])->mapWithKeys(fn ($v) => [$v['id'] => $mexidos[$v['id']] ?? []])->all(),
    ]]]);
    expect(session('status')['success'] ?? null)->toBe(1);
}

dataset('precos', [
    'sem imposto' => [0.0, [10, 10, 100, 20, 20]],
    '10%' => [10.0, [10, 11, 100, 20, 22]],
    '10% com centavos que arredondam' => [10.0, [18.1818, 20, 83.3352, 33.3333, 36.6666]],
    '10% com margem gravada por outra tela' => [10.0, [7.77, 8.55, 50, 11.66, 12.83]],
]);

it('UC-PBULK-09 · salvar sem mexer, duas vezes, não muda preço nenhum [V0]', function (float $aliquota, array $precos) {
    $f = EstoqueFixture::variableProduct($this->biz, 2);
    [$a, $b] = [$f->variationId(0), $f->variationId(1)];
    DB::table('products')->where('id', $f->productId)->update(['tax' => pbpImposto($this->biz, $aliquota)]);
    pbpGravar($a, $precos);
    pbpGravar($b, [5, 5, 40, 7, 7]);
    [$antesA, $antesB] = [pbpLer($a), pbpLer($b)];
    // Dois grupos de preço: um fixo e um em percentual.
    foreach (['fixed' => 19.9, 'percentage' => 90] as $tipo => $preco) {
        $g = DB::table('selling_price_groups')->insertGetId(['name' => 'PBP ' . $tipo . uniqid(), 'business_id' => $this->biz, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('variation_group_prices')->insert(['variation_id' => $a, 'price_group_id' => $g, 'price_inc_tax' => $preco, 'price_type' => $tipo, 'created_at' => now(), 'updated_at' => now()]);
    }
    $grupos = fn () => DB::table('variation_group_prices')->whereIn('variation_id', [$a, $b])->orderBy('id')->get(['variation_id', 'price_inc_tax', 'price_type'])->map(fn ($g) => (array) $g)->all();
    $antesGrupos = $grupos();

    pbpSalvar($this, $f->productId);
    pbpSalvar($this, $f->productId);

    expect(pbpLer($a))->toBe($antesA)->and(pbpLer($b))->toBe($antesB)->and($grupos())->toBe($antesGrupos)->and($antesGrupos)->toHaveCount(2);
})->with('precos');

it('UC-PBULK-09 · mudar um preço só muda o que depende dele [V0]', function (float $aliquota, array $antes, array $mexido, array $depois) {
    $f = EstoqueFixture::variableProduct($this->biz, 2);
    [$a, $b] = [$f->variationId(0), $f->variationId(1)];
    DB::table('products')->where('id', $f->productId)->update(['tax' => pbpImposto($this->biz, $aliquota)]);
    pbpGravar($a, $antes);
    pbpGravar($b, $antes);
    $outra = pbpLer($b);

    pbpSalvar($this, $f->productId, [$a => $mexido]);
    expect(pbpLer($a))->toEqualWithDelta($depois, 0.0001)->and(pbpLer($b))->toBe($outra);
    // Salvar de novo sem mexer não anda mais nada.
    $gravado = pbpLer($a);
    pbpSalvar($this, $f->productId);
    expect(pbpLer($a))->toBe($gravado);
})->with([
    'venda, sem imposto: 20 → 25' => [0.0, [10, 10, 100, 20, 20], ['sell_price_inc_tax' => 25], [10, 10, 150, 25, 25]],
    'venda, 10%: 22 → 33 com imposto' => [10.0, [10, 11, 100, 20, 22], ['sell_price_inc_tax' => 33], [10, 11, 200, 30, 33]],
    'venda, 10%, arredonda: 19,99 com imposto' => [10.0, [10, 11, 100, 20, 22], ['sell_price_inc_tax' => 19.99], [10, 11, 81.727, 18.1727, 19.99]],
    'compra, 10%: 10 → 16' => [10.0, [10, 11, 100, 20, 22], ['default_purchase_price' => 16], [16, 17.6, 25, 20, 22]],
    'compra e venda, 10%' => [10.0, [10, 11, 100, 20, 22], ['default_purchase_price' => 16, 'sell_price_inc_tax' => 44], [16, 17.6, 150, 40, 44]],
    'compra zero não divide por zero' => [10.0, [10, 11, 100, 20, 22], ['default_purchase_price' => 0], [0, 0, 0, 20, 22]],
]);

it('UC-PBULK-09 · trocar só o imposto mantém o preço sem imposto e a margem, como no Editar [V0]', function (float $de, array $antes, float $para, array $depois) {
    $f = EstoqueFixture::singleProduct($this->biz);
    $v = $f->variationId(0);
    DB::table('products')->where('id', $f->productId)->update(['tax' => pbpImposto($this->biz, $de)]);
    pbpGravar($v, $antes);

    pbpSalvar($this, $f->productId, [], pbpImposto($this->biz, $para));
    expect(pbpLer($v))->toEqualWithDelta($depois, 0.0001);
})->with([
    '0 → 10%' => [0.0, [10, 10, 100, 20, 20], 10.0, [10, 11, 100, 20, 22]],
    '10% → sem imposto' => [10.0, [10, 11, 100, 20, 22], 0.0, [10, 10, 100, 20, 20]],
]);

it('UC-PBULK-09 · trocar só a marca não muda preço nenhum [V0]', function () {
    $f = EstoqueFixture::singleProduct($this->biz);
    $v = $f->variationId(0);
    DB::table('products')->where('id', $f->productId)->update(['tax' => pbpImposto($this->biz, 10.0)]);
    pbpGravar($v, [18.1818, 20, 83.3352, 33.3333, 36.6666]);
    $antes = pbpLer($v);
    $marca = DB::table('brands')->insertGetId(['business_id' => $this->biz, 'name' => 'PBP ' . uniqid(), 'created_by' => EstoqueFixture::userId($this->biz), 'created_at' => now(), 'updated_at' => now()]);
    $linha = pbpAbrir($this, $f->productId);

    $this->postJson('/products/bulk-update', ['products' => [$f->productId => ['category_id' => null, 'sub_category_id' => null, 'brand_id' => $marca, 'tax' => $linha['tax'], 'product_locations' => $linha['productLocations'], 'variations' => [$v => []]]]]);
    expect((int) Product::findOrFail($f->productId)->brand_id)->toBe($marca)->and(pbpLer($v))->toBe($antes);
});
