<?php

namespace Modules\Whatsapp\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Routing\Controller;
use Menu;

/**
 * DataController do módulo Whatsapp (label visível: "Atendimento").
 *
 * @see memory/decisions/0096-modulo-whatsapp-meta-cloud-api-direto.md
 * @see memory/decisions/0135-omnichannel-arquitetura-whatsapp-base.md
 * @see memory/decisions/0180-sidebar-v3-5-grupos-ghosts-header.md
 */
class DataController extends Controller
{
    public function superadmin_package(): array
    {
        return [
            [
                'name'    => 'whatsapp_module',
                'label'   => 'Módulo Whatsapp (Z-API + Meta Cloud)',
                'default' => false,
            ],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => 'whatsapp.access',           'label' => 'Whatsapp: acessar módulo',                  'default' => false],
            ['value' => 'whatsapp.send',             'label' => 'Whatsapp: enviar mensagem manual',          'default' => false],
            ['value' => 'whatsapp.assign',           'label' => 'Whatsapp: atribuir conversa a atendente',   'default' => false],
            ['value' => 'whatsapp.templates.manage', 'label' => 'Whatsapp: gerenciar templates HSM/locais',  'default' => false],
            ['value' => 'whatsapp.settings.manage',  'label' => 'Whatsapp: configurar drivers (Z-API/Meta)', 'default' => false],
            ['value' => 'whatsapp.metricas.view',    'label' => 'Whatsapp: ver métricas (custo/deflection)', 'default' => false],
            // US-GOV-059 classe C: exigida pelo BroadcastController (L138) e
            // inexistente em código e na tabela `permissions` (verificado em prod).
            // Nome mantido como o código usa — o hífen desvia do padrão de ponto
            // do módulo, mas renomear exigiria tocar o consumidor sem ganho funcional.
            ['value' => 'whatsapp.view-all-phones',  'label' => 'Whatsapp: ver conversas de TODOS os números', 'default' => false],
        ];
    }

    /**
     * Wagner 2026-05-22 P0: refaz contrato v2 que estava no PR #1392 fechado.
     * Hub Atendimento canon ADR 0180 — declara group:'atendimento' (HIDDEN_GROUP
     * no sidebar — shortcut topo cobre) + ghosts visíveis no header /atendimento
     * (eram 7; "Time" saiu em 2026-11-05 — ver comentário no submenu).
     * Canais, Templates e Macros só para quem tem `whatsapp.settings.manage`, no submenu e nos ghosts.
     * Métricas só para quem tem `whatsapp.metricas.view`, idem.
     *
     * Zera 6 órfãs: Channels/Csat/Macros/Metricas/JanaTemplates/Employee Scorecards
     * (todas acessíveis agora via ghost no header em vez de só URL direta).
     */
    public function modifyAdminMenu(): void
    {
        $module_util = new ModuleUtil();

        if (auth()->user()->can('superadmin')) {
            $is_enabled = $module_util->isModuleInstalled('Whatsapp');
        } else {
            $business_id = session()->get('user.business_id');
            $is_enabled = (bool) $module_util->hasThePermissionInSubscription(
                $business_id,
                'whatsapp_module',
                'superadmin_package'
            );
        }

        if (! $is_enabled) {
            return;
        }

        if (! (auth()->user()->can('superadmin') || auth()->user()->can('whatsapp.access'))) {
            return;
        }

        $background_color = config('app.env') == 'demo' ? '#a8d8ea' : '';
        $segmento_ativo = request()->segment(1) === 'atendimento';

        // Mesma permissão das rotas de Canais, Templates e Macros (`can:whatsapp.settings.manage`).
        // Vale para o submenu E para os ghosts: sem ela o clique dá 403.
        $pode_configurar = auth()->user()->can('superadmin') || auth()->user()->can('whatsapp.settings.manage');
        $pode_ver_metricas = auth()->user()->can('superadmin') || auth()->user()->can('whatsapp.metricas.view');

        // Os nomes são os mesmos do menu por ramo (config/menu_novo.php): a pessoa lê o mesmo rótulo nos dois.
        // O Painel e os modelos aprovados pelo WhatsApp entraram em 2026-12-30: antes só se chegava a eles
        // por links no cabeçalho de Conversas.
        $pode_modelos_whatsapp = auth()->user()->can('superadmin') || auth()->user()->can('whatsapp.templates.manage');

        $ghosts = [
            ['key' => 'caixa', 'label' => 'Conversas', 'href' => '/atendimento/caixa-unificada'],
        ];
        if ($pode_configurar) {
            $ghosts[] = ['key' => 'painel',    'label' => 'Painel',          'href' => '/atendimento/painel'];
            $ghosts[] = ['key' => 'canais',    'label' => 'Canais',          'href' => '/atendimento/canais'];
            // As filas são uma gaveta da tela de Conversas: o endereço abre a tela com ela aberta (UC-CXU-97).
            $ghosts[] = ['key' => 'filas',     'label' => 'Filas',           'href' => '/atendimento/caixa-unificada?filas=1'];
            $ghosts[] = ['key' => 'templates', 'label' => 'Modelos da Jana', 'href' => '/atendimento/canais/jana-templates'];
        }
        if ($pode_modelos_whatsapp) {
            $ghosts[] = ['key' => 'modelos_whatsapp', 'label' => 'Modelos do WhatsApp', 'href' => '/whatsapp/templates'];
        }
        if ($pode_configurar) {
            $ghosts[] = ['key' => 'macros',    'label' => 'Macros',    'href' => '/atendimento/macros'];
        }
        if ($pode_ver_metricas) {
            $ghosts[] = ['key' => 'metricas', 'label' => 'Métricas', 'href' => '/atendimento/metricas'];
        }
        $ghosts[] = ['key' => 'csat',     'label' => 'Satisfação',     'href' => '/atendimento/csat'];

        Menu::modify(
            'admin-sidebar-menu',
            function ($menu) use ($background_color, $segmento_ativo, $pode_configurar, $pode_ver_metricas, $pode_modelos_whatsapp, $ghosts) {
                $menu->dropdown(
                    'Atendimento',
                    function ($sub) use ($pode_configurar, $pode_ver_metricas, $pode_modelos_whatsapp) {
                        $sub->url(route('atendimento.caixa-unificada.index'), 'Conversas', [
                            'icon'   => 'fa fas fa-inbox',
                            'active' => request()->segment(2) === 'caixa-unificada',
                        ]);

                        if ($pode_configurar) {
                            $sub->url(route('atendimento.painel.index'), 'Painel', [
                                'icon'   => 'fa fas fa-tachometer-alt',
                                'active' => request()->segment(2) === 'painel',
                            ]);
                            $sub->url(route('atendimento.channels.index'), 'Canais', [
                                'icon'   => 'fa fas fa-plug',
                                'active' => request()->segment(2) === 'canais' && request()->segment(3) !== 'jana-templates',
                            ]);
                            $sub->url(route('atendimento.caixa-unificada.index', ['filas' => 1]), 'Filas', [
                                'icon'   => 'fa fas fa-layer-group',
                                'active' => false,
                            ]);
                            $sub->url(route('atendimento.canais.jana_templates.show'), 'Modelos da Jana', [
                                'icon'   => 'fa fas fa-file-alt',
                                'active' => request()->segment(3) === 'jana-templates',
                            ]);
                        }
                        if ($pode_modelos_whatsapp) {
                            $sub->url(route('whatsapp.templates.index'), 'Modelos do WhatsApp', [
                                'icon'   => 'fa fas fa-file-signature',
                                'active' => request()->is('whatsapp/templates*'),
                            ]);
                        }
                        if ($pode_configurar) {
                            $sub->url(route('atendimento.macros.index'), 'Macros', [
                                'icon'   => 'fa fas fa-bolt',
                                'active' => request()->segment(2) === 'macros',
                            ]);
                        }

                        if ($pode_ver_metricas) {
                            $sub->url(route('atendimento.metricas.index'), 'Métricas', [
                                'icon'   => 'fa fas fa-chart-line',
                                'active' => request()->segment(2) === 'metricas',
                            ]);
                        }
                        $sub->url(route('atendimento.csat.index'), 'Satisfação', [
                            'icon'   => 'fa fas fa-smile',
                            'active' => request()->segment(2) === 'csat',
                        ]);
                        // "Time" (atendimento.employee.scorecards) saiu do menu em
                        // 2026-11-05 (auditoria Whatsapp, lote 0): a rota devolve
                        // JsonResponse cru, não tela. Volta quando houver Page.
                    },
                    [
                        'icon'     => 'fa fas fa-comments',
                        'style'    => 'background-color:' . $background_color,
                        'active'   => $segmento_ativo,
                        'group'    => 'atendimento',
                        'shortcut' => 'G A',
                        'primary'  => [
                            'label'    => 'Nova conversa',
                            'href'     => '/atendimento?new=1',
                            'shortcut' => 'N',
                        ],
                        'ghosts'   => $ghosts,
                    ]
                )->order(89);
            }
        );
    }
}
