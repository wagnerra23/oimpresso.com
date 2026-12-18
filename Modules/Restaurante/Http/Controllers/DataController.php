<?php

namespace Modules\Restaurante\Http\Controllers;

use Illuminate\Routing\Controller;
use Modules\Restaurante\Services\RestauranteAcesso;

/**
 * DataController — Modules/Restaurante (ADR 0503).
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca por if de
 * business no código ({@see memory/proibicoes.md}). Os itens de menu das telas ainda moram em
 * AdminSidebarMenu do núcleo e mudam para cá quando as telas entrarem no módulo.
 */
class DataController extends Controller
{
    public const PACOTE = RestauranteAcesso::PACOTE;

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo Restaurante (cozinha, pedidos, mesas, modificadores e reservas)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => RestauranteAcesso::PERMISSAO, 'label' => 'Restaurante: acessar o modulo', 'default' => false],
        ];
    }

    public function modifyAdminMenu(): void
    {
        // As telas entram no módulo no PR seguinte, com o menu.
    }
}
