<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Lote 3 da auditoria Essentials (2026-12-22), D15 — as rotas web do módulo não tinham o
 * `CheckUserLogin` da stack canônica. Um usuário desativado (allow_login=0) com a sessão aberta,
 * ou de `user_type` diferente de `user`, seguia abrindo /hrm e /essentials.
 *
 * Par discriminativo: o MESMO pedido, com o MESMO papel, responde 200 na conta de equipe com login,
 * volta para a entrada com allow_login=0 e dá 403 quando a conta não é de equipe.
 *
 * Tenant 98 (fictício, ADR 0358). NUNCA biz=4. `DatabaseTransactions`.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL (ADR 0358).');
    }

    $this->tenant = $this->seededTenant();
    $this->usuario = \App\User::factory()->create(['business_id' => $this->tenant->id]);
    $role = Role::firstOrCreate(
        ['name' => 'Admin#'.$this->tenant->id, 'guard_name' => 'web'],
        ['business_id' => $this->tenant->id]
    );
    $this->usuario->assignRole($role->name);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function cuslHeaders(): array
{
    $manifest = public_path('build-inertia/manifest.json');

    return [
        'X-Requested-With' => 'XMLHttpRequest',
        'Accept' => 'text/html, application/xhtml+xml',
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
    ];
}

it('D15: as rotas do HRM e do Essentials carregam o CheckUserLogin', function () {
    foreach (['hrmDashboard'] as $nome) {
        expect(Route::getRoutes()->getByName($nome)?->gatherMiddleware())->toContain('CheckUserLogin');
    }
    foreach (['hrm/leave', 'essentials/todo'] as $uri) {
        $rota = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === $uri && in_array('GET', $r->methods(), true));
        expect($rota)->not->toBeNull("rota {$uri} deveria existir");
        expect($rota->gatherMiddleware())->toContain('CheckUserLogin');
    }
});

it('D15: com login liberado o painel abre', function () {
    $this->actingAs(\App\User::findOrFail($this->usuario->id));
    session(['user.business_id' => $this->tenant->id]);

    $this->withHeaders(cuslHeaders())->get('/hrm/dashboard')->assertStatus(200);
});

it('D15: usuário com login desligado sai da sessão e volta para a entrada', function (string $url) {
    DB::table('users')->where('id', $this->usuario->id)->update(['allow_login' => 0]);
    $this->actingAs(\App\User::findOrFail($this->usuario->id));
    session(['user.business_id' => $this->tenant->id]);

    // Desde o #13468 quem barra primeiro é o `auth` (`Authenticate`): encerra a sessão e manda entrar de novo.
    $this->withHeaders(cuslHeaders())->get($url)->assertRedirect(route('login'));
    $this->assertGuest();
})->with(['/hrm/dashboard', '/hrm/leave', '/essentials/todo']);

it('D15: conta que não é de equipe recebe 403 no HRM e no Essentials', function (string $url) {
    DB::table('users')->where('id', $this->usuario->id)->update(['user_type' => 'user_customer']);
    $this->actingAs(\App\User::findOrFail($this->usuario->id));
    session(['user.business_id' => $this->tenant->id]);

    $this->withHeaders(cuslHeaders())->get($url)->assertStatus(403);
})->with(['/hrm/dashboard', '/hrm/leave', '/essentials/todo']);
