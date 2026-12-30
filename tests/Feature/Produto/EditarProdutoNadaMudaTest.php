<?php

declare(strict_types=1);

// Cobre UC-PEDIT-40, UC-PEDIT-41, UC-PEDIT-42 e UC-PEDIT-46 (resources/js/Pages/Produto/Edit.casos.md) e UC-PCAD-42
// (resources/js/Pages/Produto/Create.casos.md) — G-2 rastreabilidade caso↔teste.

use App\Product;
use App\System;
use App\User;
use App\Variation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;

/**
 * Abrir o Editar React e salvar sem mexer em nada não muda NENHUMA coluna do produto.
 *
 * O produto nasce cheio (todos os campos que a tela não mostra inclusive), o teste lê as props que o
 * servidor entrega à tela, monta o envio como o Edit.tsx monta e compara as tabelas antes e depois. As
 * chaves do envio vêm do mesmo arquivo que o Vitest usa para conferir a tela
 * (tests/fixtures/produto-editar-envio.json): se a tela mudar o envio, os dois lados precisam mudar.
 *
 * ⛔ Tenant 98 (ADR 0358). NUNCA biz=4.
 */
uses(DatabaseTransactions::class);

function pnadaVisita(): array
{
    return [
        'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
    ];
}

/** Dá valor a todas as colunas editáveis do produto, inclusive as que só um módulo ou a tela antiga gravam. */
function pnadaEncher(EstoqueProduto $p, int $biz, int $uid): void
{
    $agora = ['created_at' => now(), 'updated_at' => now()];
    $categoria = DB::table('categories')->insertGetId(['name' => 'NM Placas', 'business_id' => $biz, 'parent_id' => 0, 'created_by' => $uid, 'category_type' => 'product'] + $agora);
    $sub = DB::table('categories')->insertGetId(['name' => 'NM ACM', 'business_id' => $biz, 'parent_id' => $categoria, 'created_by' => $uid, 'category_type' => 'product'] + $agora);
    $segunda = DB::table('units')->insertGetId(['business_id' => $biz, 'actual_name' => 'NM Chapa', 'short_name' => 'NMc', 'allow_decimal' => 1, 'created_by' => $uid] + $agora);
    $campos = [];
    for ($i = 1; $i <= 20; $i++) {
        $campos["product_custom_field{$i}"] = "valor {$i}";
    }
    DB::table('products')->where('id', $p->productId)->update($campos + [
        'brand_id' => DB::table('brands')->insertGetId(['business_id' => $biz, 'name' => 'NM Marca', 'created_by' => $uid] + $agora),
        'category_id' => $categoria, 'sub_category_id' => $sub,
        'secondary_unit_id' => $segunda, 'sub_unit_ids' => json_encode([$segunda]),
        'tax' => DB::table('tax_rates')->insertGetId(['business_id' => $biz, 'name' => 'NM 18', 'amount' => 18, 'created_by' => $uid] + $agora),
        'tax_type' => 'inclusive', 'warranty_id' => DB::table('warranties')->insertGetId(['business_id' => $biz, 'name' => 'NM 12 meses', 'duration' => 12, 'duration_type' => 'months'] + $agora),
        'enable_stock' => 1, 'alert_quantity' => 1.1255, 'expiry_period' => 6.5, 'expiry_period_type' => 'months',
        'enable_sr_no' => 1, 'not_for_selling' => 1, 'is_inactive' => 0, 'weight' => '1,75',
        'image' => 'nm.png', 'woocommerce_media_id' => 77, 'woocommerce_product_id' => 88, 'woocommerce_disable_sync' => 1,
        'product_description' => '<p>Placa <strong>ACM</strong></p>', 'preparation_time_in_minutes' => 45,
        'ncm' => '39269090', 'cest' => '1001100', 'perc_icms' => 12.5, 'perc_pis' => 1.65, 'cfop_interno' => '5102', 'cst_csosn' => '102',
        'origem_mercadoria' => 2, 'peso_liquido' => 1.125, 'largura_cm' => 30.5, 'altura_cm' => 20.25, 'comprimento_cm' => 10,
        'politica_preco' => 'margem', 'margem_alvo_pct' => 40, 'tipo_item' => 'materia_prima', 'kit_na_nota' => 'pecas',
        'officeimpresso_codigo' => 'NM-1',
    ]);
    $local = EstoqueFixture::locationId($biz, '-NM');
    DB::table('product_locations')->insert(['product_id' => $p->productId, 'location_id' => $local]);
    DB::table('product_racks')->insert(['business_id' => $biz, 'location_id' => $local, 'product_id' => $p->productId, 'rack' => 'A1', 'row' => '2', 'position' => '3'] + $agora);
    DB::table('products')->where('id', $p->productId)->update(['local_padrao_id' => $local]);
    $grupo = DB::table('selling_price_groups')->insertGetId(['business_id' => $biz, 'name' => 'NM Revenda'] + $agora);
    foreach ($p->variations as $i => $v) {
        // Quatro casas: se a tela devolvesse o preço arredondado a duas, a comparação acusaria.
        Variation::whereKey($v['variation_id'])->update(['default_purchase_price' => 10.1234, 'dpp_inc_tax' => 11.9456, 'profit_percent' => 25.4321, 'default_sell_price' => 12.6987, 'sell_price_inc_tax' => 14.9845]);
        DB::table('variation_group_prices')->insert(['variation_id' => $v['variation_id'], 'price_group_id' => $grupo, 'price_inc_tax' => 13.5555, 'price_type' => 'fixed'] + $agora);
        EstoqueFixture::setStock($p, $i, $local, 7.25);
    }
}

