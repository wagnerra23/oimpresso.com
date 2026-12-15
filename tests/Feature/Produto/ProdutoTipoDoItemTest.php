<?php

declare(strict_types=1);

// Cobre UC-PEDIT-37 (resources/js/Pages/Produto/Edit.casos.md) e UC-PIDX-56
// (resources/js/Pages/Produto/Index.casos.md) — G-2 rastreabilidade caso↔teste.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * O tipo do item (`products.tipo_item`) no cadastro de produto, e como o tipo veio do Delphi
 * (`tipo_origem_nome`, `tipo_origem_modelo`, só leitura).
 *
 * ÂNCORA (contrato): as regras do tipo em
 * memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md (o tipo sai do
 * modelo do Delphi; nome e modelo originais guardados) + ADR 0093 (Tier 0).
 *
 * O que cada caso trava:
 *   · o Editar recebe o tipo gravado e a origem (null quando o produto não veio do Delphi);
 *   · editar grava um dos 5 tipos, vazio volta a "não informado", fora da lista é recusado sem gravar;
 *   · editar pela tela antiga (sem o campo) não apaga o tipo;
 *   · produto de outra empresa: 404, nada gravado;
 *   · o painel da lista mostra o tipo e a origem.
 *
 * ⛔ Tenant de teste = 98 (ADR 0358). NUNCA biz=4.
 */
uses(DatabaseTransactions::class);

function tipoItemInertia(): array
{
    return [
        'X-Inertia' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
    ];
}

function tipoItemPayload(object $produto, array $override = []): array
{
    return array_merge([
        'name' => $produto->name,
        'sku' => $produto->sku,
        'brand_id' => $produto->brand_id ?? '',
        'unit_id' => $produto->unit_id,
        'category_id' => $produto->category_id ?? '',
        'tax' => $produto->tax ?? '',
        'tax_type' => $produto->tax_type,
        'barcode_type' => $produto->barcode_type,
        'alert_quantity' => $produto->alert_quantity ?? '',
        'weight' => $produto->weight ?? '',
        'product_description' => $produto->product_description ?? '',
        'product_locations' => [],
        'preparation_time_in_minutes' => '',
    ], $override);
}

function tipoItemGravado(int $productId): ?string
{
    return DB::table('products')->where('id', $productId)->value('tipo_item');
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente — roda na lane MySQL.');
    }
    $this->business = $this->seededTenant(); // biz=98 (ADR 0358 — nunca biz=4).
    $this->user = \App\User::where('business_id', $this->business->id)->first();
    if (! $this->user) {
        $this->markTestSkipped('Sem user no business seeded.');
    }
    $this->actingAs($this->user);
    session([
        'user.business_id' => $this->business->id,
        'user.id' => $this->user->id,
        'business.id' => $this->business->id,
    ]);

    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    Permission::findOrCreate('product.view', 'web');
    Permission::findOrCreate('product.update', 'web');
    $this->user->givePermissionTo(['product.view', 'product.update']);
});

// =============================================================================
// UC-PEDIT-37 — o Editar recebe e grava o tipo do item
// =============================================================================

it('UC-PEDIT-37 · o Editar recebe o tipo do item e como o tipo veio do Delphi', function () {
    $p = EstoqueFixture::singleProduct((int) $this->business->id);
    DB::table('products')->where('id', $p->productId)->update([
        'tipo_item' => 'uso_consumo', 'tipo_origem_nome' => 'Manutenção', 'tipo_origem_modelo' => 'BEMDECONSUMO',
    ]);

    $r = $this->get("/products/{$p->productId}/edit", tipoItemInertia());

    $r->assertOk();
    expect($r->json('component'))->toBe('Produto/Edit');
    expect($r->json('props.product.tipoItem'))->toBe('uso_consumo');
    expect($r->json('props.product.tipoOrigem'))->toBe(['nome' => 'Manutenção', 'modelo' => 'BEMDECONSUMO']);
});

