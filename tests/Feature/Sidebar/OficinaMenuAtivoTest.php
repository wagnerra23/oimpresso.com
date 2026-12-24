<?php

declare(strict_types=1);

use App\Services\LegacyMenuAdapter;
use App\User;
use App\Utils\ModuleUtil;
use Modules\OficinaAuto\Http\Controllers\DataController;

/**
 * UC-SB-27 · o item "Oficina Auto" vale para todas as telas do módulo. Roda o modifyAdminMenu e o
 * LegacyMenuAdapter reais; só o pacote e o usuário são trocados. Sem banco: lane sqlite
 * (o usuário não tem a permissão da aba Gestão, a única parte do menu que consulta a empresa).
 */
it('UC-SB-27 · o menu da oficina chega à tela com os endereços do módulo inteiro', function () {
    session()->put('user.business_id', 98);
    $util = Mockery::mock(ModuleUtil::class);
    $util->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $pacote) => (int) $biz === 98 && $pacote === 'oficina_auto_module');
    app()->instance(ModuleUtil::class, $util);
    $user = Mockery::mock(User::class)->makePartial();
    $user->shouldReceive('can')->andReturnUsing(fn ($permissao) => $permissao === 'oficinaauto.access');
    auth()->setUser($user);

    \Menu::create('admin-sidebar-menu', fn ($menu) => null);
    (new DataController())->modifyAdminMenu();

    $item = collect((new LegacyMenuAdapter())->build())->firstWhere('label', 'Oficina Auto');
    expect($item['href'] ?? null)->toBe('/oficina-auto/ordens-servico/board');
    expect($item['rotas'] ?? null)->toBe(['/oficina-auto']);
});
