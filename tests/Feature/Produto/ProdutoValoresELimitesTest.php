<?php

declare(strict_types=1);

// Cobre UC-PCAD-36 (Create.casos.md) e UC-PEDIT-39 (Edit.casos.md) — resources/js/Pages/Produto.
// G-2 rastreabilidade caso↔teste (ADR 0264).

use App\Product;
use App\Variation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * O servidor recusa o que o banco guardaria diferente do digitado, e o que não existe na operação:
 * preço negativo, validade acima da coluna, nome cortado, margem que arredonda para 100%, NCM só de
 * zeros, sub-SKU repetido, produto sem nome ou unidade no Editar. SKU "0" é um SKU, não "em branco".
 *
 * ÂNCORA (contrato, não implementação): REGRA MESTRE de valor (proibicoes.md) — o gravado é o digitado —
 * + CU-PROD-01 (nome, SKU e unidade), CU-PROD-16 (NCM) e CU-PROD-21 (margem alvo acima de 0 e abaixo
 * de 100) do SDD. Os limites de tamanho são os das colunas (`varchar(191)`, `decimal(4,2)`); a conexão
 * não é estrita, então sem a recusa o banco corta em silêncio.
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
        $this->business = $this->seededTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente — rode com DB_CONNECTION=mysql no CT 100.');
    }
    $this->user = \App\User::where('business_id', $this->business->id)->first();
    if (! $this->user) {
        $this->markTestSkipped('Sem user no business seeded.');
    }
    $this->actingAs($this->user);
    session([
        'user.business_id' => $this->business->id, 'user.id' => $this->user->id, 'business.id' => $this->business->id,
        'business.enable_product_expiry' => 1,
    ]);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    foreach (['product.create', 'product.update', 'access_all_locations'] as $permissao) {
        Permission::findOrCreate($permissao, 'web');
        $this->user->givePermissionTo($permissao);
    }
    $this->biz = (int) $this->business->id;
});

function vlimNovo(int $biz, string $nome, array $extra = []): array
{
    return $extra + [
        'name' => $nome, 'sku' => '', 'type' => 'single', 'unit_id' => EstoqueFixture::unitId($biz),
        'tax_type' => 'exclusive', 'barcode_type' => 'C128', 'enable_stock' => 1,
        'single_dpp' => '10,00', 'single_dpp_inc_tax' => '10,00', 'profit_percent' => '0', 'single_dsp' => '20,00', 'single_dsp_inc_tax' => '20,00',
    ];
}

function vlimEditar(Product $p, array $extra = []): array
{
    return $extra + [
        'name' => $p->name, 'sku' => $p->sku, 'brand_id' => '', 'unit_id' => $p->unit_id, 'category_id' => '',
        'tax' => '', 'tax_type' => $p->tax_type, 'barcode_type' => $p->barcode_type, 'alert_quantity' => '',
        'weight' => '', 'product_description' => '', 'product_locations' => [],
    ];
}

/** Simples com compra 10 e venda 20. */
function vlimSimples(int $biz): array
{
    $f = EstoqueFixture::singleProduct($biz);
    Variation::whereKey($f->variationId(0))->update(['default_purchase_price' => 10, 'dpp_inc_tax' => 10, 'default_sell_price' => 20, 'sell_price_inc_tax' => 20]);

    return [Product::findOrFail($f->productId), $f->variationId(0)];
}

it('UC-PCAD-36 · Novo e cadastro rápido recusam preço negativo e nada nasce [V0]', function (string $rota, string $campo) {
    $nome = 'Produto UC-PCAD-36 ' . uniqid();

    $this->post($rota, vlimNovo($this->biz, $nome, [$campo => '-5,00']))->assertSessionHasErrors([$campo]);
    expect(Product::where('name', $nome)->exists())->toBeFalse();
})->with(['/products', '/products/save_quick_product'])->with(['single_dpp', 'single_dpp_inc_tax', 'single_dsp', 'single_dsp_inc_tax']);

it('UC-PCAD-36 · lucro negativo e preço zero continuam aceitos [V0]', function () {
    $nome = 'Produto UC-PCAD-36 prejuízo ' . uniqid();
    $precos = ['single_dpp' => '10,00', 'single_dpp_inc_tax' => '10,00', 'profit_percent' => '-100', 'single_dsp' => '0', 'single_dsp_inc_tax' => '0'];

    $this->post('/products', vlimNovo($this->biz, $nome, $precos))->assertSessionHasNoErrors();
    $v = Variation::where('product_id', Product::where('name', $nome)->value('id'))->firstOrFail();
    expect((float) $v->profit_percent)->toBe(-100.0)->and((float) $v->default_sell_price)->toBe(0.0);
});