/** O envio do Edit.tsx quando ninguém mexe: o `useForm` com o que o servidor entregou. */
function pnadaEnvio(array $props): array
{
    $p = $props['product'];
    $campos = [];
    foreach ($p['camposPersonalizados'] as $n => $valor) {
        $campos["product_custom_field{$n}"] = $valor ?? '';
    }
    $envio = $campos + [
        'name' => $p['name'], 'sku' => $p['sku'], 'brand_id' => $p['brandId'] ?? '', 'unit_id' => $p['unitId'] ?? '',
        'category_id' => $p['categoryId'] ?? '', 'sub_category_id' => $p['subCategoryId'] ?? '',
        'sub_unit_ids' => array_map('intval', $p['subUnitIds'] ?? []), 'enable_sr_no' => $p['enableSrNo'] ? 1 : 0,
        'tax' => $p['tax'] ?? '', 'tax_type' => $p['taxType'], 'origem_mercadoria' => $p['origemMercadoria'],
        'barcode_type' => $p['barcodeType'], 'alert_quantity' => $p['alertQuantity'] === null ? '' : str_replace('.', ',', (string) $p['alertQuantity']),
        'weight' => $p['weight'] ?? '', 'peso_liquido' => $p['pesoLiquido'] ?? '', 'largura_cm' => $p['larguraCm'] ?? '',
        'altura_cm' => $p['alturaCm'] ?? '', 'comprimento_cm' => $p['comprimentoCm'] ?? '',
        'product_description' => $p['productDescription'] ?? '', 'product_locations' => $p['productLocations'],
        'warranty_id' => $p['warrantyId'] ?? '', 'expiry_period' => $p['expiryPeriod'] !== null ? (string) $p['expiryPeriod'] : '',
        'expiry_period_type' => $p['expiryPeriodType'] ?? '',
    ];
    $chaves = json_decode((string) file_get_contents(base_path('tests/fixtures/produto-editar-envio.json')), true);
    if ($p['enableStock']) {
        $envio['product_racks_update'] = array_map(fn (array $r): array => ['rack' => $r['rack'] ?? '', 'row' => $r['row'] ?? '', 'position' => $r['position'] ?? ''], $props['rackDetails']);
        $envio['local_padrao_id'] = $p['localPadraoId'] ?? '';
    }
    expect(array_keys($envio))->toEqualCanonicalizing([...$chaves['sempre'], ...($p['enableStock'] ? $chaves['com_estoque_e_endereco'] : [])]);

    return $envio;
}

/** Tudo o que pertence ao produto, linha por linha, sem as datas de alteração. */
function pnadaRetrato(int $id): array
{
    $variacoes = DB::table('variations')->where('product_id', $id)->pluck('id')->all();
    $linhas = fn ($consulta): array => $consulta->get()->map(fn ($l): array => array_diff_key((array) $l, ['updated_at' => 1]))->all();

    return [
        'products' => $linhas(DB::table('products')->where('id', $id)),
        'variations' => $linhas(DB::table('variations')->where('product_id', $id)->orderBy('id')),
        'product_variations' => $linhas(DB::table('product_variations')->where('product_id', $id)->orderBy('id')),
        'product_locations' => $linhas(DB::table('product_locations')->where('product_id', $id)->orderBy('location_id')),
        'product_racks' => $linhas(DB::table('product_racks')->where('product_id', $id)->orderBy('id')),
        'variation_group_prices' => $linhas(DB::table('variation_group_prices')->whereIn('variation_id', $variacoes)->orderBy('id')),
        'variation_location_details' => $linhas(DB::table('variation_location_details')->where('product_id', $id)->orderBy('id')),
    ];
}

