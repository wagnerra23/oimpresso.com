<?php

declare(strict_types=1);

// Cobre UC-PIDX-58 (resources/js/Pages/Produto/Index.casos.md) — G-2 rastreabilidade caso↔teste.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Avisos "a conferir" do produto (`product_conferencias`), gravados pela migração do Delphi, um por motivo.
 *
 * ÂNCORA (contrato): memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md —
 * o que a carga não decide vira aviso; a pessoa confere e marca, ninguém corrige sozinho; o conferido fica
 * como histórico (quem e quando). ADR 0093 (Tier 0): o aviso de outra empresa não aparece nem é marcado.
 *
 * ⛔ Tenant de teste = 98 (ADR 0358). NUNCA biz=4.
 */
uses(DatabaseTransactions::class);

function pacVersao(): string
{
    $manifest = public_path('build-inertia/manifest.json');

    return file_exists($manifest) ? md5_file($manifest) : '1';
}

/** @return \Illuminate\Testing\TestResponse */
function pacParcial(object $test, string $query, string $prop)
{
    return $test->get('/products?'.$query, [
        'X-Inertia' => 'true', 'X-Inertia-Version' => pacVersao(), 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Produto/Index', 'X-Inertia-Partial-Data' => $prop,
    ]);
}

function pacAviso(int $biz, int $produto, string $motivo, ?string $detalhe = null): int
{
    return (int) DB::table('product_conferencias')->insertGetId([
        'business_id' => $biz, 'product_id' => $produto, 'motivo' => $motivo, 'detalhe' => $detalhe,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Produto desta empresa com nome único, para a busca isolar o caso do resto do tenant. */
function pacProduto(int $biz, string $nome): int
{
    $p = EstoqueFixture::singleProduct($biz);
    DB::table('products')->where('id', $p->productId)->update(['name' => $nome]);

    return (int) $p->productId;
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! \Illuminate\Support\Facades\Schema::hasTable('product_conferencias')) {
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
    foreach (['product.view', 'product.update', 'access_all_locations'] as $perm) {
        Permission::findOrCreate($perm, 'web');
    }
    $this->user->givePermissionTo(['product.view', 'product.update', 'access_all_locations']);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $this->marca = 'PAC-'.strtoupper(bin2hex(random_bytes(4)));
});

it('UC-PIDX-58 · o filtro "A conferir" traz só quem tem aviso em aberto, com a contagem na linha', function () {
    $biz = (int) $this->business->id;
    $comAviso = pacProduto($biz, $this->marca.' com aviso');
    pacAviso($biz, $comAviso, 'sem_ncm');
    pacAviso($biz, $comAviso, 'variacao');
    $semAviso = pacProduto($biz, $this->marca.' sem aviso');
    $jaConferido = pacProduto($biz, $this->marca.' conferido');
    $id = pacAviso($biz, $jaConferido, 'sem_ncm');
    DB::table('product_conferencias')->where('id', $id)->update(['conferido_em' => now(), 'conferido_por' => $this->user->id]);

    // Controle: sem o filtro, os três aparecem; só o com aviso aberto traz a contagem.
    $todos = pacParcial($this, http_build_query(['q' => $this->marca]), 'lista')->assertOk()->json('props.lista.data');
    $porId = array_column($todos, null, 'id');
    expect(array_map('intval', array_keys($porId)))->toEqualCanonicalizing([$comAviso, $semAviso, $jaConferido]);
    expect($porId[$comAviso]['a_conferir'])->toBe(2);
    expect($porId[$semAviso])->not->toHaveKey('a_conferir');
    expect($porId[$jaConferido])->not->toHaveKey('a_conferir');

    $filtrada = pacParcial($this, http_build_query(['q' => $this->marca, 'a_conferir' => 1]), 'lista')->assertOk()->json('props.lista.data');
    expect(array_map('intval', array_column($filtrada, 'id')))->toBe([$comAviso]);
});

it('UC-PIDX-58 · a tela sabe que a empresa tem aviso em aberto (mostra o filtro)', function () {
    $biz = (int) $this->business->id;
    pacAviso($biz, pacProduto($biz, $this->marca), 'sem_nome');

    $r = $this->get('/products', ['X-Inertia' => 'true', 'X-Inertia-Version' => pacVersao(), 'X-Requested-With' => 'XMLHttpRequest']);

    $r->assertOk();
    expect($r->json('props.contexto.a_conferir'))->toBeTrue();
});

it('UC-PIDX-58 · o painel lista os avisos: em aberto primeiro, o conferido com quem e quando', function () {
    $biz = (int) $this->business->id;
    $p = pacProduto($biz, $this->marca);
    $conferido = pacAviso($biz, $p, 'sem_ncm');
    DB::table('product_conferencias')->where('id', $conferido)->update(['conferido_em' => '2026-12-10 09:00:00', 'conferido_por' => $this->user->id]);
    $aberto = pacAviso($biz, $p, 'formula_sem_composicao', 'Fórmula sem lista no Delphi');

    $r = pacParcial($this, 'ver='.$p, 'detalhe')->assertOk();

    $nome = trim(($this->user->first_name ?? '').' '.($this->user->last_name ?? '')) ?: null;
    expect($r->json('props.detalhe.dados.conferencias'))->toBe([
        ['id' => $aberto, 'motivo' => 'formula_sem_composicao', 'rotulo' => 'Fórmula sem lista de materiais', 'detalhe' => 'Fórmula sem lista no Delphi', 'conferido_em' => null, 'conferido_por' => null],
        ['id' => $conferido, 'motivo' => 'sem_ncm', 'rotulo' => 'Sem NCM válido', 'detalhe' => null, 'conferido_em' => '2026-12-10', 'conferido_por' => $nome],
    ]);
});

it('UC-PIDX-58 · marcar como conferido grava quem e quando; marcar de novo não muda', function () {
    $biz = (int) $this->business->id;
    $p = pacProduto($biz, $this->marca);
    $id = pacAviso($biz, $p, 'sem_ncm');

    $this->post("/products/{$p}/conferencias/{$id}/conferir")->assertRedirect();

    $linha = DB::table('product_conferencias')->where('id', $id)->first();
    expect($linha->conferido_em)->not->toBeNull();
    expect((int) $linha->conferido_por)->toBe((int) $this->user->id);

    DB::table('product_conferencias')->where('id', $id)->update(['conferido_em' => '2026-01-02 03:04:05']);
    $this->post("/products/{$p}/conferencias/{$id}/conferir")->assertRedirect();
    expect((string) DB::table('product_conferencias')->where('id', $id)->value('conferido_em'))->toBe('2026-01-02 03:04:05');
});

it('UC-PIDX-58 · sem permissão de editar produto não marca', function () {
    $biz = (int) $this->business->id;
    $p = pacProduto($biz, $this->marca);
    $id = pacAviso($biz, $p, 'sem_ncm');
    $this->user->revokePermissionTo('product.update');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    if ($this->user->fresh()->can('product.update')) {
        $this->markTestSkipped('O usuário do seed tem product.update por papel; sem como provar a negação aqui.');
    }

    $this->post("/products/{$p}/conferencias/{$id}/conferir")->assertForbidden();
    expect(DB::table('product_conferencias')->where('id', $id)->value('conferido_em'))->toBeNull();
});

it('UC-PIDX-58 · aviso de outro produto ou de outra empresa não é marcado', function () {
    $biz = (int) $this->business->id;
    $p = pacProduto($biz, $this->marca.' A');
    $outroProduto = pacProduto($biz, $this->marca.' B');
    $doOutro = pacAviso($biz, $outroProduto, 'sem_ncm');

    $this->post("/products/{$p}/conferencias/{$doOutro}/conferir")->assertNotFound();
    expect(DB::table('product_conferencias')->where('id', $doOutro)->value('conferido_em'))->toBeNull();

    $outraEmpresa = EstoqueFixture::secondBusinessId();
    if ($outraEmpresa === null) {
        $this->markTestSkipped('DB só tem 1 business — sem par cross-tenant pra provar isolamento.');
    }
    $alheio = EstoqueFixture::singleProduct($outraEmpresa);
    $avisoAlheio = pacAviso($outraEmpresa, (int) $alheio->productId, 'sem_ncm');

    $this->post("/products/{$alheio->productId}/conferencias/{$avisoAlheio}/conferir")->assertNotFound();
    expect(DB::table('product_conferencias')->where('id', $avisoAlheio)->value('conferido_em'))->toBeNull();
    // Controle positivo: o aviso do próprio produto desta empresa é marcado pela mesma rota.
    $meu = pacAviso($biz, $p, 'sem_ncm');
    $this->post("/products/{$p}/conferencias/{$meu}/conferir")->assertRedirect();
    expect(DB::table('product_conferencias')->where('id', $meu)->value('conferido_em'))->not->toBeNull();
});
