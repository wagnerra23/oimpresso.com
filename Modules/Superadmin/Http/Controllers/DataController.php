<?php

namespace Modules\Superadmin\Http\Controllers;

use App\System;
use App\Utils\Util;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Route;
use Menu;
use Modules\Superadmin\Notifications\NewBusinessNotification;
use Modules\Superadmin\Notifications\NewBusinessWelcomNotification;
use Modules\Superadmin\Support\RedactsPiiInLogs;
use Notification;

class DataController extends Controller
{
    use RedactsPiiInLogs;

    /**
     * Parses notification message from database.
     *
     * @return array
     */
    public function parse_notification($notification)
    {
        $notification_data = [];
        if ($notification->type ==
            'Modules\Superadmin\Notifications\SendSubscriptionExpiryAlert') {
            $data = $notification->data;
            $msg = __('superadmin::lang.subscription_expiry_alert', ['days_left' => $data['days_left'], 'app_name' => config('app.name')]);

            $notification_data = [
                'msg' => $msg,
                'icon_class' => 'fas fa-exclamation-triangle bg-yellow',
                'link' => action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'index']),
                'read_at' => $notification->read_at,
                'created_at' => $notification->created_at->diffForHumans(),
            ];
        } elseif ($notification->type ==
            'Modules\Superadmin\Notifications\SuperadminCommunicator') {
            $msg = __('superadmin::lang.new_message_from_superadmin');

            $notification_data = [
                'msg' => $msg,
                'icon_class' => 'fas fa-exclamation-triangle bg-yellow',
                'link' => action([\App\Http\Controllers\HomeController::class, 'showNotification'], [$notification->id]),
                'show_popup' => true,
                'read_at' => $notification->read_at,
                'created_at' => $notification->created_at->diffForHumans(),
            ];
        }

        return $notification_data;
    }

    /**
     * Function to be called after a new business is created.
     *
     * @return null
     */
    public function after_business_created($data)
    {
        try {
            //Send new registration notification to superadmin
            $is_notif_enabled =
            System::getProperty('enable_new_business_registration_notification');

            $common_util = new Util();

            if (! $common_util->IsMailConfigured()) {
                return null;
            }

            $email = System::getProperty('email');
            $business = $data['business'];

            if (! empty($email) && $is_notif_enabled == 1) {
                Notification::route('mail', $email)
                ->notify(new NewBusinessNotification($business));
            }

            //Send welcome email to business owner
            $welcome_email_settings = System::getProperties(['enable_welcome_email', 'welcome_email_subject', 'welcome_email_body'], true);

            if (isset($welcome_email_settings['enable_welcome_email']) && $welcome_email_settings['enable_welcome_email'] == 1 && ! empty($welcome_email_settings['welcome_email_subject']) && ! empty($welcome_email_settings['welcome_email_body'])) {
                $subject = $this->removeTags($welcome_email_settings['welcome_email_subject'], $business);
                $body = $this->removeTags($welcome_email_settings['welcome_email_body'], $business);

                $welcome_email_data = [
                    'subject' => $subject,
                    'body' => $body,
                ];

                Notification::route('mail', $business->owner->email)
                ->notify(new NewBusinessWelcomNotification($welcome_email_data));
            }
        } catch (\Exception $e) {
            // LGPD D7.a — exception->getMessage() pode conter PII cross-tenant
            $this->logEmergencyRedacted($e, 'DataController');
        }

        return null;
    }

    private function removeTags($string, $business)
    {
        $string = str_replace('{business_name}', $business->name, $string);
        $string = str_replace('{owner_name}', $business->owner->user_full_name, $string);

        return $string;
    }

    /**
     * Adds Superadmin menus
     *
     * @return null
     */
    public function modifyAdminMenu()
    {
        // Wagner 2026-05-22: entry "Superadmin" top-level REMOVIDA do sidebar.
        // Cascade Superadmin do user menu rodapé (PR #1401) já dá acesso a
        // Módulos/Backup/CMS/Conector/Office Impresso/Personalizar. Manter
        // 1 entry top-level era duplicação. Tela /superadmin acessível via
        // URL direta.
        //
        // [W] 2026-11-04: "pode colocar o super admin na Plataforma, sidebar". A entry
        // volta, mas no grupo PLATAFORMA (não mais solta no topo). Mesmo gate da rota:
        // `can('superadmin')` = username em `administrator_usernames` (middleware
        // `superadmin`), que o bypass do Admin#{biz} no Gate::before não cobre.
        if (auth()->user()->can('superadmin')) {
            Menu::instance('admin-sidebar-menu')->url(
                url('/superadmin'),
                'Super Admin',
                [
                    'icon'   => 'fa fas fa-user-shield',
                    'active' => request()->segment(1) == 'superadmin',
                    'group'  => 'plataforma',
                    // [W] 2026-12-21: o dropdown `moduleNav` ao lado do título saiu; a navegação do
                    // módulo vira abas abaixo do PageHeader (`SuperadminTabs` → `ModuleTabs`), na
                    // ordem do protótipo (`superadmin-page.jsx` → SA_ABAS). Uma lista só para o
                    // sidebar e as abas (ADR 0180). Módulos vem depois: o
                    // protótipo não a desenha. Aponta para a lista, não para /superadmin/install, que abria
                    // sozinho o diálogo "Reinstalar Superadmin?" ([W] 2026-12-22). "Páginas do site" saiu do menu ([W] 2026-12-22): repetia o
                    // CMS e estava sem nenhuma página; a tela segue em /superadmin/frontend-pages.
                    // [W] 2026-12-22: 8 itens em PLATAFORMA, sem submenu. `area` é o item do sidebar que
                    // junta as telas (`abrirSuperadmin`) e as abas que aparecem dentro delas (`ModuleTabs`).
                    'ghosts' => $this->telasDaPlataforma(),
                ]
            )->order(95);
        }

        // Mesmo gate da rota (`SubscriptionController::index` só confere esta permissão). O
        // `business_settings.access` a mais escondia o item de quem abre a rota. O dropdown
        // "Configurações" do core já se abre para esta permissão sozinha (AdminSidebarMenu,
        // US-GOV-059 classe D) — auditoria 2026-11-05, eixo 5 §5.
        if (auth()->user()->can('superadmin.access_package_subscriptions')) {
            $menu = Menu::instance('admin-sidebar-menu');
            $menu->whereTitle(__('business.settings'), function ($sub) {
                $sub->url(
                    action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'index']),
                    __('superadmin::lang.subscription'),
                    ['icon' => 'fa fas fa-sync', 'active' => request()->segment(1) == 'subscription']
                );
            });
        }
    }

    /**
     * Telas do superadmin, na ordem do menu e das abas. As de outros módulos (Conector, Indicações,
     * Leis e mapa, Acessos, as técnicas da Forja) só entram quando a rota existe: módulo desligado não vira
     * link morto. A tela que pede permissão própria só entra para quem a tem: aba que responde 403 engana.
     *
     * @return array<int, array{area: string, key: string, label: string, href: string, icon: string}>
     */
    private function telasDaPlataforma(): array
    {
        $telas = [
            // área, key, rótulo, endereço, ícone, rota exigida (null = sempre), permissão além de superadmin
            ['Visão geral', 'visao', 'Visão geral', '/superadmin', 'layout-dashboard', null],
            ['Clientes', 'negocios', 'Clientes', '/superadmin/business', 'building-2', null],
            ['Clientes', 'assinaturas', 'Assinaturas', '/superadmin/superadmin-subscription', 'receipt-text', null],
            ['Clientes', 'pacotes', 'Pacotes', '/superadmin/packages', 'package', null],
            ['Clientes', 'usuarios', 'Usuário 360°', '/superadmin/usuarios', 'user-search', null],
            ['Clientes', 'comunicador', 'Comunicador', '/superadmin/communicator', 'messages-square', null],
            ['Associações e clínicas', 'indicacoes', 'Indicações', '/clinica-plataforma/indicacoes', 'user-plus', 'clinica.plataforma.indicacoes'],
            ['Associações e clínicas', 'leis', 'Leis e mapa', '/associacoes/leis', 'scale', 'associacoes.leis'],
            ['Manutenção', 'modulos', 'Módulos', '/modulos', 'wrench', null],
            ['Manutenção', 'backup', 'Backup', '/backup', 'archive', null],
            ['Manutenção', 'conector', 'Conector', '/connector/client', 'plug', 'connector.client.index'],
            ['Manutenção', 'configuracoes', 'Configurações', '/superadmin/settings', 'settings', null],
            ['Manutenção', 'regras-suprimentos', 'Regras de compra e estoque', '/suprimentos/regras', 'list-checks', 'suprimentos.regras.pagina'],
            ['Manutenção', 'conexoes-ia', 'Conexões de IA', '/superadmin/conexoes-ia', 'bot', 'jana.conexoes-ia.index'],
            ['Manutenção', 'acessos', 'Acessos', '/suporte/log', 'file-lock-2', 'suporte.log'],
            // A parte técnica que era da Forja (ADR 0507): o trabalho da equipe ficou em "Equipe".
            ['Manutenção', 'saude', 'Saúde do sistema', '/forja/saude', 'activity', 'forja.saude', 'jana.mcp.usage.all'],
            ['Manutenção', 'mcp', 'MCP', '/forja/mcp', 'server', 'forja.mcp', 'jana.mcp.usage.all'],
            ['Manutenção', 'integrador', 'Integrador', '/forja/integrador', 'git-merge', 'forja.integrador', 'jana.mcp.usage.all'],
            ['Manutenção', 'acesso-mcp', 'Acesso ao MCP', '/team-mcp/team', 'key-round', 'team-mcp.team.index', 'jana.mcp.usage.all'],
            ['Manutenção', 'sessoes', 'Sessões do Claude', '/team-mcp/cc-sessions', 'terminal', 'team-mcp.cc.index', 'jana.cc.read.team'],
        ];

        $saida = [];
        foreach ($telas as $tela) {
            [$area, $key, $label, $href, $icon, $rota] = $tela;
            $permissao = $tela[6] ?? null;
            if (($rota === null || Route::has($rota)) && ($permissao === null || auth()->user()->can($permissao))) {
                $saida[] = compact('area', 'key', 'label', 'href', 'icon');
            }
        }

        return $saida;
    }

    /**
     * Defines user permissions for the module.
     *
     * @return array
     */
    public function user_permissions()
    {
        return [
            [
                'value' => 'superadmin.access_package_subscriptions',
                'label' => __('superadmin::lang.access_package_subscriptions'),
                'default' => false,
            ],
        ];
    }
}