function pnadaSalvou(TestResponse $r): void
{
    $r->assertSessionHasNoErrors();
    expect(session('status.success'))->toBe(1, (string) session('status.msg'));
}

function pnadaProduto(string $tipo, int $biz): EstoqueProduto
{
    if ($tipo !== 'combo') {
        return $tipo === 'single' ? EstoqueFixture::singleProduct($biz) : EstoqueFixture::variableProduct($biz, 3);
    }
    $item = EstoqueFixture::singleProduct($biz);
    $kit = EstoqueFixture::singleProduct($biz);
    DB::table('products')->where('id', $kit->productId)->update(['type' => 'combo']);
    DB::table('variations')->where('id', $kit->variations[0]['variation_id'])->update(['combo_variations' => json_encode([
        ['variation_id' => $item->variations[0]['variation_id'], 'quantity' => 2.5, 'unit_id' => $item->unitId],
    ])]);

    return $kit;
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente — roda na lane MySQL / CT 100.');
    }
    try {
        $this->business = $this->seededTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente — rode com DB_CONNECTION=mysql no CT 100.');
    }
    $this->user = User::where('business_id', $this->business->id)->first();
    if (! $this->user) {
        $this->markTestSkipped('Sem user no business seeded.');
    }
    // WooCommerce e Reparos instalados: são os módulos que põem coluna própria no cadastro do produto.
    foreach (['woocommerce_version', 'repair_version'] as $chave) {
        System::where('key', $chave)->delete();
        System::create(['key' => $chave, 'value' => '1.0']);
    }
    $this->actingAs($this->user);
    session([
        'user.business_id' => (int) $this->business->id, 'user.id' => (int) $this->user->id, 'business.id' => (int) $this->business->id,
        'business.enable_category' => 1, 'business.enable_sub_category' => 1, 'business.enable_sub_units' => 1,
        'business.enable_product_expiry' => 1, 'business.expiry_type' => 'add_manufacturing',
        'business.enable_racks' => 1, 'business.enable_row' => 1, 'business.enable_position' => 1,
        'business.common_settings' => ['enable_secondary_unit' => 1, 'enable_product_warranty' => 1],
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    foreach (['product.create', 'product.update', 'access_all_locations'] as $permissao) {
        Permission::findOrCreate($permissao, 'web');
        $this->user->givePermissionTo($permissao);
    }
});

it('UC-PEDIT-40 · abrir e salvar sem mexer não muda nenhuma coluna do produto', function (string $tipo) {
    $p = pnadaProduto($tipo, (int) $this->business->id);
    pnadaEncher($p, (int) $this->business->id, (int) $this->user->id);
    $antes = pnadaRetrato($p->productId);

    $props = $this->withHeaders(pnadaVisita())->get("/products/{$p->productId}/edit")->assertOk()->json('props');
    pnadaSalvou($this->withHeaders(pnadaVisita())->putJson("/products/{$p->productId}", pnadaEnvio($props)));

    expect(pnadaRetrato($p->productId))->toEqual($antes);
})->with(['simples' => 'single', 'com variação' => 'variable', 'composto' => 'combo']);

