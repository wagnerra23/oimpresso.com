<?php

namespace Modules\OficinaAuto\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Routing\Controller;
use Menu;
use Modules\OficinaAuto\Services\OficinaAutoAcesso;

/**
 * DataController — Modules/OficinaAuto (vertical CNAEs 4520/2212/4581).
 *
 * Convenção UltimatePOS: middleware `AdminSidebarMenu` chama
 * `Modules\OficinaAuto\Http\Controllers\DataController@modifyAdminMenu`
 * em cada request da sidebar admin.
 *
 * Hooks `superadmin_package` e `user_permissions` são chamados na tela de Roles/Packages.
 *
 * V0 scaffold: 8 permissões + sidebar com 2 sub-itens (Veículos, Ordens de Serviço).
 * NOTA: hardcoded PT-BR em labels — NÃO usar __('alias::key') em DataController
 * (LegacyMenuAdapter não resolve traduções — RUNBOOK §troubleshooting).
 *
 * @see memory/requisitos/OficinaAuto/SPEC.md
 * @see memory/decisions/0137-modules-oficinaauto-qualificada.md
 */
class DataController extends Controller
{
    /**
     * Feature flag em Superadmin > Packages.
     */
    public function superadmin_package(): array
    {
        return [
            [
                'name'    => 'oficina_auto_module',
                'label'   => 'Módulo Oficina Auto (CNAEs 4520/2212/4581 — oficinas automotivas)',
                'default' => false,
            ],
        ];
    }

    /**
     * Permissões do módulo na tela de Roles.
     * 8 permissões cobrindo CRUD Vehicle + CRUD ServiceOrder (ADR 0137).
     */
    public function user_permissions(): array
    {
        return [
            [
                'value'   => 'oficinaauto.access',
                'label'   => 'Oficina Auto: acessar módulo',
                'default' => false,
            ],
            [
                'value'   => 'oficinaauto.vehicle.view',
                'label'   => 'Oficina Auto: ver veículos',
                'default' => false,
            ],
            [
                'value'   => 'oficinaauto.vehicle.create',
                'label'   => 'Oficina Auto: criar veículos',
                'default' => false,
            ],
            [
                'value'   => 'oficinaauto.vehicle.update',
                'label'   => 'Oficina Auto: editar veículos',
                'default' => false,
            ],
            [
                'value'   => 'oficinaauto.vehicle.delete',
                'label'   => 'Oficina Auto: excluir veículos',
                'default' => false,
            ],
            [
                'value'   => 'oficinaauto.service_order.view',
                'label'   => 'Oficina Auto: ver ordens de serviço',
                'default' => false,
            ],
            [
                'value'   => 'oficinaauto.service_order.create',
                'label'   => 'Oficina Auto: criar ordens de serviço',
                'default' => false,
            ],
            [
                'value'   => 'oficinaauto.service_order.update',
                'label'   => 'Oficina Auto: editar ordens de serviço',
                'default' => false,
            ],
            [
                'value'   => 'oficinaauto.service_order.delete',
                'label'   => 'Oficina Auto: excluir ordens de serviço',
                'default' => false,
            ],
            [
                // Só pesa com a função `equipe` ligada (RecursosDaOficina); sem ela todos veem valores.
                'value'   => 'oficinaauto.valores.view',
                'label'   => 'Oficina Auto: ver preço e custo na ordem de serviço',
                'default' => false,
            ],
        ];
    }

