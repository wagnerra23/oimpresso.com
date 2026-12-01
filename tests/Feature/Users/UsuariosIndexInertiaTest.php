<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;

/**
 * Thread sistema/playbook/01 → 11 — /users é só React: a chave `mwart.sistema_usuarios_index`
 * e as Blades manage_user/* saíram (F5). Prova o que a tela recebe e o que a lista deferida traz.
 * Headers Inertia como o cliente manda de fato (X-Inertia E X-Requested-With — §5 2026-09-08).
 * Tenant de teste 98 x cliente fictício 99 (ADR 0358). Nunca biz=4.
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->user = $this->usuarioComPermissoes(['user.view', 'user.create', 'user.update', 'user.delete'], $this->business);
    $this->versaoInertia = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    $this->actingAs($this->user);
    session(['user.business_id' => $this->business->id, 'user.id' => $this->user->id, 'business.id' => $this->business->id]);
});

function usuaInertia($teste, array $extra = []): array
{
    return array_merge([
        'X-Inertia' => 'true', 'X-Inertia-Version' => $teste->versaoInertia, 'X-Requested-With' => 'XMLHttpRequest',
    ], $extra);
}

test('UC-USUA-01 GET comum abre a tela React para toda empresa — sem chave e sem Blade (thread 11)', function () {
    // `true`: o componente tem de existir no disco (resources/js/Pages/Usuarios/Index.tsx).
    $this->get('/users')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Usuarios/Index', true)
        ->where('abrir', ['novo' => false, 'editar' => null, 'usuario' => null]));

    expect(config('mwart.sistema_usuarios_index'))->toBeNull();
    expect(view()->exists('manage_user.index'))->toBeFalse();
});

test('UC-USUA-01 as URLs antigas de cadastro, edição e ficha abrem o drawer da tela', function () {
    $meu = \App\User::factory()->create(['business_id' => $this->business->id, 'user_type' => 'user', 'is_cmmsn_agnt' => 0]);

    $this->get('/users/create')->assertRedirect('/users?novo=1');
    $this->get("/users/{$meu->id}/edit")->assertRedirect("/users?editar={$meu->id}");
    $this->get("/users/{$meu->id}")->assertRedirect("/users?usuario={$meu->id}");

    $this->get("/users?editar={$meu->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('abrir.editar', (int) $meu->id));
});

test('UC-USUA-02 Tier 0 — a lista deferida só traz usuários do negócio, sem comissionados, com a função sem o #negócio', function () {
    $outro = $this->seededSupportClientTenant();
    $papel = Role::create(['name' => 'Balcao'.uniqid().'#'.$this->business->id, 'business_id' => $this->business->id, 'guard_name' => 'web']);
    $meu = \App\User::factory()->create(['business_id' => $this->business->id, 'user_type' => 'user', 'is_cmmsn_agnt' => 0, 'status' => 'inactive']);
    $meu->assignRole($papel);
    $agente = \App\User::factory()->create(['business_id' => $this->business->id, 'user_type' => 'user', 'is_cmmsn_agnt' => 1]);
    $alheio = \App\User::factory()->create(['business_id' => $outro->id, 'user_type' => 'user', 'is_cmmsn_agnt' => 0]);

    $r = $this->withHeaders(usuaInertia($this, [
        'X-Inertia-Partial-Component' => 'Usuarios/Index', 'X-Inertia-Partial-Data' => 'usuarios',
    ]))->get('/users');
    $r->assertOk();
    $linhas = collect($r->json('props.usuarios'))->keyBy('id');

    expect($linhas->has($meu->id))->toBeTrue('o usuário do próprio negócio tem de aparecer (anti-vácuo)');
    expect($linhas->has($agente->id))->toBeFalse();
    expect($linhas->has($alheio->id))->toBeFalse();
    expect($linhas[$meu->id]['funcao'])->toBe(explode('#', $papel->name)[0]);
    expect($linhas[$meu->id]['ativo'])->toBeFalse();
    expect($linhas[$this->user->id]['voce'])->toBeTrue();
    expect($linhas[$meu->id]['voce'])->toBeFalse();
});

test('UC-USUA-03 quem só tem user.view abre a tela sem criar, editar nem excluir', function () {
    $leitor = $this->usuarioComPermissoes(['user.view'], $this->business);
    $this->actingAs($leitor);

    $r = $this->withHeaders(usuaInertia($this))->get('/users');

    $r->assertOk();
    expect($r->json('component'))->toBe('Usuarios/Index');
    expect($r->json('props.pode'))->toBe(['criar' => false, 'ver' => true, 'editar' => false, 'excluir' => false]);
});

test('UC-USUA-03 sem user.view nem user.create a tela responde 403', function () {
    $this->actingAs($this->usuarioComPermissoes(['sell.view'], $this->business));

    $this->withHeaders(usuaInertia($this))->get('/users')->assertForbidden();
});
