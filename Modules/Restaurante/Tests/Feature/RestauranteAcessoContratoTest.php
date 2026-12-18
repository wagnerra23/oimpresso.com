<?php

declare(strict_types=1);
// @covers-us US-REST-001

use App\Contracts\Jana\ModuloConectado;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Restaurante\Http\Controllers\DataController;
use Modules\Restaurante\Services\RestauranteAcesso;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato do esqueleto do Modules/Restaurante (US-REST-001 · ADR 0503): liberação por empresa pelo
 * pacote `restaurante_module` + permissão `restaurante.access`, entre os tenants 98 e 99 (ADR 0358),
 * as 3 rotas de instalação e a conexão com a Jana. Sem tela ainda.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
});

it('US-REST-001 · sem o pacote da empresa ninguém entra, nem com a permissão', function () {
    // Pacote ligado só para a 98.
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === RestauranteAcesso::PACOTE && (int) $biz === $this->b98);
    app()->instance(ModuleUtil::class, $fake);

    $acesso = app(RestauranteAcesso::class);
    $u98 = $this->usuarioComPermissoes([RestauranteAcesso::PERMISSAO], $this->seededTenant());
    $u99 = $this->usuarioComPermissoes([RestauranteAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $semPermissao = $this->usuarioComPermissoes([], $this->seededTenant());

    expect($acesso->liberado($u98, $this->b98))->toBeTrue()
        ->and($acesso->liberado($u99, $this->b99))->toBeFalse()
        ->and($acesso->liberado($semPermissao, $this->b98))->toBeFalse()
        ->and($acesso->liberado(null, $this->b98))->toBeFalse();
});

it('US-REST-001 · o pacote e a permissão aparecem no superadmin e nos papéis', function () {
    $data = new DataController;

    expect(array_column($data->superadmin_package(), 'name'))->toBe([RestauranteAcesso::PACOTE])
        ->and(array_column($data->user_permissions(), 'value'))->toBe([RestauranteAcesso::PERMISSAO]);
});

it('US-REST-001 · as 3 rotas de instalação existem e o módulo está conectado à Jana', function () {
    $uris = collect(Route::getRoutes()->getRoutes())->map->uri()->all();

    expect($uris)->toContain('restaurante/install', 'restaurante/install/uninstall', 'restaurante/install/update');

    $conectados = collect(app()->tagged(ModuloConectado::TAG))->map->modulo()->all();
    expect($conectados)->toContain('Restaurante');
});