it('UC-PEDIT-40 · cada campo que a tela só manda quando a pessoa mexe grava quando vem', function () {
    $p = pnadaProduto('single', (int) $this->business->id);
    pnadaEncher($p, (int) $this->business->id, (int) $this->user->id);
    $props = $this->withHeaders(pnadaVisita())->get("/products/{$p->productId}/edit")->assertOk()->json('props');
    expect($props['segundaUnidade'])->toBeTrue()
        ->and($props['product']['alertQuantity'])->toBe(1.1255)
        ->and($props['product']['woocommerceDisableSync'])->toBeTrue()
        ->and($props['product']['preparationTime'])->toBe(45);

    pnadaSalvou($this->withHeaders(pnadaVisita())->putJson("/products/{$p->productId}", [
        'enable_stock' => 0, 'not_for_selling' => 0, 'secondary_unit_id' => '', 'preparation_time_in_minutes' => 30, 'woocommerce_disable_sync' => 0,
        'warranty_id' => '', 'brand_id' => '', 'category_id' => '', 'sub_category_id' => '',
    ] + pnadaEnvio($props)));

    $depois = Product::findOrFail($p->productId);
    expect([(int) $depois->enable_stock, (int) $depois->not_for_selling, $depois->secondary_unit_id, (int) $depois->preparation_time_in_minutes, (int) $depois->woocommerce_disable_sync])
        ->toBe([0, 0, null, 30, 0])
        ->and([$depois->warranty_id, $depois->brand_id, $depois->category_id, $depois->sub_category_id])->toBe([null, null, null, null]);
});

it('UC-PEDIT-41 · trocar só o SKU no simples e no composto troca o SKU que a venda procura', function (string $tipo) {
    $p = pnadaProduto($tipo, (int) $this->business->id);
    $props = $this->withHeaders(pnadaVisita())->get("/products/{$p->productId}/edit")->assertOk()->json('props');
    $antes = Variation::findOrFail($p->variations[0]['variation_id']);

    $sku = 'NM-' . uniqid();
    $envio = ['sku' => $sku] + [
        'name' => $props['product']['name'], 'unit_id' => $props['product']['unitId'], 'brand_id' => '', 'category_id' => '', 'tax' => '',
        'tax_type' => 'exclusive', 'barcode_type' => 'C128', 'alert_quantity' => '', 'weight' => '', 'product_description' => '',
    ];
    pnadaSalvou($this->withHeaders(pnadaVisita())->putJson("/products/{$p->productId}", $envio));

    $depois = Variation::findOrFail($p->variations[0]['variation_id']);
    expect($depois->sub_sku)->toBe($sku)
        ->and($depois->default_sell_price)->toBe($antes->default_sell_price)
        ->and($depois->combo_variations)->toEqual($antes->combo_variations);
})->with(['simples' => 'single', 'composto' => 'combo']);

it('UC-PCAD-42 · a cópia leva o que a do Blade leva: estoque, venda, validade, segunda unidade, preparo, loja e campos próprios', function () {
    $p = pnadaProduto('single', (int) $this->business->id);
    pnadaEncher($p, (int) $this->business->id, (int) $this->user->id);
    DB::table('products')->where('id', $p->productId)->update(['enable_stock' => 0]);
    session(['business.default_unit' => $p->unitId]);

    $props = $this->withHeaders(pnadaVisita())->get('/products/create?d=' . $p->productId)->assertOk()->json('props');
    expect($props['duplicateProduct'])->toMatchArray([
        'enable_stock' => 0, 'not_for_selling' => 1, 'preparation_time_in_minutes' => 45, 'woocommerce_disable_sync' => 1,
        'expiry_period' => 6.5, 'expiry_period_type' => 'months',
        'secondary_unit_id' => DB::table('products')->where('id', $p->productId)->value('secondary_unit_id'),
    ])->and($props['duplicateProduct']['campos_personalizados'][7])->toBe('valor 7')
        ->and($props['unidadePadrao'])->toBe($p->unitId)
        ->and($props['segundaUnidade'])->toBeTrue()
        ->and($props['imagemObrigatoria'])->toBeFalse();
});

