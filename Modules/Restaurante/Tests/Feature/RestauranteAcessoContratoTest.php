<?php

declare(strict_types=1);
// @covers-us US-REST-001
// @covers-us US-REST-002

use App\Contracts\Jana\ModuloConectado;
use App\Facades\Menu;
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
 * as 3 rotas de instalação, a conexão com a Jana, as telas atrás do pacote e o menu (US-REST-002).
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

it('US-REST-002 · as telas estão atrás do pacote: sem ele, 403 mesmo com a permissão da tela', function () {
    // Pacote ligado só para a 98; o usuário é da 99.
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm !== RestauranteAcesso::PACOTE || (int) $biz === $this->b98);
    app()->instance(ModuleUtil::class, $fake);

    $u99 = $this->usuarioComPermissoes([RestauranteAcesso::PERMISSAO, 'access_tables', 'access_all_locations'], $this->seededSupportClientTenant());
    $this->actingAs($u99);
    session(['user.business_id' => $this->b99, 'user.id' => $u99->id, 'business.id' => $this->b99]);

    $this->get('/modules/tables')->assertForbidden();
    $this->get('/bookings')->assertForbidden();
});

it('US-REST-002 · o menu mostra só as telas ligadas em Recursos do negócio que o usuário pode abrir', function () {
    $user = $this->usuarioComPermissoes(['sell.view'], $this->seededTenant());
    $this->actingAs($user);

    $telas = (new DataController)->telasVisiveis(['kitchen', 'booking', 'service_staff']);

    // Reservas exige crud_*_bookings; Mesas e Modificadores não estão ligadas.
    expect(array_column($telas, 'href'))->toBe(['/modules/kitchen', '/modules/orders']);
});

it('US-REST-002 · UC-SB-26 · cada tela liberada é um item do grupo RESTAURANTE; sem o pacote, nenhum', function (bool $pacote, array $esperado) {
    $util = Mockery::mock(ModuleUtil::class)->makePartial();
    $util->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $perm) => $pacote && $perm === RestauranteAcesso::PACOTE);
    app()->instance(ModuleUtil::class, $util);

    $this->actingAs($this->usuarioComPermissoes([RestauranteAcesso::PERMISSAO, 'sell.view', 'access_tables'], $this->seededTenant()));
    session(['user.business_id' => $this->b98, 'business.enabled_modules' => ['kitchen', 'service_staff', 'tables', 'booking']]);

    $itens = [];
    $menu = Mockery::mock();
    $menu->shouldReceive('url')->andReturnUsing(function ($url, $titulo, $attrs) use (&$itens) {
        $itens[$titulo] = [parse_url($url, PHP_URL_PATH), $attrs['group'] ?? null];
    });
    Menu::shouldReceive('modify')->andReturnUsing(fn ($nome, $cb) => $cb($menu));

    (new DataController)->modifyAdminMenu();

    // Reservas está ligada, mas o usuário não tem crud_*_bookings.
    expect($itens)->toBe($esperado);
})->with([
    'com o pacote' => [true, ['Cozinha' => ['/modules/kitchen', 'restaurante'], 'Pedidos' => ['/modules/orders', 'restaurante'], 'Mesas' => ['/modules/tables', 'restaurante']]],
    'sem o pacote' => [false, []],
]);
