<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * A tela Plataforma da Jana (`/ia/superadmin/metas`) foi excluída ([W] 2026-12-30). Ela listava as metas de todas as
 * empresas (P0 #6421): o endereço não volta para ninguém, nem para quem tem a permissão de plataforma.
 */
it('US-COPI-148 · [T0] /ia/superadmin/metas não existe mais, nem para quem tem jana.superadmin', function () {
    if (\DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('O schema UltimatePOS pede MySQL.');
    }
    $business = $this->seededTenant();
    $user = User::factory()->create(['business_id' => $business->id, 'user_type' => 'user', 'allow_login' => 1]);
    foreach (['jana.access', 'jana.superadmin'] as $p) {
        $user->givePermissionTo(Permission::findOrCreate($p, 'web'));
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    session(['user.business_id' => $business->id, 'user.id' => $user->id, 'business' => ['id' => $business->id, 'name' => $business->name]]);

    $this->actingAs($user)->get('/ia/superadmin/metas')->assertNotFound();
    expect(Route::has('jana.superadmin.metas'))->toBeFalse();
});

it('US-COPI-148 · nenhum menu da Jana aponta para a tela excluída', function () {
    foreach (['Http/Controllers/DataController.php', 'Resources/menus/topnav.php', 'Http/routes.php'] as $arquivo) {
        expect((string) file_get_contents(base_path('Modules/Jana/'.$arquivo)))->not->toContain('superadmin/metas');
    }
});