it('UC-PEDIT-42 · envio sem os três campos não apaga nenhum; vazio tira, e o histórico guarda o antes e o depois', function () {
    $p = pnadaProduto('single', (int) $this->business->id);
    pnadaEncher($p, (int) $this->business->id, (int) $this->user->id);
    $tres = ['secondary_unit_id', 'woocommerce_disable_sync', 'alert_quantity'];
    $gravado = fn (): array => array_map(fn ($v) => $v === null ? null : (float) $v, (array) DB::table('products')->where('id', $p->productId)->first($tres));
    $antes = $gravado();
    $conta = function (): array {
        Artisan::call('produto:campos-do-editar', ['--business' => [$this->business->id], '--json' => true]);

        return json_decode(Artisan::output(), true)[0] ?? ['segunda_unidade' => 0, 'fora_da_loja' => 0, 'minimo_quebrado' => 0];
    };
    $contaAntes = $conta();

    $props = $this->withHeaders(pnadaVisita())->get("/products/{$p->productId}/edit")->assertOk()->json('props');
    $semOsTres = array_diff_key(pnadaEnvio($props), array_flip($tres));
    pnadaSalvou($this->withHeaders(pnadaVisita())->putJson("/products/{$p->productId}", $semOsTres));
    expect($gravado())->toBe($antes);

    pnadaSalvou($this->withHeaders(pnadaVisita())->putJson("/products/{$p->productId}", ['secondary_unit_id' => '', 'woocommerce_disable_sync' => 0, 'alert_quantity' => ''] + $semOsTres));
    expect($gravado())->toBe(['secondary_unit_id' => null, 'woocommerce_disable_sync' => 0.0, 'alert_quantity' => null]);

    $log = Activity::query()->where('subject_type', Product::class)->where('subject_id', $p->productId)->where('event', 'updated')->latest('id')->firstOrFail();
    expect(array_map('floatval', array_intersect_key($log->properties['old'], array_flip($tres))))->toEqual($antes)
        ->and((float) $log->properties['attributes']['alert_quantity'])->toBe(0.0);
    foreach (['segunda_unidade', 'fora_da_loja', 'minimo_quebrado'] as $campo) {
        expect($contaAntes[$campo] - $conta()[$campo])->toBe(1);
    }
});

it('UC-PEDIT-46 · com a garantia desligada na empresa, a tela antiga não apaga a garantia do produto; vazio tira', function () {
    $p = pnadaProduto('single', (int) $this->business->id);
    pnadaEncher($p, (int) $this->business->id, (int) $this->user->id);
    $garantia = fn () => DB::table('products')->where('id', $p->productId)->value('warranty_id');
    $antes = $garantia();
    expect($antes)->not->toBeNull();

    // A tela antiga só desenha o campo com a garantia ligada (edit.blade.php): o envio vai sem ele.
    $props = $this->withHeaders(pnadaVisita())->get("/products/{$p->productId}/edit")->assertOk()->json('props');
    $semGarantia = array_diff_key(pnadaEnvio($props), ['warranty_id' => 1]);
    pnadaSalvou($this->withHeaders(pnadaVisita())->putJson("/products/{$p->productId}", $semGarantia));
    expect($garantia())->toBe($antes);

    pnadaSalvou($this->withHeaders(pnadaVisita())->putJson("/products/{$p->productId}", ['warranty_id' => ''] + $semGarantia));
    expect($garantia())->toBeNull();
});

it('UC-PEDIT-44 · como o kit sai na nota: grava a escolha, vazio volta a seguir a empresa e valor estranho é recusado', function () {
    $kit = pnadaProduto('combo', (int) $this->business->id);
    pnadaEncher($kit, (int) $this->business->id, (int) $this->user->id);
    $gravado = fn (int $id) => DB::table('products')->where('id', $id)->value('kit_na_nota');
    $props = $this->withHeaders(pnadaVisita())->get("/products/{$kit->productId}/edit")->assertOk()->json('props');
    expect([$props['product']['kitNaNota'], $props['product']['kitNaNotaDaEmpresa']])->toBe(['pecas', 'kit']);

    pnadaSalvou($this->withHeaders(pnadaVisita())->putJson("/products/{$kit->productId}", ['kit_na_nota' => 'kit'] + pnadaEnvio($props)));
    expect($gravado($kit->productId))->toBe('kit');
    pnadaSalvou($this->withHeaders(pnadaVisita())->putJson("/products/{$kit->productId}", ['kit_na_nota' => ''] + pnadaEnvio($props)));
    expect($gravado($kit->productId))->toBeNull();
    $this->withHeaders(pnadaVisita())->putJson("/products/{$kit->productId}", ['kit_na_nota' => 'outro'] + pnadaEnvio($props))->assertJsonValidationErrors('kit_na_nota');
    expect($gravado($kit->productId))->toBeNull();

    // Produto que não é kit ignora o campo.
    $simples = pnadaProduto('single', (int) $this->business->id);
    $props = $this->withHeaders(pnadaVisita())->get("/products/{$simples->productId}/edit")->assertOk()->json('props');
    pnadaSalvou($this->withHeaders(pnadaVisita())->putJson("/products/{$simples->productId}", ['kit_na_nota' => 'pecas'] + pnadaEnvio($props)));
    expect($gravado($simples->productId))->toBeNull()->and($props['product']['kitNaNotaDaEmpresa'])->toBeNull();
});
