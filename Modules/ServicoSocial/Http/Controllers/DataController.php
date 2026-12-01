<?php

namespace Modules\ServicoSocial\Http\Controllers;

use Illuminate\Routing\Controller;
use Menu;
use Modules\ServicoSocial\Services\ServicoSocialAcesso;

/**
 * DataController — Modules/ServicoSocial (ADR 0461).
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca por if de
 * business no código ({@see memory/proibicoes.md}). Pacote desligado por padrão.
 */
class DataController extends Controller
{
    public const PACOTE = ServicoSocialAcesso::PACOTE;

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo Servico social (laudo biopsicossocial conjunto e sigilo CFESS)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => ServicoSocialAcesso::PERMISSAO, 'label' => 'Servico social: acessar o modulo e o laudo conjunto', 'default' => false],
            ['value' => ServicoSocialAcesso::PERMISSAO_GERIR, 'label' => 'Servico social: registrar perfis CRESS e o desligamento (sem ler o sigiloso)', 'default' => false],
        ];
    }

    /** Item "Serviço social" no grupo Saúde. A mesma regra do middleware ({@see ServicoSocialAcesso::liberado}). */
    public function modifyAdminMenu(): void
    {
        if (! app(ServicoSocialAcesso::class)->liberado(auth()->user(), session()->get('user.business_id'))) {
            return;
        }

        Menu::modify('admin-sidebar-menu', function ($menu) {
            $menu->url(url('/servico-social'), 'Serviço social', [
                'icon' => 'fa fa-handshake-o',
                'active' => request()->segment(1) === 'servico-social',
                // [W] 2026-12-01 (ADR 0462): módulos da linha de cuidado ficam no grupo SAÚDE.
                'group' => 'saude',
            ]);
        });
    }
}
