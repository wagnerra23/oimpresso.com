<?php

/**
 * Contrato do nível Interno em /documentacao (UC-INDEX-04, UC-INDEX-05).
 *
 * A documentação do sistema traz decisões e contratos internos. Até 2026-12-29 qualquer login de
 * qualquer empresa a lia. Agora abre só com `documentacao.interno.ver` ou para quem está em
 * `administrator_usernames`. Par 98×99 (ADR 0358); limpeza em afterEach (a base do CT 100 persiste).
 */

use App\Http\Controllers\CasosPorTelaController;
use App\Http\Controllers\DocumentacaoController;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

const DOCINT_ROTAS = ['/documentacao', '/documentacao/buscar', '/documentacao/programa', '/documentacao/casos-de-uso', '/documentacao/documento-que-nao-existe'];

beforeEach(function () {
    if (! Schema::hasTable('permissions') || ! Schema::hasTable('business')) {
        $this->markTestSkipped('Schema ausente (permissions/business): lane sem MySQL migrado.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    config(['constants.administrator_usernames' => 'ninguem-docint-'.uniqid()]);
    foreach ([DocumentacaoController::PERMISSAO_INTERNO, CasosPorTelaController::PERMISSAO_VER] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

afterEach(function () {
    if (! Schema::hasTable('users')) {
        return;
    }
    foreach (User::withTrashed()->where('username', 'like', 'docint_%')->get() as $u) {
        DB::table('model_has_roles')->where('model_id', $u->id)->delete();
        DB::table('model_has_permissions')->where('model_id', $u->id)->delete();
        $u->forceDelete();
    }
});

function docintUsuario(int $biz, array $permissoes = []): User
{
    $u = User::factory()->create(['business_id' => $biz, 'username' => 'docint_'.uniqid(), 'user_type' => 'user', 'allow_login' => 1]);
    foreach ($permissoes as $p) {
        $u->givePermissionTo($p);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $u->fresh();
}

function docintStatus(User $u, string $rota): int
{
    test()->flushHeaders();

    return test()->actingAs($u)
        ->withSession(['user.business_id' => $u->business_id, 'user' => ['business_id' => $u->business_id, 'id' => $u->id]])
        ->get($rota)->getStatusCode();
}

it('UC-INDEX-04: o dono de empresa cliente (Admin#98) é recusado em todas as rotas', function () {
    $dono = docintUsuario($this->biz);
    $papel = ['name' => 'Admin#'.$this->biz, 'guard_name' => 'web'];
    if (Schema::hasColumn('roles', 'business_id')) {
        $papel['business_id'] = $this->biz;
    }
    $dono->assignRole(Role::firstOrCreate($papel));
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    // Controle: para o Gate este dono pode tudo; se a trava usasse can(), ele entraria.
    expect($dono->fresh()->can(DocumentacaoController::PERMISSAO_INTERNO))->toBeTrue();

    foreach (DOCINT_ROTAS as $rota) {
        expect(docintStatus($dono->fresh(), $rota))->toBe(403, $rota);
    }
});

it('UC-INDEX-04: sem a permissão é recusado, inclusive em documento que não existe', function () {
    $sem = docintUsuario($this->biz);

    foreach (DOCINT_ROTAS as $rota) {
        expect(docintStatus($sem, $rota))->toBe(403, $rota);
    }
});

it('UC-INDEX-04: com a permissão entra, e quem administra a plataforma entra sem ela', function () {
    $com = docintUsuario($this->biz, [DocumentacaoController::PERMISSAO_INTERNO]);
    foreach (['/documentacao', '/documentacao/buscar', '/documentacao/programa', '/documentacao/casos-de-uso'] as $rota) {
        expect(docintStatus($com, $rota))->toBe(200, $rota);
    }
    expect(docintStatus($com, '/documentacao/documento-que-nao-existe'))->toBeIn([404, 503]);

    $dona = docintUsuario($this->biz);
    config(['constants.administrator_usernames' => $dona->username]);
    expect(docintStatus($dona, '/documentacao'))->toBe(200);
});

it('UC-INDEX-05: casos por tela segue com permissão própria e não oferece a documentação fechada', function () {
    $casos = docintUsuario($this->biz, [CasosPorTelaController::PERMISSAO_VER]);
    expect(docintStatus($casos, '/documentacao'))->toBe(403);

    test()->flushHeaders();
    $props = $this->actingAs($casos)
        ->withSession(['user.business_id' => $this->biz, 'user' => ['business_id' => $this->biz, 'id' => $casos->id]])
        ->get('/documentacao/casos-por-tela')->assertOk()->viewData('page')['props'];

    expect($props['podeVerDocumentacao'])->toBeFalse();
    expect($props['shell']['documentacao'])->toBe(['interna' => false, 'casos' => true]);
});

it('o comando simula por padrão, grava com --aplicar, tira, e recusa pessoa de outra empresa', function () {
    config(['constants.operator_business_id' => $this->biz]);
    $daqui = docintUsuario($this->biz);
    $deFora = docintUsuario((int) $this->seededSupportClientTenant()->id);
    $tem = fn (User $u): bool => $u->fresh()->checkPermissionTo(DocumentacaoController::PERMISSAO_INTERNO);

    $this->artisan('documentacao:nivel-interno', ['--usuarios' => (string) $daqui->id])->assertSuccessful();
    expect($tem($daqui))->toBeFalse();

    $this->artisan('documentacao:nivel-interno', ['--usuarios' => $daqui->id.','.$deFora->id, '--aplicar' => true])->assertFailed();
    expect($tem($daqui))->toBeFalse()->and($tem($deFora))->toBeFalse();

    $this->artisan('documentacao:nivel-interno', ['--usuarios' => (string) $daqui->id, '--aplicar' => true])->assertSuccessful();
    expect($tem($daqui))->toBeTrue();

    $this->artisan('documentacao:nivel-interno', ['--usuarios' => (string) $daqui->id, '--retirar' => true, '--aplicar' => true])->assertSuccessful();
    expect($tem($daqui))->toBeFalse();
});

it('a migration dá o nível só às pessoas da lista, e a ninguém se um login não conferir', function () {
    config(['constants.operator_business_id' => $this->biz]);
    [$ana, $beto, $fora] = [docintUsuario($this->biz), docintUsuario($this->biz), docintUsuario($this->biz)];
    $tem = fn (User $u): bool => $u->fresh()->checkPermissionTo(DocumentacaoController::PERMISSAO_INTERNO);
    $rodar = function (array $pessoas): void {
        $migration = require base_path('database/migrations/2026_12_29_180000_add_documentacao_interno_ver_permission.php');
        (new ReflectionProperty($migration, 'pessoas'))->setValue($migration, $pessoas);
        $migration->up();
    };

    $rodar([$ana->id => $ana->username, $beto->id => 'login-trocado']);
    expect($tem($ana))->toBeFalse()->and($tem($beto))->toBeFalse();

    foreach ([1, 2] as $vez) { // rodar de novo não muda nada
        $rodar([$ana->id => $ana->username, $beto->id => $beto->username]);
        expect($tem($ana))->toBeTrue()->and($tem($beto))->toBeTrue()->and($tem($fora))->toBeFalse();
    }
    expect(DB::table('model_has_permissions')->where('model_id', $ana->id)->count())->toBe(1);
});
