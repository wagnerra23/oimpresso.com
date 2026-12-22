<?php

declare(strict_types=1);

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Essentials\Http\Controllers\DataController;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Lote 3 da auditoria Essentials (2026-12-22), D14 + D16 — menu × rota.
 *
 *  - D14: os ghosts do item HRM mostravam "Tipos de Folga" e "Configurações" a quem a rota barra.
 *    Cada um agora checa o que a rota checa: `essentials.crud_leave_type` e admin da empresa.
 *    "Folha" segue para todos: o index da folha só pede o pacote.
 *  - D16: `/hrm/dashboard` não checava o pacote `essentials_module` que o charter do Painel exige.
 *
 * Tenant 98 (fictício, ADR 0358). NUNCA biz=4. `DatabaseTransactions`.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL (ADR 0358).');
    }
    if (! Schema::hasTable('essentials_leave_types')) {
        $this->markTestSkipped('Tabelas do Essentials ausentes — rode migrate Modules/Essentials.');
    }

    $this->tenant = $this->seededTenant();
});

/** Ghosts do item HRM como o sidebar recebe, para o usuário logado. */
function hrmGhosts($test, \App\User $user): array
{
    $test->actingAs($user);
    session(['user.business_id' => $test->tenant->id]);

    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    $hrm = collect((new \App\Services\LegacyMenuAdapter())->build())
        ->first(fn ($i) => parse_url($i['href'] ?? '', PHP_URL_PATH) === '/hrm/dashboard');

    expect($hrm)->not->toBeNull('o item HRM deveria estar no menu da empresa com essentials_module');

    return collect($hrm['ghosts'] ?? [])->pluck('href')->all();
}

/** Admin da empresa: o papel `Admin#{biz}` que o is_admin lê. */
function hrmAdmin($test): \App\User
{
    $user = \App\User::factory()->create(['business_id' => $test->tenant->id]);
    $role = Role::firstOrCreate(
        ['name' => 'Admin#'.$test->tenant->id, 'guard_name' => 'web'],
        ['business_id' => $test->tenant->id]
    );
    $user->assignRole($role->name);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return \App\User::findOrFail($user->id);
}

it('D14: sem a permissão e sem ser admin, Tipos de Folga e Configurações somem; Folha fica', function () {
    $ghosts = hrmGhosts($this, $this->usuarioComPermissoes([]));

    expect($ghosts)->not->toContain('/hrm/leave-type')
        ->and($ghosts)->not->toContain('/hrm/settings')
        ->and($ghosts)->toContain('/hrm/payroll');
});

it('D14: com essentials.crud_leave_type aparece Tipos de Folga, e a rota abre', function () {
    $user = $this->usuarioComPermissoes(['essentials.crud_leave_type']);
    $ghosts = hrmGhosts($this, $user);

    expect($ghosts)->toContain('/hrm/leave-type')
        ->and($ghosts)->not->toContain('/hrm/settings');
    $this->get('/hrm/leave-type')->assertStatus(200);
});

it('D14: o admin da empresa vê Configurações, e a rota abre', function () {
    $ghosts = hrmGhosts($this, hrmAdmin($this));

    expect($ghosts)->toContain('/hrm/settings')
        ->and($ghosts)->toContain('/hrm/leave-type');
    $this->get('/hrm/settings')->assertStatus(200);
});

it('D14: quem não vê Configurações no menu também não entra pela rota', function () {
    $this->actingAs($this->usuarioComPermissoes([]));
    session(['user.business_id' => $this->tenant->id]);

    $this->get('/hrm/settings')->assertStatus(403);
    $this->get('/hrm/leave-type')->assertStatus(403);
});

it('UC-PAINEL-04 · D16: /hrm/dashboard devolve 403 para empresa sem o pacote essentials_module', function () {
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(false);
    app()->instance(ModuleUtil::class, $mu);

    $this->actingAs(hrmAdmin($this));
    session(['user.business_id' => $this->tenant->id]);

    $this->get('/hrm/dashboard')->assertStatus(403);
});

it('UC-PAINEL-04 · D16: com o pacote, /hrm/dashboard abre', function () {
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $mu);

    $this->actingAs(hrmAdmin($this));
    session(['user.business_id' => $this->tenant->id]);

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/hrm/dashboard')->assertStatus(200);
});