it('UC-PEDIT-37 · produto que não veio do Delphi chega sem tipo e sem origem', function () {
    $p = EstoqueFixture::singleProduct((int) $this->business->id);

    $r = $this->get("/products/{$p->productId}/edit", tipoItemInertia());

    $r->assertOk();
    expect($r->json('props.product'))->toHaveKey('tipoItem');
    expect($r->json('props.product.tipoItem'))->toBeNull();
    expect($r->json('props.product.tipoOrigem'))->toBeNull();
});

it('UC-PEDIT-37 · editar grava o tipo escolhido, e vazio volta a não informado', function () {
    $p = EstoqueFixture::singleProduct((int) $this->business->id);
    $produto = DB::table('products')->find($p->productId);
    expect(tipoItemGravado($p->productId))->toBeNull();

    $this->put('/products/'.$p->productId, tipoItemPayload($produto, ['tipo_item' => 'patrimonio']));
    expect(tipoItemGravado($p->productId))->toBe('patrimonio');

    $this->put('/products/'.$p->productId, tipoItemPayload($produto, ['tipo_item' => '']));
    expect(tipoItemGravado($p->productId))->toBeNull();
});

it('UC-PEDIT-37 · tipo fora da lista é recusado e nada é gravado', function () {
    $p = EstoqueFixture::singleProduct((int) $this->business->id);
    $produto = DB::table('products')->find($p->productId);

    $this->put('/products/'.$p->productId, tipoItemPayload($produto, [
        'name' => $produto->name.' (não pode gravar)', 'tipo_item' => 'insumo',
    ]))->assertSessionHasErrors('tipo_item');

    expect(tipoItemGravado($p->productId))->toBeNull();
    expect(DB::table('products')->where('id', $p->productId)->value('name'))->toBe($produto->name);
});

it('UC-PEDIT-37 · editar pela tela antiga (sem o campo) não apaga o tipo', function () {
    $p = EstoqueFixture::singleProduct((int) $this->business->id);
    DB::table('products')->where('id', $p->productId)->update(['tipo_item' => 'materia_prima']);
    $produto = DB::table('products')->find($p->productId);
    $novoNome = $produto->name.' (tela antiga)';

    $this->put('/products/'.$p->productId, tipoItemPayload($produto, ['name' => $novoNome]));

    // Anti-vácuo: o PUT gravou o nome, então "o tipo ficou" prova alguma coisa.
    expect(DB::table('products')->where('id', $p->productId)->value('name'))->toBe($novoNome);
    expect(tipoItemGravado($p->productId))->toBe('materia_prima');
});

it('UC-PEDIT-37 · editar o tipo de produto de outra empresa devolve 404 e não grava', function () {
    $outroBizId = EstoqueFixture::secondBusinessId();
    if ($outroBizId === null) {
        $this->markTestSkipped('DB só tem 1 business — sem par cross-tenant pra provar isolamento.');
    }
    $alheio = EstoqueFixture::singleProduct($outroBizId);
    $produto = DB::table('products')->find($alheio->productId);

    $this->put('/products/'.$alheio->productId, tipoItemPayload($produto, ['tipo_item' => 'servico']))
        ->assertStatus(404);

    expect(tipoItemGravado($alheio->productId))->toBeNull();
});

// =============================================================================
// UC-PIDX-56 — o painel da lista mostra o tipo e a origem
// =============================================================================

it('UC-PIDX-56 · o painel do produto traz o tipo do item e como o tipo veio do Delphi', function () {
    $p = EstoqueFixture::singleProduct((int) $this->business->id);
    DB::table('products')->where('id', $p->productId)->update([
        'tipo_item' => 'produto', 'tipo_origem_nome' => 'Serviço', 'tipo_origem_modelo' => 'PRODUTO',
    ]);

    $r = $this->withHeaders(tipoItemInertia() + [
        'X-Inertia-Partial-Component' => 'Produto/Index', 'X-Inertia-Partial-Data' => 'detalhe',
    ])->get('/products?ver='.$p->productId);

    $r->assertOk();
    expect($r->json('props.detalhe.id'))->toBe($p->productId);
    expect($r->json('props.detalhe.dados.tipo_item'))->toBe('produto');
    expect($r->json('props.detalhe.dados.tipo_origem'))->toBe(['nome' => 'Serviço', 'modelo' => 'PRODUTO']);
});
