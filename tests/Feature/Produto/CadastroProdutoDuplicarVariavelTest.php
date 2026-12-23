<?php

declare(strict_types=1);

// Cobre UC-PCAD-40 (resources/js/Pages/Produto/Create.casos.md) — G-2 rastreabilidade caso↔teste.

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Duplicar produto variável no Novo produto: o servidor manda a grade do original (UC-PCAD-40).
 *
 * ÂNCORA (contrato, não implementação): paridade com o Blade ao duplicar
 * (`getProductVariationFormPart` com `action=duplicate` e `edit_product_variation_row.blade.php`):
 * o mesmo modelo, os mesmos valores e os preços sem imposto, e o sub-SKU em branco
 * (`$action == 'edit' ? $variation->sub_sku : null`). Antes a tela React abria a cópia do variável
 * com a grade vazia.
 *
 * ⛔ Tenant canônico de teste = 98 (ADR 0358). NUNCA biz=4.
 */
uses(DatabaseTransactions::class);

function pcdupVisitaInertia(): array
{
    return [
        'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
    ];
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente — roda na lane MySQL / CT 100.');
    }
    try {
        $this->business = $this->seededTenant(); // biz=98 (ADR 0358 — nunca biz=4).
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente — rode com DB_CONNECTION=mysql no CT 100.');
    }
    $this->user = User::where('business_id', $this->business->id)->first();
    if (! $this->user) {
        $this->markTestSkipped('Sem user no business seeded.');
    }
    $biz = (int) $this->business->id;
    $this->modelo = (int) DB::table('variation_templates')->insertGetId([
        'business_id' => $biz, 'name' => 'PCDUP Tamanho', 'created_at' => now(), 'updated_at' => now(),
    ]);
    foreach (['P', 'M'] as $valor) {
        DB::table('variation_value_templates')->insert([
            'name' => $valor, 'variation_template_id' => $this->modelo, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $this->actingAs($this->user);
    session([
        'user.business_id' => $biz, 'user.id' => (int) $this->user->id, 'business.id' => $biz,
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    Permission::findOrCreate('product.create', 'web');
    $this->user->givePermissionTo(['product.create']);
});

it('UC-PCAD-40 · duplicar o variável manda o modelo, os valores e os preços do original', function () {
    $biz = (int) $this->business->id;
    $nome = 'Produto UC-PCAD-40 ' . uniqid();
    // Conta à mão: P 10 + 100% = 20; M 15 + 150% = 37,5 (sem imposto).
    $linha = ['variation_template_id' => $this->modelo, 'variations' => [
        ['value' => 'P', 'variation_value_id' => '', 'sub_sku' => '', 'default_purchase_price' => '10', 'dpp_inc_tax' => '10',
            'profit_percent' => '100', 'default_sell_price' => '20', 'sell_price_inc_tax' => '20'],
        ['value' => 'M', 'variation_value_id' => '', 'sub_sku' => '', 'default_purchase_price' => '15', 'dpp_inc_tax' => '15',
            'profit_percent' => '150', 'default_sell_price' => '37,5', 'sell_price_inc_tax' => '37,5'],
    ]];
    $this->post('/products', [
        'name' => $nome, 'sku' => '', 'type' => 'variable', 'sku_type' => 'with_out_variation',
        'unit_id' => EstoqueFixture::unitId($biz), 'tax_type' => 'exclusive', 'enable_stock' => 1,
        'product_variation' => [0 => $linha],
    ])->assertSessionHasNoErrors();
    $produto = DB::table('products')->where('business_id', $biz)->where('name', $nome)->first();
    expect($produto)->not->toBeNull();

    $r = $this->withHeaders(pcdupVisitaInertia())->get('/products/create?d=' . $produto->id)
        ->assertOk()->assertJsonPath('component', 'Produto/Create');

    // Nenhuma chave a mais: o sub-SKU do original não vai para a cópia (o servidor gera um novo ao salvar).
    // `toEqual`, e não `toBe`: no JSON o 10.0 chega como inteiro 10.
    expect($r->json('props.duplicateProduct.grade'))->toEqual([
        'modeloId' => $this->modelo,
        'valores' => [
            ['nome' => 'P', 'compra' => 10.0, 'margem' => 100.0, 'venda' => 20.0],
            ['nome' => 'M', 'compra' => 15.0, 'margem' => 150.0, 'venda' => 37.5],
        ],
    ]);
});

it('UC-PCAD-40 · controle: duplicar o simples não manda grade', function () {
    $biz = (int) $this->business->id;
    $simples = EstoqueFixture::singleProduct($biz, false)->productId;

    $r = $this->withHeaders(pcdupVisitaInertia())->get('/products/create?d=' . $simples)->assertOk();

    expect($r->json('props.duplicateProduct.id'))->toBe((int) $simples);
    expect($r->json('props.duplicateProduct.grade'))->toBeNull();
});
