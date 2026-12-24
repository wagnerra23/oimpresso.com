<?php

declare(strict_types=1);

use App\Services\LegacyMenuAdapter;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\OficinaAuto\Http\Controllers\DataController;

/**
 * UC-SB-27 · o item "Oficina Auto" vale para todas as telas do módulo. Roda o modifyAdminMenu e o
 * LegacyMenuAdapter reais; só o pacote e o usuário são trocados. Na lane sqlite
 * a tabela `business` não existe, e o menu lê nela as funções ligadas da oficina: nasce vazia (tudo desligado)
 * e sai no fim, porque outros testes da lane se pulam quando ela falta.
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

    $criou = ! Schema::hasTable('business');
    if ($criou) {
        Schema::create('business', function (Blueprint $t) {
            $t->increments('id');
            $t->text('common_settings')->nullable();
        });
    }
    try {
        \Menu::create('admin-sidebar-menu', fn ($menu) => null);
        (new DataController())->modifyAdminMenu();
        $item = collect((new LegacyMenuAdapter())->build())->firstWhere('label', 'Oficina Auto');
    } finally {
        if ($criou) {
            Schema::drop('business');
        }
    }

    expect($item['href'] ?? null)->toBe('/oficina-auto/ordens-servico/board');
    expect($item['rotas'] ?? null)->toBe(['/oficina-auto']);
});
