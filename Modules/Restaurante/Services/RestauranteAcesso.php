<?php

namespace Modules\Restaurante\Services;

use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Regra única de acesso do módulo (ADR 0503), usada pelo middleware das rotas e pelo menu,
 * para que os dois nunca discordem:
 *
 *  1. pacote `restaurante_module` da empresa (superadmin dispensa só a permissão, nunca o pacote);
 *  2. permissão `restaurante.access`.
 *
 * As chaves de "Recursos do negócio" (kitchen, tables, modifiers, booking, service_staff) seguem
 * valendo por cima disto, tela a tela, como no núcleo. O ModuleUtil vem do container (app()).
 */
class RestauranteAcesso
{
    public const PACOTE = 'restaurante_module';

    public const PERMISSAO = 'restaurante.access';

    public function liberado(?Authenticatable $user, $businessId): bool
    {
        if ($user === null || empty($businessId)) {
            return false;
        }
        if (! $this->pacoteAtivo((int) $businessId)) {
            return false;
        }

        return $user->can(self::PERMISSAO) || $user->can('superadmin');
    }

    public function pacoteAtivo(int $businessId): bool
    {
        return (bool) app(ModuleUtil::class)
            ->hasThePermissionInSubscription($businessId, self::PACOTE, 'superadmin_package');
    }
}
