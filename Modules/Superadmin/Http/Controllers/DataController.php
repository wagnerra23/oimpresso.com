<?php

namespace Modules\Superadmin\Http\Controllers;

use App\System;
use App\Utils\Util;
use Illuminate\Routing\Controller;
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
                    'ghosts' => [
                        ['key' => 'visao',         'label' => 'Visão geral',     'href' => '/superadmin',                         'icon' => 'layout-dashboard'],
                        ['key' => 'negocios',      'label' => 'Clientes',        'href' => '/superadmin/business',                'icon' => 'building-2'],
                        ['key' => 'assinaturas',   'label' => 'Assinaturas',     'href' => '/superadmin/superadmin-subscription', 'icon' => 'receipt-text'],
                        ['key' => 'pacotes',       'label' => 'Pacotes',         'href' => '/superadmin/packages',                'icon' => 'package'],
                        ['key' => 'usuarios',      'label' => 'Usuário 360°',    'href' => '/superadmin/usuarios',                'icon' => 'user-search'],
                        ['key' => 'comunicador',   'label' => 'Comunicador',     'href' => '/superadmin/communicator',            'icon' => 'messages-square'],
                        // [W] 2026-12-22: a caixa do "Reclamar ou sugerir", de todas as empresas. Só entra com
                        // a rota no ar: módulo VozDoCliente desligado não vira link morto.
                        ...(\Route::has('voz-do-cliente.index')
                            ? [['key' => 'voz', 'label' => 'Voz do Cliente', 'href' => '/voz-do-cliente', 'icon' => 'message-square']]
                            : []),
                        ['key' => 'configuracoes', 'label' => 'Configurações',   'href' => '/superadmin/settings',                'icon' => 'settings'],
                        ['key' => 'modulos',       'label' => 'Módulos',         'href' => '/modulos',                            'icon' => 'wrench'],
                        ['key' => 'backup',        'label' => 'Backup',          'href' => '/backup',                             'icon' => 'archive'],
                    ],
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