it('UC-PCAD-36 · a grade do Novo e o kit recusam preço negativo [V0]', function () {
    $modelo = \App\VariationTemplate::create(['name' => 'Tam ' . uniqid(), 'business_id' => $this->biz]);
    $linha = ['value' => 'P', 'default_purchase_price' => '10', 'dpp_inc_tax' => '10', 'profit_percent' => '0', 'default_sell_price' => '-1', 'sell_price_inc_tax' => '-1'];
    $grade = ['type' => 'variable', 'product_variation' => [['variation_template_id' => $modelo->id, 'variations' => [$linha]]]];
    $nome = 'Produto UC-PCAD-36 grade ' . uniqid();
    $this->post('/products', vlimNovo($this->biz, $nome, $grade))->assertSessionHasErrors(['product_variation']);

    $kit = ['type' => 'combo', 'item_level_purchase_price_total' => '10', 'purchase_price_inc_tax' => '10', 'selling_price' => '-1', 'selling_price_inc_tax' => '-1'];
    $this->post('/products', vlimNovo($this->biz, $nome, $kit))->assertSessionHasErrors(['selling_price']);
    expect(Product::where('name', $nome)->exists())->toBeFalse();
});

it('UC-PCAD-36 · valor que o banco cortaria é recusado e nada nasce', function (array $extra, string $campo) {
    $sku = 'VLIM' . strtoupper(uniqid());
    $this->post('/products', $extra + vlimNovo($this->biz, 'Produto UC-PCAD-36 limite', ['sku' => $sku]))->assertSessionHasErrors([$campo]);
    expect(Product::where('business_id', $this->biz)->where('sku', $sku)->exists())->toBeFalse();
})->with([
    'nome com 192' => [['name' => str_repeat('ã', 192)], 'name'],
    'validade de 100 dias' => [['expiry_period' => '100', 'expiry_period_type' => 'days'], 'expiry_period'],
    'validade negativa' => [['expiry_period' => '-1', 'expiry_period_type' => 'months'], 'expiry_period'],
    'margem 99,995' => [['politica_preco' => 'margem', 'margem_alvo_pct' => '99.995'], 'margem_alvo_pct'],
    'margem 0,001' => [['politica_preco' => 'margem', 'margem_alvo_pct' => '0.001'], 'margem_alvo_pct'],
    'NCM só de zeros' => [['ncm' => '00000000'], 'ncm'],
]);

it('UC-PCAD-36 · SKU com 192 letras é recusado e com 191 é gravado inteiro', function () {
    $nome = 'Produto UC-PCAD-36 sku ' . uniqid();
    $sku191 = str_pad(strtoupper(uniqid('S')), 191, 'X');

    $this->post('/products', vlimNovo($this->biz, $nome, ['sku' => $sku191 . 'X']))->assertSessionHasErrors(['sku']);
    $this->post('/products', vlimNovo($this->biz, $nome, ['sku' => $sku191]))->assertSessionHasNoErrors();
    expect(Product::where('name', $nome)->value('sku'))->toBe($sku191);
});

it('UC-PCAD-36 · no limite, o que foi digitado é o que fica gravado', function () {
    $nome = str_pad('UC-PCAD-36 ' . uniqid(), 191, 'x');
    $this->post('/products', vlimNovo($this->biz, $nome, [
        'expiry_period' => '99,99', 'expiry_period_type' => 'days', 'politica_preco' => 'margem', 'margem_alvo_pct' => '99.99',
    ]))->assertSessionHasNoErrors();

    $p = Product::where('name', $nome)->firstOrFail();
    expect((float) $p->expiry_period)->toBe(99.99)->and((float) $p->getAttribute('margem_alvo_pct'))->toBe(99.99);
});

it('UC-PCAD-36 · o cadastro rápido da lista recusa nome com 192 letras', function () {
    EstoqueFixture::locationId($this->biz);
    $this->postJson('/products/cadastro-rapido', [
        'name' => str_repeat('n', 192), 'unit_id' => EstoqueFixture::unitId($this->biz), 'compra' => '1', 'venda' => '2', 'enable_stock' => 0,
    ])->assertStatus(422)->assertJsonValidationErrors(['name']);
});

it('UC-PCAD-36 · SKU "0" digitado fica "0", não vira SKU gerado', function (string $rota) {
    Product::where('business_id', $this->biz)->where('sku', '0')->update(['sku' => 'ERA-ZERO']);
    Variation::where('sub_sku', '0')->update(['sub_sku' => 'ERA-ZERO']);
    $nome = 'Produto UC-PCAD-36 zero ' . uniqid();

    $this->post($rota, vlimNovo($this->biz, $nome, ['sku' => '0']))->assertSessionHasNoErrors();
    expect(Product::where('name', $nome)->value('sku'))->toBe('0');
})->with(['/products', '/products/save_quick_product']);

it('UC-PEDIT-39 · Editar recusa o produto sem nome ou sem unidade e nada muda', function (array $extra, string $campo) {
    [$p] = vlimSimples($this->biz);

    $this->put("/products/{$p->id}", vlimEditar($p, $extra + ['product_description' => 'não pode gravar']))->assertSessionHasErrors([$campo]);
    $depois = Product::findOrFail($p->id);
    expect($depois->name)->toBe($p->name)->and($depois->unit_id)->toBe($p->unit_id)->and($depois->product_description)->not->toBe('não pode gravar');
})->with([
    'sem nome' => [['name' => ''], 'name'],
    'nome só com espaço' => [['name' => '   '], 'name'],
    'sem unidade' => [['unit_id' => ''], 'unit_id'],
]);