    /**
     * Injeta item "Oficina Auto" na sidebar do AdminLTE.
     * Sub-itens: Veículos, Ordens de Serviço.
     */
    public function modifyAdminMenu(): void
    {
        $module_util = new ModuleUtil();

        if (auth()->user()->can('superadmin')) {
            $is_enabled = $module_util->isModuleInstalled('OficinaAuto');
        } else {
            // Mesma regra do middleware das rotas (OficinaAutoLiberado): menu e rota não discordam.
            $is_enabled = app(OficinaAutoAcesso::class)->pacoteAtivo(session()->get('user.business_id'));
        }

        if (! $is_enabled) {
            return;
        }

        $usuario_pode_ver = auth()->user()->can('superadmin')
            || auth()->user()->can('oficinaauto.access')
            || auth()->user()->can('oficinaauto.vehicle.view')
            || auth()->user()->can('oficinaauto.service_order.view');

        if (! $usuario_pode_ver) {
            return;
        }

        $segmento_ativo = request()->segment(1) === 'oficina-auto';
        // A aba Gestão só existe na empresa que ligou alguma função (RecursosDaOficina).
        // A permissão vem antes: quem não vê a aba não gasta a consulta ao banco.
        $gestao = (auth()->user()->can('superadmin') || auth()->user()->can('oficinaauto.service_order.view'))
            && app(\Modules\OficinaAuto\Services\Recursos\RecursosDaOficina::class)->ligados((int) session('user.business_id')) !== [];

        Menu::modify(
            'admin-sidebar-menu',
            function ($menu) use ($segmento_ativo, $gestao) {
                // ADR 0180 Fase 4 Wave B (2026-05-21) + Wagner 2026-05-25:
                // Pattern canon v3: href DIRETO (não mais `Menu::dropdown` com sub-items
                // popover) + ghosts no PageHeader (viram tabs/atalhos secundários da página).
                //
                // Order 31: COMERCIAL abaixo de Vendas (order 30) — Wagner 2026-05-25
                // pediu "Oficina Auto vai pra comercial abaixo de vendas" (operação
                // de oficina é atividade comercial · não produção como fluxo Repair).
                // Frontend SIDEBAR_GROUPS (Components/cockpit/Sidebar.tsx) reconhece
                // label 'Oficina Auto' no grupo 'comercial' (PR companion).
                //
                // Sub-popover legacy (Veículos + Ordens de Serviço) ELIMINADO:
                // viraram ghosts (tabs PageHeader v3) — 3 atalhos visíveis na própria
                // página /oficina-auto/* sem precisar hover sidebar.
                //
                //  - `shortcut` G Y → atalho overlay (não-conflito com Repair G O)
                //  - `primary`     → "Nova OS" via ServiceOrderController@create
                //  - `ghosts`      → Pátio, Ordens de serviço, Aprovações, Agenda, Veículos (as abas da tela)
                // Kanban canônico ÚNICO = Quadro de OS (ADR 0265 — unificação dos 2
                // kanbans; /oficina-auto/producao-oficina virou redirect 301 pro board).
                $menu->url(
                    url('/oficina-auto/ordens-servico/board'),
                    'Oficina Auto',
                    [
                        'icon'     => 'fa fas fa-wrench',
                        'active'   => $segmento_ativo,
                        'shortcut' => 'G Y',
                        // O item aponta para o Pátio; sem isto ele se apagava nas outras abas.
                        'rotas'    => ['/oficina-auto'],
                        'primary'  => [
                            'label'    => 'Nova OS',
                            'href'     => '/oficina-auto/ordens-servico/create',
                            'shortcut' => 'N',
                        ],
                        'ghosts'   => array_merge([
                            ['key' => 'quadro-os',      'label' => 'Pátio',              'href' => '/oficina-auto/ordens-servico/board'],
                            ['key' => 'ordens-servico', 'label' => 'Ordens de serviço',  'href' => '/oficina-auto/ordens-servico'],
                            ['key' => 'aprovacoes',     'label' => 'Aprovações',         'href' => '/oficina-auto/aprovacoes'],
                            ['key' => 'agenda',         'label' => 'Agenda',             'href' => '/oficina-auto/agenda'],
                            ['key' => 'veiculos',       'label' => 'Veículos',           'href' => '/oficina-auto/veiculos'],
                        ], $gestao ? [['key' => 'gestao', 'label' => 'Gestão', 'href' => '/oficina-auto/gestao']] : []),
                    ]
                )->order(31);
            }
        );
    }
}
