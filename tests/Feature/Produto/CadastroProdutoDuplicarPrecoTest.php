<?php

declare(strict_types=1);

// Cobre UC-PCAD-41 (resources/js/Pages/Produto/Create.casos.md) — G-2 rastreabilidade caso↔teste.

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Duplicar produto simples no Novo produto: o servidor manda os preços do original (UC-PCAD-41).
 *
 * ÂNCORA (contrato, não implementação): paridade com o Blade ao duplicar
 * (`getProductVariationFormPart` com `action=duplicate` → `edit_single_product_form_part.blade.php`):
 * a compra, a % de lucro e a venda gravadas na variação única.
 *
 * ⛔ Tenant canônico de teste = 98 (ADR 0358). NUNCA biz=4.
 */
uses(DatabaseTransactions::class);

function pcdupPrecoVisitaInertia(): array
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
    $this->actingAs($this->user);
    session([
        'user.business_id' => $biz, 'user.id' => (int) $this->user->id, 'business.id' => $biz,
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    Permission::findOrCreate('product.create', 'web');
    $this->user->givePermissionTo(['product.create']);
});

it('UC-PCAD-41 · duplicar o simples manda a compra, o lucro e a venda gravados no original', function () {
    $p = EstoqueFixture::singleProduct((int) $this->business->id, false);
    // 37,40 não é 20 + 87,3% (37,46): o servidor manda o gravado, sem refazer a conta.
    DB::table('variations')->where('product_id', $p->productId)->update([
        'default_purchase_price' => 20, 'dpp_inc_tax' => 20, 'profit_percent' => 87.3,
        'default_sell_price' => 37.4, 'sell_price_inc_tax' => 37.4,
    ]);

    $r = $this->withHeaders(pcdupPrecoVisitaInertia())->get('/products/create?d=' . $p->productId)
        ->assertOk()->assertJsonPath('component', 'Produto/Create');

    // `toEqual`, e não `toBe`: no JSON o 20.0 chega como inteiro 20.
    expect(collect((array) $r->json('props.duplicateProduct.preco'))->only(['compra', 'margem', 'venda'])->all())
        ->toEqual(['compra' => 20, 'margem' => 87.3, 'venda' => 37.4]);
});

it('UC-PCAD-41 · controle: duplicar o variável não manda preço de simples', function () {
    $p = EstoqueFixture::variableProduct((int) $this->business->id);

    $r = $this->withHeaders(pcdupPrecoVisitaInertia())->get('/products/create?d=' . $p->productId)->assertOk();

    expect($r->json('props.duplicateProduct.id'))->toBe($p->productId);
    expect($r->json('props.duplicateProduct.preco'))->toBeNull();
});

it('UC-PCAD-41 · produto de outra empresa não abre a cópia nem mostra o preço [T0]', function () {
    $outra = EstoqueFixture::secondBusinessId();
    if ($outra === null || $outra === (int) $this->business->id) {
        $this->markTestSkipped('Segundo tenant não semeado.');
    }
    $alheio = EstoqueFixture::singleProduct($outra, false);

    $this->withHeaders(pcdupPrecoVisitaInertia())->get('/products/create?d=' . $alheio->productId)->assertNotFound();
});
