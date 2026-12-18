<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\Gate;
use Mockery;
use Modules\Restaurante\Services\RestauranteAcesso;

/**
 * Liga o Modules/Restaurante no teste (ADR 0503): o pacote `restaurante_module` responde sim e a
 * permissão `restaurante.access` é concedida. Qualquer outra consulta de pacote ou permissão segue o
 * caminho real, então cada teste continua provando a permissão própria da tela (sell.view,
 * access_tables, crud_*_bookings...). O gate do pacote em si é provado no RestauranteAcessoContratoTest.
 */
final class RestaurantePacote
{
    public static function ligar(): void
    {
        $real = new ModuleUtil;
        $fake = Mockery::mock(ModuleUtil::class)->makePartial();
        $fake->shouldReceive('hasThePermissionInSubscription')
            ->andReturnUsing(fn ($biz, $perm, $callback = null) => $perm === RestauranteAcesso::PACOTE
                ? true
                : $real->hasThePermissionInSubscription($biz, $perm, $callback));
        app()->instance(ModuleUtil::class, $fake);

        Gate::before(fn ($user, string $ability) => $ability === RestauranteAcesso::PERMISSAO ? true : null);
    }
}
