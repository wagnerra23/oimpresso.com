<?php

declare(strict_types=1);
// Cobre UC-V426, UC-V454 e UC-V455 (resources/js/Pages/Sells/CreateV3.casos.md).

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Venda V3 · "Consultar produto… F3": a categoria dos produtos achados vem de uma rota só de
 * leitura da V3 (UC-V426), que também traz o código de fábrica por variação (UC-V454). O filtro
 * por categoria e a busca pelo código são parâmetros opcionais do `/products/list` (UC-V455): quem
 * não os manda recebe a busca de sempre.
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

// ── Código de fábrica (UC-V454) e filtro por categoria (UC-V455) ─────────────

/** O vínculo que a entrada por XML grava: o código do item no fornecedor aponta a variação. */
function v3catCodigo(int $businessId, int $variacaoId, string $codigo, array $extra = []): void
{
    DB::table('compras_produto_fornecedor')->insert($extra + [
        'business_id' => $businessId, 'cnpj_fornecedor' => '11222333000181', 'codigo_fornecedor' => $codigo,
        'variation_id' => $variacaoId, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Os ids de variação que a busca da venda devolve, na chamada que a tela faz. */
function v3catBuscar(object $test, array $parametros): \Illuminate\Support\Collection
{
    $r = $test->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/products/list?' . http_build_query($parametros))->assertOk();

    return collect(json_decode($r->getContent(), true));
}

it('UC-V454 · a busca acha pelo código de fábrica, só na própria empresa e só para quem pede [T0]', function () {
    $codigo = 'FAB' . strtoupper(bin2hex(random_bytes(4)));
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $meu = EstoqueFixture::singleProduct($this->bizId)->variationId();
    $alheio = EstoqueFixture::singleProduct($vizinha)->variationId();
    v3catCodigo($this->bizId, $meu, $codigo);
    v3catCodigo($vizinha, $alheio, $codigo);

    $daTela = ['term' => substr($codigo, 0, 8), 'search_fields' => ['name', 'sku', 'codigo_fabrica']];
    expect(v3catBuscar($this, $daTela)->pluck('variation_id')->all())->toBe([$meu]);
    // As outras telas não pedem o campo: a busca delas segue sem achar pelo código.
    expect(v3catBuscar($this, ['term' => $codigo])->all())->toBe([]);
});

it('UC-V454 · os códigos vêm do mais recente ao mais antigo, sem repetir e sem os de outra empresa [T0]', function () {
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $meu = EstoqueFixture::singleProduct($this->bizId)->variationId();
    $semCodigo = EstoqueFixture::singleProduct($this->bizId)->variationId();
    $alheio = EstoqueFixture::singleProduct($vizinha)->variationId();
    v3catCodigo($this->bizId, $meu, 'ANTIGO', ['updated_at' => now()->subYear()]);
    v3catCodigo($this->bizId, $meu, 'NOVO');
    v3catCodigo($this->bizId, $meu, 'ANTIGO', ['cnpj_fornecedor' => '44555666000172', 'updated_at' => now()->subYears(2)]);
    v3catCodigo($vizinha, $alheio, 'ALHEIO');

    $r = $this->getJson('/sells/create-v3/categorias-de-produtos?' . http_build_query(['variacoes' => [$meu, $semCodigo, $alheio]]))->assertOk();
    expect($r->json('fabricas'))->toBe([$meu => ['NOVO', 'ANTIGO']]);
});

it('UC-V454 · o código da peça inteira vale para todos os tamanhos; o de um tamanho, só para ele', function () {
    $p = EstoqueFixture::variableProduct($this->bizId, 2);
    [$a, $b] = array_column($p->variations, 'variation_id');
    v3catCodigo($this->bizId, $a, 'PECA-INTEIRA', ['abre_grade' => true, 'updated_at' => now()->subDay()]);
    v3catCodigo($this->bizId, $b, 'SO-O-B');

    $r = $this->getJson('/sells/create-v3/categorias-de-produtos?' . http_build_query(['variacoes' => [$a, $b]]))->assertOk();
    expect($r->json('fabricas'))->toEqual([$a => ['PECA-INTEIRA'], $b => ['SO-O-B', 'PECA-INTEIRA']]);
});

it('UC-V455 · o filtro traz só a categoria pedida, sem nada digitado, com o mesmo preço da busca de sempre [T0]', function () {
    $lonas = v3catCategoria($this->bizId, 'Lonas Fixture');
    $outra = v3catCategoria($this->bizId, 'Adesivos Fixture');
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $alheia = v3catCategoria($vizinha, 'Categoria da vizinha Fixture');
    $lona = v3catProduto($this->bizId, $lonas);
    $segundaLona = v3catProduto($this->bizId, $lonas);
    v3catProduto($this->bizId, $outra);
    v3catProduto($vizinha, $alheia);

    $naCategoria = v3catBuscar($this, ['term' => '', 'categoria_id' => $lonas]);
    expect($naCategoria->pluck('product_id')->sort()->values()->all())->toBe([$lona, $segundaLona]);

    // Caminho 2: a mesma linha pela busca por nome, sem os parâmetros novos. Preço e estoque iguais.
    $nome = DB::table('products')->where('id', $lona)->value('name');
    $deSempre = v3catBuscar($this, ['term' => $nome])->firstWhere('product_id', $lona);
    expect($naCategoria->firstWhere('product_id', $lona))->toBe($deSempre)
        ->and((float) $deSempre['selling_price'])->toBe(20.0);

    expect(v3catBuscar($this, ['categoria_id' => $lonas, 'limite' => 1]))->toHaveCount(1);
    expect(v3catBuscar($this, ['categoria_id' => $alheia])->all())->toBe([]);
});
