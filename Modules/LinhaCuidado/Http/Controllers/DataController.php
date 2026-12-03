<?php

namespace Modules\LinhaCuidado\Http\Controllers;

use Illuminate\Routing\Controller;
use Menu;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;

/**
 * DataController — Modules/LinhaCuidado (ADR 0461).
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca por if de
 * business no código ({@see memory/proibicoes.md}). Pacote desligado por padrão.
 */
class DataController extends Controller
{
    public const PACOTE = LinhaCuidadoAcesso::PACOTE;

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo Linha de cuidado (plano multiprofissional da fibromialgia)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => LinhaCuidadoAcesso::PERMISSAO, 'label' => 'Linha de cuidado: acessar o modulo', 'default' => false],
            ['value' => LinhaCuidadoAcesso::PERMISSAO_EDITAR, 'label' => 'Linha de cuidado: criar planos e montar equipes', 'default' => false],
            ['value' => LinhaCuidadoAcesso::PERMISSAO_CARTEIRA, 'label' => 'Linha de cuidado: ver todos os planos da empresa', 'default' => false],
            ['value' => LinhaCuidadoAcesso::PERMISSAO_PROFISSIONAIS, 'label' => 'Linha de cuidado: convidar profissionais e conferir registro de conselho', 'default' => false],
        ];
    }

    /** Item "Linha de cuidado". A mesma regra do middleware ({@see LinhaCuidadoAcesso::liberado}). */
    public function modifyAdminMenu(): void
    {
        if (! app(LinhaCuidadoAcesso::class)->liberado(auth()->user(), session()->get('user.business_id'))) {
            return;
        }

        Menu::modify('admin-sidebar-menu', function ($menu) {
            $menu->url(url('/linha-cuidado'), 'Linha de cuidado', [
                'icon' => 'fa fa-heartbeat',
                'active' => request()->segment(1) === 'linha-cuidado',
                // Grupo SAÚDE (ADR 0462), primeiro item do grupo.
                'group' => 'saude',
            ]);
        });

        // Profissionais da associação (ADR 0472 · US-LC-016/017): só quem cuida dos profissionais.
        if (! (bool) auth()->user()?->can(LinhaCuidadoAcesso::PERMISSAO_PROFISSIONAIS)) {
            return;
        }
        Menu::modify('admin-sidebar-menu', function ($menu) {
            $menu->url(url('/linha-cuidado/profissionais'), 'Profissionais', [
                'icon' => 'fa fa-id-card',
                'active' => request()->segment(1) === 'linha-cuidado' && request()->segment(2) === 'profissionais',
                'group' => 'saude',
            ]);
        });
    }
}
