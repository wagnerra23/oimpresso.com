<?php

declare(strict_types=1);

// Cobre UC-PIDX-57 (resources/js/Pages/Produto/Index.casos.md) — G-2 rastreabilidade caso↔teste.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Códigos anteriores do produto (`product_codigos_anteriores`), gravados pela migração do Delphi.
 *
 * ÂNCORA (contrato): regra 5 de
 * memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md — o cadastro
 * mostra "código anterior" e a data; na busca, o código atual vem primeiro, porque um código antigo pode
 * hoje ser de outro produto. ADR 0093 (Tier 0).
 *
 * ⛔ Tenant de teste = 98 (ADR 0358). NUNCA biz=4.
 */
uses(DatabaseTransactions::class);

function pcaVersao(): string
{
    $manifest = public_path('build-inertia/manifest.json');

    return file_exists($manifest) ? md5_file($manifest) : '1';
}

/** @return array<string, mixed> o paginador `lista` */
function pcaLista(object $test, string $q): array
{
    $r = $test->get('/products?'.http_build_query(['q' => $q]), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => pcaVersao(), 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Produto/Index', 'X-Inertia-Partial-Data' => 'lista',
    ]);
    $r->assertOk();

    return $r->json('props.lista');
}

function pcaCodigo(int $biz, int $produto, string $codigo, ?string $quando = null): void
{
    DB::table('product_codigos_anteriores')->insert([
        'business_id' => $biz, 'product_id' => $produto, 'codigo' => $codigo,
        'trocado_em' => $quando, 'created_at' => now(), 'updated_at' => now(),
    ]);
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
    session(['user.business_id' => $this->business->id, 'user.id' => $this->user->id, 'business.id' => $this->business->id]);

    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    Permission::findOrCreate('product.view', 'web');
    Permission::findOrCreate('access_all_locations', 'web');
    $this->user->givePermissionTo(['product.view', 'access_all_locations']);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
});

it('UC-PIDX-57 · buscar pelo código anterior acha o produto, e a linha diz qual código casou', function () {
    $biz = (int) $this->business->id;
    $p = EstoqueFixture::singleProduct($biz);
    $antigo = 'PCA-'.strtoupper(bin2hex(random_bytes(4)));
    pcaCodigo($biz, $p->productId, $antigo, '2025-03-10 00:00:00');

    $lista = pcaLista($this, $antigo);

    expect(array_map('intval', array_column($lista['data'], 'id')))->toBe([$p->productId]);
    expect($lista['data'][0]['codigo_anterior'])->toBe($antigo);
});

it('UC-PIDX-57 · quem tem hoje o código vem antes de quem só já o teve', function () {
    $biz = (int) $this->business->id;
    $codigo = 'PCA-'.strtoupper(bin2hex(random_bytes(4)));
    // Pelo nome, o produto que JÁ TEVE o código viria primeiro: a ordem prova a regra, não o nome.
    $teve = EstoqueFixture::singleProduct($biz);
    DB::table('products')->where('id', $teve->productId)->update(['name' => 'AAA teve '.$codigo]);
    pcaCodigo($biz, $teve->productId, $codigo);
    $tem = EstoqueFixture::singleProduct($biz);
    DB::table('products')->where('id', $tem->productId)->update(['name' => 'ZZZ tem', 'sku' => $codigo]);

    $lista = pcaLista($this, $codigo);

    expect(array_map('intval', array_column($lista['data'], 'id')))->toBe([$tem->productId, $teve->productId]);
    expect($lista['data'][0])->not->toHaveKey('codigo_anterior');
    expect($lista['data'][1]['codigo_anterior'])->toBe($codigo);
});

it('UC-PIDX-57 · o código anterior de produto de outra empresa não aparece na busca', function () {
    $outro = EstoqueFixture::secondBusinessId();
    if ($outro === null) {
        $this->markTestSkipped('DB só tem 1 business — sem par cross-tenant pra provar isolamento.');
    }
    $alheio = EstoqueFixture::singleProduct($outro);
    $codigo = 'PCA-'.strtoupper(bin2hex(random_bytes(4)));
    pcaCodigo($outro, $alheio->productId, $codigo);
    // Controle positivo: o mesmo código num produto desta empresa é achado.
    $meu = EstoqueFixture::singleProduct((int) $this->business->id);
    pcaCodigo((int) $this->business->id, $meu->productId, $codigo);

    $ids = array_map('intval', array_column(pcaLista($this, $codigo)['data'], 'id'));

    expect($ids)->toBe([$meu->productId]);
});

it('UC-PIDX-57 · o painel lista os códigos anteriores, o mais recente primeiro', function () {
    $biz = (int) $this->business->id;
    $p = EstoqueFixture::singleProduct($biz);
    pcaCodigo($biz, $p->productId, 'PCA-VELHO', '2024-01-05 00:00:00');
    pcaCodigo($biz, $p->productId, 'PCA-NOVO', '2025-03-10 00:00:00');
    pcaCodigo($biz, $p->productId, 'PCA-SEMDATA');

    $r = $this->get('/products?ver='.$p->productId, [
        'X-Inertia' => 'true', 'X-Inertia-Version' => pcaVersao(), 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Produto/Index', 'X-Inertia-Partial-Data' => 'detalhe',
    ]);

    $r->assertOk();
    expect($r->json('props.detalhe.id'))->toBe($p->productId);
    expect($r->json('props.detalhe.dados.codigos_anteriores'))->toBe([
        ['codigo' => 'PCA-NOVO', 'trocado_em' => '2025-03-10'],
        ['codigo' => 'PCA-VELHO', 'trocado_em' => '2024-01-05'],
        ['codigo' => 'PCA-SEMDATA', 'trocado_em' => null],
    ]);
});