it('UC-PEDIT-39 · Editar recusa preço negativo e o preço gravado fica [V0]', function () {
    [$p, $v] = vlimSimples($this->biz);
    $precos = fn (string $venda) => ['single_variation_id' => $v, 'single_dpp' => '10', 'single_dpp_inc_tax' => '10', 'profit_percent' => '0', 'single_dsp' => $venda, 'single_dsp_inc_tax' => $venda];

    $this->put("/products/{$p->id}", vlimEditar($p, $precos('-1,00')))->assertSessionHasErrors(['single_dsp']);
    expect((float) Variation::findOrFail($v)->default_sell_price)->toBe(20.0);

    $this->put("/products/{$p->id}", vlimEditar($p, $precos('30,50')))->assertSessionHasNoErrors();
    expect((float) Variation::findOrFail($v)->default_sell_price)->toBe(30.5);
});

it('UC-PEDIT-39 · a grade do Editar recusa preço negativo e sub-SKU repetido, e a troca entre linhas passa [V0]', function () {
    $f = EstoqueFixture::variableProduct($this->biz, 2);
    [$v1, $v2] = [$f->variationId(0), $f->variationId(1)];
    $p = Product::findOrFail($f->productId);
    [$s1, $s2] = [Variation::findOrFail($v1)->sub_sku, Variation::findOrFail($v2)->sub_sku];
    $outro = Product::findOrFail(EstoqueFixture::singleProduct($this->biz)->productId)->sku;
    $salvar = fn (array $linhas) => $this->put("/products/{$p->id}", vlimEditar($p, ['variacoes_editadas' => $linhas]));

    $salvar([$v1 => ['dsp' => '-1']])->assertSessionHasErrors(['product_variation']);
    $salvar([$v1 => ['sub_sku' => $s2]])->assertSessionHasErrors(['product_variation' => "O SKU {$s2} aparece em mais de um valor da variação."]);
    $salvar([$v1 => ['sub_sku' => $outro]])->assertSessionHasErrors(['product_variation' => "O SKU {$outro} já existe em outro produto."]);
    expect(Variation::findOrFail($v1)->sub_sku)->toBe($s1);

    $salvar([$v1 => ['sub_sku' => $s2, 'dsp' => '7,5'], $v2 => ['sub_sku' => $s1]])->assertSessionHasNoErrors();
    expect(Variation::findOrFail($v1)->sub_sku)->toBe($s2)->and(Variation::findOrFail($v2)->sub_sku)->toBe($s1);
    expect((float) Variation::findOrFail($v1)->default_sell_price)->toBe(7.5);
});

it('UC-PEDIT-39 · sub-SKU que já estava repetido não impede de mudar o preço da linha', function () {
    $f = EstoqueFixture::variableProduct($this->biz, 2);
    $v1 = $f->variationId(0);
    $repetido = Variation::findOrFail($f->variationId(1))->sub_sku;
    DB::table('variations')->where('id', $v1)->update(['sub_sku' => $repetido]);
    $p = Product::findOrFail($f->productId);

    $this->put("/products/{$p->id}", vlimEditar($p, ['variacoes_editadas' => [$v1 => ['sub_sku' => $repetido, 'dsp' => '9,9']]]))->assertSessionHasNoErrors();
    expect((float) Variation::findOrFail($v1)->default_sell_price)->toBe(9.9);
});

it('UC-PEDIT-39 · Editar recusa NCM só de zeros, validade e margem fora do limite', function (array $extra, string $campo) {
    [$p] = vlimSimples($this->biz);
    $this->put("/products/{$p->id}", vlimEditar($p, $extra))->assertSessionHasErrors([$campo]);
})->with([
    'NCM' => [['ncm' => '00000000'], 'ncm'],
    'validade' => [['expiry_period' => '100', 'expiry_period_type' => 'days'], 'expiry_period'],
    'margem' => [['politica_preco' => 'margem', 'margem_alvo_pct' => '99.995'], 'margem_alvo_pct'],
    'nome' => [['name' => str_repeat('n', 192)], 'name'],
]);

it('UC-PEDIT-39 · a quantidade do item do kit com vírgula é gravada como número [V0]', function () {
    $item = EstoqueFixture::singleProduct($this->biz)->variationId(0);
    [$kit, $v] = vlimSimples($this->biz);
    DB::table('products')->where('id', $kit->id)->update(['type' => 'combo']);

    $this->put("/products/{$kit->id}", vlimEditar($kit, [
        'combo_variation_id' => $v, 'item_level_purchase_price_total' => '15', 'purchase_price_inc_tax' => '15', 'profit_percent' => '0',
        'selling_price' => '30', 'selling_price_inc_tax' => '30', 'composition_variation_id' => [$item], 'quantity' => ['1,5'], 'unit' => [$kit->unit_id],
    ]))->assertSessionHasNoErrors();

    expect(Variation::findOrFail($v)->combo_variations[0]['quantity'])->toBe(1.5);
});
