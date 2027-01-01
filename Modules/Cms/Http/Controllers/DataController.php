<?php

namespace Modules\Cms\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Routing\Controller;
use Menu;

class DataController extends Controller
{
    /**
     * Defines module as a superadmin package.
     *
     * Adicionado 2026-04-26 (audit DataController) — antes Cms era 100%
     * superadmin-gated mas faltava o registro formal de pacote.
     */
    public function superadmin_package()
    {
        return [
            [
                'name' => 'cms_module',
                'label' => __('cms::lang.cms_module'),
                'default' => false,
            ],
        ];
    }

    /**
     * Permissões registradas no UI de Roles do UltimatePOS.
     *
     * Adicionado 2026-04-26 (audit DataController). Cms gerencia páginas,
     * blogs e contact-us — registramos permissão `cms.access` mínima.
     */
    public function user_permissions()
    {
        return [
            [
                'value' => 'cms.access',
                'label' => __('cms::lang.cms_module'),
                'default' => false,
            ],
        ];
    }

    /**
     * Adds cms menus
     *
     * @return null
     */
    public function modifyAdminMenu()
    {
        $module_util = new ModuleUtil();

        $business_id = session()->get('user.business_id');

        if (auth()->user()->can('superadmin')) {
            Menu::modify('admin-sidebar-menu', function ($menu) {
                // ADR 0180 Fase 4 Wave E — Cms é ghost virtual de Plataforma no
                // grupo canon `sistema` v3. Sem `shortcut` (acoplado em Governança);
                // `primary` = "Nova página" (a lista com o drawer de criação aberto);
                // `ghosts` = as 4 sub-telas do painel do site.
                $menu->url(
                    action([\Modules\Cms\Http\Controllers\CmsPageController::class, 'index'], ['type' => 'page']),
                    __('cms::lang.cms'),
                    [
                        'icon'    => 'fas fa-window-restore fa',
                        'style'   => config('app.env') == 'demo' ? 'background-color: #9E458B !important;' : '',
                        'active'  => request()->segment(1) == 'cms',
                        'primary' => [
                            'label'    => 'Nova página',
                            'href'     => '/cms/cms-page?type=page&novo=1',
                            'shortcut' => 'N',
                        ],
                        'ghosts'  => [
                            // Mesmos endereços e nomes de CmsAbas.tsx: com todas no menu, a tela não repete a faixa.
                            ['key' => 'cms-page',     'label' => 'Páginas',          'href' => '/cms/cms-page?type=page'],
                            ['key' => 'blog',         'label' => 'Blog',             'href' => '/cms/cms-page?type=blog'],
                            ['key' => 'testimonial',  'label' => 'Depoimentos',      'href' => '/cms/cms-page?type=testimonial'],
                            ['key' => 'site-details', 'label' => 'Detalhes do site', 'href' => '/cms/site-details'],
                        ],
                    ]
                )->order(5);
            });
        }
    }
}
