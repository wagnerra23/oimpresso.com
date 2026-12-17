<?php

declare(strict_types=1);
// Cobre UC-V426 (resources/js/Pages/Sells/CreateV3.casos.md).

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Venda V3 · "Consultar produto… F3": a categoria dos produtos achados vem de uma rota só de
 * leitura da V3 (UC-V426), sem mexer no `/products/list` que a tela viva também usa.
 *
 * O que se prova: a rota devolve o nome da categoria por id de produto SÓ do business da sessão
 * (Tier 0, ADR 0093). Produto de outra empresa, mesmo com o id pedido, não aparece; produto sem
 * categoria não aparece; entrada vazia ou inválida devolve vazio.
 *
 * ⛔ Tenant fictício 98 (ADR 0358) contra o 2º business semeado. Nunca biz=4.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente (sqlite :memory: ou DB vazio) — roda na lane MySQL.');
    }

    $this->bizId = EstoqueFixture::businessId(); // 98
    $this->outroBizId = EstoqueFixture::secondBusinessId();
    $this->user = User::where('business_id', $this->bizId)->orderBy('id')->first();
    if (! $this->user || ! $this->outroBizId) {
        $this->markTestSkipped('Sem user no business 98 ou sem segundo business semeado.');
    }
    $this->actingAs($this->user);
    session(['user.business_id' => $this->bizId, 'user.id' => $this->user->id]);

    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    Permission::findOrCreate('sell.create', 'web');
    $this->user->givePermissionTo('sell.create');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
});

/** Categoria de produto no business, com o mínimo que a tabela exige. */
function v3catCategoria(int $businessId, string $nome): int
{
    $linha = [
        'name' => $nome,
        'business_id' => $businessId,
        'parent_id' => 0,
        'created_by' => EstoqueFixture::userId($businessId),
        'created_at' => now(),
        'updated_at' => now(),
    ];
    if (Schema::hasColumn('categories', 'category_type')) {
        $linha['category_type'] = 'product';
    }

    return (int) DB::table('categories')->insertGetId($linha);
}

/** Produto do business ligado à categoria (ou sem categoria, com `null`). */
function v3catProduto(int $businessId, ?int $categoriaId): int
{
    $produto = EstoqueFixture::singleProduct($businessId);
    DB::table('products')->where('id', $produto->productId)->update(['category_id' => $categoriaId]);

    return $produto->productId;
}

function v3catConsultar(object $test, array $ids): array
{
    $qs = http_build_query(['ids' => $ids]);

    return $test->getJson('/sells/create-v3/categorias-de-produtos?' . $qs)->assertOk()->json('categorias') ?? [];
}

it('UC-V426 — devolve a categoria dos produtos do business da sessão', function () {
    $lonas = v3catCategoria($this->bizId, 'Lonas e banners Fixture');
    $produto = v3catProduto($this->bizId, $lonas);

    $categorias = v3catConsultar($this, [$produto]);

    expect($categorias)->toBe([(string) $produto => 'Lonas e banners Fixture']);
});

it('UC-V426 — Tier 0: produto de outra empresa não aparece, mesmo com o id pedido', function () {
    $nossa = v3catCategoria($this->bizId, 'Nossa categoria Fixture');
    $nosso = v3catProduto($this->bizId, $nossa);
    $alheia = v3catCategoria($this->outroBizId, 'Categoria de outra empresa Fixture');
    $alheio = v3catProduto($this->outroBizId, $alheia);

    $categorias = v3catConsultar($this, [$nosso, $alheio]);

    expect($categorias)->toHaveKey((string) $nosso)
        ->and($categorias)->not->toHaveKey((string) $alheio)
        ->and(array_values($categorias))->not->toContain('Categoria de outra empresa Fixture');
});

it('UC-V426 — produto sem categoria e entrada vazia ou inválida não trazem nada', function () {
    $semCategoria = v3catProduto($this->bizId, null);

    expect(v3catConsultar($this, [$semCategoria]))->toBe([])
        ->and(v3catConsultar($this, []))->toBe([])
        ->and(v3catConsultar($this, ['abc', -3, 0]))->toBe([]);
});

it('UC-V426 — a rota só lê: é GET e aponta para SellsV3Controller@categoriasDosProdutos', function () {
    $rota = app('router')->getRoutes()->getByName('sells.create-v3.categorias');

    expect($rota)->not->toBeNull()
        ->and($rota->methods())->toContain('GET')
        ->and($rota->methods())->not->toContain('POST')
        ->and($rota->getActionName())->toContain('SellsV3Controller@categoriasDosProdutos');
});
