<?php

namespace Modules\Nutricao\Http\Controllers;

use Illuminate\Routing\Controller;
use Menu;
use Modules\Nutricao\Services\NutricaoAcesso;

/**
 * DataController — Modules/Nutricao (ADR 0461 · lote 4).
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca por if de
 * business no código ({@see memory/proibicoes.md}). Pacote desligado por padrão.
 */
class DataController extends Controller
{
    public const PACOTE = NutricaoAcesso::PACOTE;

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo Nutricao (prontuario nutricional da linha de cuidado)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => NutricaoAcesso::PERMISSAO, 'label' => 'Nutricao: acessar o modulo (escrever exige ser nutricionista com CRN na equipe)', 'default' => false],
        ];
    }

    /** Item "Nutrição" no grupo SAÚDE (ADR 0462). A mesma regra do middleware ({@see NutricaoAcesso::liberado}). */
    public function modifyAdminMenu(): void
    {
        if (! app(NutricaoAcesso::class)->liberado(auth()->user(), session()->get('user.business_id'))) {
            return;
        }

        Menu::modify('admin-sidebar-menu', function ($menu) {
            $menu->url(url('/nutricao'), 'Nutrição', [
                'icon' => 'fa fa-apple',
                'active' => request()->segment(1) === 'nutricao',
                'group' => 'saude',
            ]);
        });
    }
}