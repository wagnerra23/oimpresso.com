<?php

declare(strict_types=1);

// Cobre UC-PBULK-07 e UC-PBULK-08 (resources/js/Pages/Produto/BulkEdit.casos.md).
// G-2 rastreabilidade caso↔teste (ADR 0264).

use App\Product;
use App\Variation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * O que `POST /products/bulk-update` recusa: vínculo com cadastro de outra empresa e preço negativo.
 *
 * ÂNCORA (contrato, não implementação): ADR 0093 (isolamento entre empresas, Tier 0) + CU-PROD-10.1 e
 * CU-PROD-06.4 do SDD (o lote confere antes de aplicar) + REGRA MESTRE de valor (proibicoes.md).
 *
 * ⛔ Tenant 98 (ADR 0358) contra o vizinho fictício 99. NUNCA biz=4.
 * ⚠️ SKIP sem schema MySQL: leia assertions, não "0 failed" (LC-13).
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente — roda na lane MySQL / CT 100.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->vizinho = (int) $this->seededSupportClientTenant()->id;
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

/** Um cadastro auxiliar da empresa. A coluna `tax` aponta para `tax_rates` (alíquota de 10%). */
function pbrCadastro(int $biz, string $campo): int
{
    $base = ['business_id' => $biz, 'name' => 'PBR ' . $campo . ' ' . uniqid(), 'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now()];

    return (int) match ($campo) {
        'category_id', 'sub_category_id' => DB::table('categories')->insertGetId($base + ['parent_id' => 0, 'category_type' => 'product']),
        'brand_id' => DB::table('brands')->insertGetId($base),
        'tax' => DB::table('tax_rates')->insertGetId($base + ['amount' => 10]),
    };
}

/** Produto simples com compra 10 e venda 20. @return array{int, int} [produto, variação] */
function pbrProduto(int $biz): array
{
    $f = EstoqueFixture::singleProduct($biz);
    Variation::whereKey($f->variationId(0))->update(['default_purchase_price' => 10, 'dpp_inc_tax' => 10, 'default_sell_price' => 20, 'sell_price_inc_tax' => 20]);

    return [$f->productId, $f->variationId(0)];
}

/** Uma linha do lote com os cinco preços, como o formulário Blade manda. */
function pbrLinha(int $variacao, array $produto = [], array $precos = []): array
{
    return $produto + [
        'category_id' => '', 'sub_category_id' => '', 'brand_id' => '', 'tax' => '', 'product_locations' => [],
        'variations' => [$variacao => $precos + ['default_purchase_price' => '11,00', 'dpp_inc_tax' => '11,00', 'profit_percent' => '100', 'default_sell_price' => '22,00', 'sell_price_inc_tax' => '22,00']],
    ];
}

function pbrVenda(int $variacao): float
{
    return (float) Variation::findOrFail($variacao)->default_sell_price;
}

it('UC-PBULK-07 · o lote recusa vínculo de outra empresa e aceita o da própria [T0]', function (string $campo) {
    [$p, $v] = pbrProduto($this->biz);
    [$outro, $vOutro] = pbrProduto($this->biz);
    $antes = Product::findOrFail($p)->getAttribute($campo);
    $lote = fn (int $id) => $this->post('/products/bulk-update', ['products' => [$outro => pbrLinha($vOutro), $p => pbrLinha($v, [$campo => $id])]]);

    $r = $lote(pbrCadastro($this->vizinho, $campo));
    expect(Product::findOrFail($p)->getAttribute($campo))->toBe($antes);
    // Nada do lote grava, nem o produto que estava certo.
    expect([pbrVenda($v), pbrVenda($vOutro)])->toBe([20.0, 20.0]);
    $r->assertRedirect('products');
    expect(session('status'))->toMatchArray(['success' => 0]);
    expect(session('status')['msg'])->toContain('não é desta empresa')->toContain(Product::findOrFail($p)->name);

    $meu = pbrCadastro($this->biz, $campo);
    $lote($meu);
    expect((int) Product::findOrFail($p)->getAttribute($campo))->toBe($meu);
    expect([pbrVenda($v), pbrVenda($vOutro)])->toBe([22.0, 22.0]);
})->with(['category_id', 'sub_category_id', 'brand_id', 'tax']);

it('UC-PBULK-07 · o lote recusa o local do negócio de outra empresa e aceita o da própria [T0]', function () {
    [$p, $v] = pbrProduto($this->biz);
    $meu = EstoqueFixture::locationId($this->biz);
    $locais = fn () => Product::findOrFail($p)->product_locations()->pluck('business_locations.id')->all();
    $antes = $locais();

    $this->post('/products/bulk-update', ['products' => [$p => pbrLinha($v, ['product_locations' => [$meu, EstoqueFixture::locationId($this->vizinho)]])]]);
    expect($locais())->toBe($antes)->and(pbrVenda($v))->toBe(20.0);

    $this->post('/products/bulk-update', ['products' => [$p => pbrLinha($v, ['product_locations' => [$meu]])]]);
    expect($locais())->toBe([$meu])->and(pbrVenda($v))->toBe(22.0);
});

it('UC-PBULK-07 · marca antiga de outra empresa que não mudou não trava o lote', function () {
    [$p, $v] = pbrProduto($this->biz);
    $antiga = pbrCadastro($this->vizinho, 'brand_id');
    DB::table('products')->where('id', $p)->update(['brand_id' => $antiga]);

    $this->post('/products/bulk-update', ['products' => [$p => pbrLinha($v, ['brand_id' => $antiga])]]);
    expect(pbrVenda($v))->toBe(22.0);
});

it('UC-PBULK-07 · o preço com imposto nunca sai da alíquota de outra empresa [T0] [V0]', function () {
    [$p, $v] = pbrProduto($this->biz);
    // A tela React manda só compra e venda; o servidor calcula o preço com imposto.
    $lote = fn (int $tax) => $this->post('/products/bulk-update', ['products' => [$p => ['variations' => [$v => ['default_purchase_price' => 100, 'default_sell_price' => 200]]] + pbrLinha($v, ['tax' => $tax])]]);
    $comImposto = fn () => [(float) Variation::findOrFail($v)->dpp_inc_tax, (float) Variation::findOrFail($v)->sell_price_inc_tax];

    // Mesmo já gravado no produto: calcular com ele usaria a alíquota da outra empresa, e sem ele o preço cairia.
    $alheio = pbrCadastro($this->vizinho, 'tax');
    DB::table('products')->where('id', $p)->update(['tax' => $alheio]);
    $lote($alheio);
    expect($comImposto())->toBe([10.0, 20.0]);

    $lote(pbrCadastro($this->biz, 'tax'));
    expect($comImposto())->toBe([110.0, 220.0]);
});

it('UC-PBULK-08 · o lote recusa preço negativo e nada grava [V0]', function (string $campo) {
    [$p, $v] = pbrProduto($this->biz);
    [$outro, $vOutro] = pbrProduto($this->biz);

    $this->post('/products/bulk-update', ['products' => [$outro => pbrLinha($vOutro), $p => pbrLinha($v, [], [$campo => '-5,00'])]]);
    expect([pbrVenda($v), pbrVenda($vOutro)])->toBe([20.0, 20.0]);
    expect((float) Variation::findOrFail($v)->getAttribute($campo))->toBeGreaterThanOrEqual(0.0);
    expect(session('status')['msg'])->toContain('negativo');
})->with(['default_purchase_price', 'dpp_inc_tax', 'default_sell_price', 'sell_price_inc_tax']);

it('UC-PBULK-08 · campo a mais no envio não esconde o preço negativo [V0]', function () {
    [$p, $v] = pbrProduto($this->biz);

    $this->post('/products/bulk-update', ['products' => [$p => pbrLinha($v, ['variacoes_editadas' => []], ['default_sell_price' => '-5,00'])]]);
    expect(pbrVenda($v))->toBe(20.0);
});

it('UC-PBULK-08 · preço negativo na tabela de preço é recusado e o positivo grava [V0]', function () {
    [$p, $v] = pbrProduto($this->biz);
    $tabela = (int) DB::table('selling_price_groups')->insertGetId(['name' => 'PBR ' . uniqid(), 'business_id' => $this->biz, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $gravado = fn () => DB::table('variation_group_prices')->where('variation_id', $v)->where('price_group_id', $tabela)->value('price_inc_tax');
    $lote = fn (string $preco) => $this->post('/products/bulk-update', ['products' => [$p => pbrLinha($v, [], ['group_prices' => [$tabela => $preco]])]]);

    $lote('-1,00');
    expect($gravado())->toBeNull()->and(pbrVenda($v))->toBe(20.0);

    $lote('19,90');
    expect((float) $gravado())->toBe(19.9);
});

it('UC-PBULK-08 · preço zero e lucro negativo continuam aceitos [V0]', function () {
    [$p, $v] = pbrProduto($this->biz);
    $precos = ['default_purchase_price' => '10,00', 'dpp_inc_tax' => '10,00', 'profit_percent' => '-100', 'default_sell_price' => '0', 'sell_price_inc_tax' => '0'];

    $this->post('/products/bulk-update', ['products' => [$p => pbrLinha($v, [], $precos)]]);
    $depois = Variation::findOrFail($v);
    expect([(float) $depois->profit_percent, (float) $depois->default_sell_price])->toBe([-100.0, 0.0]);
});
