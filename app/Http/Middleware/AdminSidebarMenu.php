<?php

namespace App\Http\Middleware;

use App\Utils\ModuleUtil;
use Closure;
use Menu;
use Modules\CustomDashboard\Entities\CustomDashboard;

class AdminSidebarMenu
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        // Pula criação do menu em AJAX tradicional (DataTables, dropdowns, etc.)
        // EXCETO Inertia — navegação SPA precisa do menu em toda resposta
        // porque HandleInertiaRequests::share('shell.menu') lê a instância
        // populada aqui. Sem isso o sidebar fica vazio ao clicar em links.
        if ($request->ajax() && ! $request->header('X-Inertia')) {
            return $next($request);
        }

        Menu::create('admin-sidebar-menu', function ($menu) {
            $enabled_modules = !empty(session('business.enabled_modules')) ? session('business.enabled_modules') : [];
            // Defensive: session pode armazenar enabled_modules como string JSON
            // se o cast `array` do Business model não foi aplicado (ex: session
            // hidratada via DB::table sem cast, ou Eloquent serializado perdeu cast
            // entre requests). json_decode garante array sempre que entrar em in_array.
            if (is_string($enabled_modules)) {
                $decoded = json_decode($enabled_modules, true);
                $enabled_modules = is_array($decoded) ? $decoded : [];
            }

            $common_settings = !empty(session('business.common_settings')) ? session('business.common_settings') : [];
            $pos_settings = !empty(session('business.pos_settings')) ? json_decode(session('business.pos_settings'), true) : [];

            // Wagner 2026-05-20 Fase 1 deprecação legacy — quando Modules/Financeiro
            // está habilitado pro business + user tem permission, esconde dropdowns
            // core "Despesas" (L498) e "Contas de pagamento" (L534) pra evitar
            // duplicação de domínio. Dados não somem, deeplinks /expenses e /account
            // continuam funcionando. Mesmo pattern de gate usado em
            // Modules/Financeiro/Http/Controllers/DataController::modifyAdminMenu().
            $financeiro_module_util = new ModuleUtil();
            if (auth()->user()->can('superadmin')) {
                $financeiro_enabled = $financeiro_module_util->isModuleInstalled('Financeiro');
            } else {
                $financeiro_enabled = (bool) $financeiro_module_util->hasThePermissionInSubscription(
                    session('user.business_id'),
                    'financeiro_module',
                    'superadmin_package'
                ) && auth()->user()->can('financeiro.access');
            }

            $is_admin = auth()->user()->hasRole('Admin#' . session('business.id')) ? true : false;
            //Home
            //     $menu->url(action([\App\Http\Controllers\HomeController::class, 'index']), __('home.home'), ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
            //     <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
            //     <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
            //     <path d="M5 12l-2 0l9 -9l9 9l-2 0"></path>
            //     <path d="M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-7"></path>
            //     <path d="M10 12h4v4h-4z"></path>
            //   </svg>', 'active' => request()->segment(1) == 'home'])->order(5);

            
                  
            // ⚠️ 2026-10-29 [W]: a Visão geral voltou pra `/home` (routes/web.php);
            // `/dashboard-legacy` virou redirect, então o `action()` abaixo resolve
            // pra `/home` e o `active` compara com `'home'`. O parágrafo seguinte
            // era verdade entre 2026-08-28 e 2026-10-29.
            // `active` media o segmento de `/dashboard-legacy`, NÃO de `/home`.
            // Medido 2026-08-28: existe UMA única rota declarando
            // `HomeController@index` (routes/web.php, name `home.legacy`), então
            // o `action()` acima resolve pra `/dashboard-legacy` e o
            // `segment(1)` é `dashboard-legacy`. A comparação anterior era com
            // `'home'` — permanentemente falsa, e por isso a entry do destino
            // pós-login nunca acendia. `/home` é só um 302 (linha ~523).
            // `group => 'landing'` é o que TIRA esta entry dos grupos e a põe
            // fixa no topo do cockpit ([W] 2026-08-28). O React só LÊ o group —
            // não casa label — pela regra [W] 2026-05-19 ("DataController
            // declara, frontend não hardcode"). Sem este `group` a entry cairia
            // em MAIS, porque 'Visão geral' não está em `SIDEBAR_GROUPS.items[]`
            // de grupo nenhum (medido). É por isso que label e group mudam
            // JUNTOS: um sem o outro é regressão de alocação.
            $menu->url(action([\App\Http\Controllers\HomeController::class, 'index']), __('home.visao_geral'), ['group' => 'landing', 'icon' => '<svg xmlns="http://www.w3.org/2000/svg" class="tw-size-5 tw-shrink-0" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path stroke="none" d="M0 0h24v24H0z" fill="none"/>
            <path d="M5 12l-2 0l9 -9l9 9l-2 0" />
            <path d="M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-7" />
            <path d="M10 12h4v4h-4z" />
          </svg>', 'active' => request()->segment(1) === 'home'])->order(5);

            //User management dropdown
            if (auth()->user()->can('user.view') || auth()->user()->can('user.create') || auth()->user()->can('roles.view')
                || auth()->user()->can('commission_agent.view') || auth()->user()->can('commission_agent.manage')) {
                $menu->dropdown(
                    // Rótulo do protótipo (data.jsx, SISTEMA). A chave de tradução segue nos títulos de tela.
                    'Usuários',
                    function ($sub) {
                        if (auth()->user()->can('user.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ManageUserController::class, 'index']),
                                __('user.users'),
                                ['icon' => '', 'active' => request()->segment(1) == 'users']
                            );
                        }
                        if (auth()->user()->can('roles.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\RoleController::class, 'index']),
                                __('user.roles'),
                                ['icon' => '', 'active' => request()->segment(1) == 'roles']
                            );
                        }
                        if (auth()->user()->can('commission_agent.view') || auth()->user()->can('commission_agent.manage')) {
                            $sub->url(
                                action([\App\Http\Controllers\SalesCommissionAgentController::class, 'index']),
                                __('lang_v1.sales_commission_agents'),
                                ['icon' => '', 'active' => request()->segment(1) == 'sales-commission-agents']
                            );
                        }
                        if (app(\App\Services\Acesso\ProtecaoDeConta::class)->administra(auth()->user(), (int) auth()->user()->business_id)) {
                            $sub->url(route('seguranca.index'), 'Segurança', ['icon' => '', 'active' => request()->segment(1) == 'seguranca']);
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M9 7m-4 0a4 4 0 1 0 8 0a4 4 0 1 0 -8 0"></path>
                    <path d="M3 21v-2a4 4 0 0 1 4 -4h4a4 4 0 0 1 4 4v2"></path>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                    <path d="M21 21v-2a4 4 0 0 0 -3 -3.85"></path>
                  </svg>', ]
                )->order(10);
            }

            // Contatos single-link (ADR 0180 + AP19 LEARNINGS 2026-05-25):
            // Era dropdown popup-menu com sub-items (Fornecedores/Clientes/Grupos/Importar/Map)
            // → migrado pra SINGLE-LINK apontando pra `/contacts?type=all` (aba Todos).
            // Sub-views (filtros por tipo) viraram tabs no PageHeader Zona C da própria tela.
            // Ações secundárias (Importar/Exportar/Grupos) viraram items no overflow `⋮` do header.
            // "Sidebar é mapa de DESTINOS, não AÇÕES" (ADR 0180 § Justificativa).
            if (auth()->user()->can('supplier.view') || auth()->user()->can('customer.view') || auth()->user()->can('supplier.view_own') || auth()->user()->can('customer.view_own')) {
                $menu->url(
                    action([\App\Http\Controllers\ContactController::class, 'index'], ['type' => 'all']),
                    // Rótulo do protótipo (data.jsx, CADASTRO); a rota já abre /cliente.
                    'Clientes',
                    [
                        'icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                            <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                            <path d="M20 6v12a2 2 0 0 1 -2 2h-10a2 2 0 0 1 -2 -2v-12a2 2 0 0 1 2 -2h10a2 2 0 0 1 2 2z"></path>
                            <path d="M10 16h6"></path>
                            <path d="M13 11m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0"></path>
                            <path d="M4 8h3"></path>
                            <path d="M4 12h3"></path>
                            <path d="M4 16h3"></path>
                          </svg>',
                        'active' => request()->segment(1) == 'contacts'
                                    || request()->segment(1) == 'cliente'
                                    || request()->segment(1) == 'customer-group',
                        'id' => 'tour_step4',
                    ]
                )->order(15);
            }

            //Products dropdown
            // Playbook Produto · thread 08: cada item fica atrás da MESMA permissão que a tela dele
            // cobra (sem link que dá 403, sem esconder link que abre). Até aqui Etiquetas pedia
            // `product.view` e a tela cobra `print_labels.access`; Atualizar preço pedia
            // `product.create` e a tela cobra `product.update`; Variações pedia `product.create` e
            // Garantias não tinha guarda — as telas cobram `variation.*` e `warranty.*` (thread 01).
            // As 6 tabelas de apoio viraram abas de Produto/Cadastros (threads 02/03), servida em
            // `/units`, que escolhe a aba por `?aba=` (UnitController::propsCadastros). Os itens
            // delas apontam pra aba, não mais pras rotas Blade de cada uma.
            $pode = fn (string ...$perms) => collect($perms)->contains(fn ($p) => auth()->user()->can($p));
            $cadastros = [
                // [aba, rótulo da aba em Produto/Cadastros, permissões com que a aba aparece]
                ['variacoes', 'Variações', ['variation.view', 'variation.create']],
                ['grupos', 'Grupos de preço', ['product.create']],
                ['unidades', 'Unidades', ['unit.view', 'unit.create']],
                ['categorias', 'Categorias', ['category.view', 'category.create']],
                ['marcas', 'Marcas', ['brand.view', 'brand.create']],
                ['garantias', 'Garantias', ['warranty.view', 'warranty.create']],
            ];
            $abasVisiveis = array_values(array_filter($cadastros, fn ($c) => $pode(...$c[2])));
            if ($pode('product.view', 'product.create', 'product.update', 'product.opening_stock', 'print_labels.access')
                || $abasVisiveis) {
                $menu->dropdown(
                    __('sale.products'),
                    function ($sub) use ($abasVisiveis) {
                        if (auth()->user()->can('product.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ProductController::class, 'index']),
                                __('lang_v1.list_products'),
                                ['icon' => '', 'active' => request()->segment(1) == 'products' && request()->segment(2) == '']
                            );
                        }

                        // A entrada "Consulta de Produtos" (/products/unificado), ligada em
                        // 2026-09-21, saiu do menu em 2026-11-18 a pedido de [F]: era o protótipo
                        // inicial, substituído pela lista que já está em produção em /products.
                        // A rota continua existindo; só não tem mais link no menu.

                        if (auth()->user()->can('product.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\ProductController::class, 'create']),
                                __('product.add_product'),
                                ['icon' => '', 'active' => request()->segment(1) == 'products' && request()->segment(2) == 'create']
                            );
                        }

                        // As 5 telas novas de Produto, com o rótulo do protótipo (data.jsx, ghosts de
                        // Produtos). Guarda = a primeira checagem do método que serve a tela.
                        // LabelsController::show
                        if (auth()->user()->can('print_labels.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\LabelsController::class, 'show']),
                                'Imprimir etiquetas',
                                ['icon' => '', 'active' => request()->segment(1) == 'labels' && request()->segment(2) == 'show']
                            );
                        }
                        // SellingPriceGroupController::updateProductPrice
                        if (auth()->user()->can('product.update')) {
                            $sub->url(
                                action([\App\Http\Controllers\SellingPriceGroupController::class, 'updateProductPrice']),
                                'Atualizar preço',
                                ['icon' => '', 'active' => request()->segment(1) == 'update-product-price']
                            );
                        }
                        // ImportProductsController::index
                        if (auth()->user()->can('product.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\ImportProductsController::class, 'index']),
                                'Importar produtos',
                                ['icon' => '', 'active' => request()->segment(1) == 'import-products']
                            );
                        }
                        // ImportOpeningStockController::index
                        if (auth()->user()->can('product.opening_stock')) {
                            $sub->url(
                                action([\App\Http\Controllers\ImportOpeningStockController::class, 'index']),
                                'Importar estoque inicial',
                                ['icon' => '', 'active' => request()->segment(1) == 'import-opening-stock']
                            );
                        }
                        // Produto/Cadastros sem `?aba=`: abre na 1ª aba que o usuário vê.
                        if ($abasVisiveis) {
                            $sub->url(
                                action([\App\Http\Controllers\UnitController::class, 'index']),
                                'Cadastros de apoio',
                                ['icon' => '', 'active' => request()->segment(1) == 'units' && ! request()->filled('aba')]
                            );
                        }

                        // Os 6 itens antigos viram deep-link pra aba (só as abas que o usuário vê).
                        foreach ($abasVisiveis as [$aba, $rotulo]) {
                            $sub->url(
                                action([\App\Http\Controllers\UnitController::class, 'index']) . '?aba=' . $aba,
                                $rotulo,
                                ['icon' => '', 'active' => request()->segment(1) == 'units' && request()->input('aba') == $aba]
                            );
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M12 3l8 4.5v9l-8 4.5l-8 -4.5v-9l8 -4.5"></path>
                    <path d="M12 12l8 -4.5"></path>
                    <path d="M8.2 9.8l7.6 -4.6"></path>
                    <path d="M12 12v9"></path>
                    <path d="M12 12l-8 -4.5"></path>
                  </svg>', 'id' => 'tour_step5']
                )->order(20);
            }

            //Purchase dropdown
            // [W] 2026-12-21: com o módulo Compras no pacote da empresa (e compras.view), a entrada
            // "Compras" do módulo já leva a lista, Nova compra, pedidos, requisições e devoluções
            // (Modules/Compras DataController::abasDeCompras). O menu antigo sai inteiro para não dar
            // dois "Compras" na sidebar. A regra é a mesma do módulo (ComprasLiberado::pacoteAtivo):
            // `compras_module` mora no pacote, não em business.enabled_modules, por isso o gate
            // antigo nunca escondia nada.
            $compras_do_modulo = class_exists(\Modules\Compras\Http\Middleware\ComprasLiberado::class)
                && \Modules\Compras\Http\Middleware\ComprasLiberado::pacoteAtivo((int) session('user.business_id'))
                && auth()->user()->can('compras.view');
            if (! $compras_do_modulo && in_array('purchases', $enabled_modules) && (auth()->user()->can('purchase.view') || auth()->user()->can('purchase.create') || auth()->user()->can('purchase.update'))) {
                $menu->dropdown(
                    __('purchase.purchases'),
                    function ($sub) use ($common_settings, $enabled_modules) {
                        if (!empty($common_settings['enable_purchase_requisition']) && (auth()->user()->can('purchase_requisition.view_all') || auth()->user()->can('purchase_requisition.view_own'))) {
                            $sub->url(
                                action([\App\Http\Controllers\PurchaseRequisitionController::class, 'index']),
                                __('lang_v1.purchase_requisition'),
                                ['icon' => '', 'active' => request()->segment(1) == 'purchase-requisition']
                            );
                        }

                        if (!empty($common_settings['enable_purchase_order']) && (auth()->user()->can('purchase_order.view_all') || auth()->user()->can('purchase_order.view_own'))) {
                            $sub->url(
                                action([\App\Http\Controllers\PurchaseOrderController::class, 'index']),
                                __('lang_v1.purchase_order'),
                                ['icon' => '', 'active' => request()->segment(1) == 'purchase-order']
                            );
                        }
                        // "Lista de compras" → /purchases (tela Blade legacy).
                        // Wagner 2026-05-22 removeu este item achando que a entry canônica
                        // "Compras" → /compras (Modules/Compras DataController) já substituía —
                        // mas essa entry só aparece com `compras_module` ON. Pros businesses com
                        // a flag OFF (ex: ROTA LIVRE biz=4) isso apagou o ÚNICO caminho de menu
                        // pra consulta de compras (bug reportado 2026-06-17).
                        // Fix: re-exibe GATED — some só quando o módulo canônico está ON (mesmo
                        // gate `in_array(..., $enabled_modules)` usado nos outros dropdowns deste
                        // arquivo, espelha isModuleEnabled('compras_module') do DataController),
                        // então nunca dá 2 "Compras" no sidebar.
                        // R-COM-301 (SPEC Compras): flag controla VISIBILIDADE, não bloqueia /purchases.
                        if (! in_array('compras_module', $enabled_modules) && (auth()->user()->can('purchase.view') || auth()->user()->can('view_own_purchase'))) {
                            $sub->url(
                                action([\App\Http\Controllers\PurchaseController::class, 'index']),
                                __('purchase.list_purchase'),
                                ['icon' => '', 'active' => request()->segment(1) == 'purchases' && request()->segment(2) == null]
                            );
                        }
                        if (auth()->user()->can('purchase.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\PurchaseController::class, 'create']),
                                __('purchase.add_purchase'),
                                ['icon' => '', 'active' => request()->segment(1) == 'purchases' && request()->segment(2) == 'create']
                            );
                        }
                        if (auth()->user()->can('purchase.update')) {
                            $sub->url(
                                action([\App\Http\Controllers\PurchaseReturnController::class, 'index']),
                                __('lang_v1.list_purchase_return'),
                                ['icon' => '', 'active' => request()->segment(1) == 'purchase-return']
                            );
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M12 3v12"></path>
                    <path d="M16 11l-4 4l-4 -4"></path>
                    <path d="M3 12a9 9 0 0 0 18 0"></path>
                  </svg>', 'id' => 'tour_step6']
                )->order(25);
            }
            // Mesma guarda da rota /product-catalogue/catalogue-qr (lote 4, 2026-11-12).
            $catalogue_qr_visible = class_exists(\Modules\ProductCatalogue\Services\CatalogueQrService::class)
                && app(\Modules\ProductCatalogue\Services\CatalogueQrService::class)
                    ->authorizeAccess((int) session('user.business_id'), auth()->user());
            // WooCommerce: a guarda da rota /woocommerce (superadmin ou pacote woocommerce_module, pelo mesmo serviço do
            // módulo) e ao menos uma permissão de ação do módulo. Antes o item era fixo e levava a 403 (lote 1.4,
            // auditoria Woocommerce 2026-12-22). `can()` e não `hasAnyPermission()`: permissão não semeada não lança.
            $woocommerce_visible = class_exists(\Modules\Woocommerce\Services\WoocommerceAuthorizationService::class)
                && app(\Modules\Woocommerce\Services\WoocommerceAuthorizationService::class)
                    ->podeAcessarModulo((int) session('user.business_id'))
                && (auth()->user()->can('superadmin')
                    || collect(['woocommerce.syc_categories', 'woocommerce.sync_products', 'woocommerce.sync_orders',
                        'woocommerce.map_tax_rates', 'woocommerce.access_woocommerce_api_settings'])
                        ->contains(fn ($p) => auth()->user()->can($p)));
            //Sell dropdown
            if ($is_admin || auth()->user()->hasAnyPermission(['sell.view', 'sell.create', 'direct_sell.access', 'view_own_sell_only', 'view_commission_agent_sell', 'access_shipping', 'access_own_shipping', 'access_commission_agent_shipping', 'access_sell_return', 'direct_sell.view', 'direct_sell.update', 'access_own_sell_return'])) {
                $menu->dropdown(
                    __('sale.sale'),
                    function ($sub) use ($enabled_modules, $is_admin, $pos_settings) {
                        if (!empty($pos_settings['enable_sales_order']) && ($is_admin || auth()->user()->hasAnyPermission(['so.view_own', 'so.view_all', 'so.create']))) {
                            $sub->url(
                                action([\App\Http\Controllers\SalesOrderController::class, 'index']),
                                __('lang_v1.sales_order'),
                                ['icon' => '', 'active' => request()->segment(1) == 'sales-order']
                            );
                        }

                        if ($is_admin || auth()->user()->hasAnyPermission(['sell.view', 'sell.create', 'direct_sell.access', 'direct_sell.view', 'view_own_sell_only', 'view_commission_agent_sell', 'access_shipping', 'access_own_shipping', 'access_commission_agent_shipping'])) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'index']),
                                __('lang_v1.all_sales'),
                                ['icon' => '', 'active' => request()->segment(1) == 'sells' && request()->segment(2) == null]
                            );
                        }
                        if (in_array('add_sale', $enabled_modules) && auth()->user()->can('direct_sell.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'create']),
                                __('sale.add_sale'),
                                ['icon' => '', 'active' => request()->segment(1) == 'sells' && request()->segment(2) == 'create' && empty(request()->get('status'))]
                            );
                        }
                        // Venda V3 — só aparece onde ela grava (flag useV3SellsGravar, ligada nas
                        // 101 empresas por [W] em 2026-11-19). Permissão espelha a guarda da rota
                        // (SellsV3Controller@create: superadmin ou sell.create). Flag desligada
                        // no GrowthBook tira o item do menu junto com a gravação.
                        if ((auth()->user()->can('superadmin') || auth()->user()->can('sell.create'))
                            && app(\App\Services\FeatureFlagService::class)->isOn(\App\Http\Controllers\SellsV3Controller::FLAG_GRAVAR, ['business_id' => (int) session('user.business_id')])) {
                            $sub->url(
                                route('sells.create-v3'),
                                'Nova venda (V3)',
                                ['icon' => '', 'active' => request()->segment(1) == 'sells' && request()->segment(2) == 'create-v3']
                            );
                        }
                        if (auth()->user()->can('sell.create')) {
                            if (in_array('pos_sale', $enabled_modules)) {
                                if (auth()->user()->can('sell.view')) {
                                    $sub->url(
                                        action([\App\Http\Controllers\SellPosController::class, 'index']),
                                        __('sale.list_pos'),
                                        ['icon' => '', 'active' => request()->segment(1) == 'pos' && request()->segment(2) == null]
                                    );
                                }

                                $sub->url(
                                    action([\App\Http\Controllers\SellPosController::class, 'create']),
                                    __('sale.pos_sale'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'pos' && request()->segment(2) == 'create']
                                );
                            }
                        }

                        if (in_array('add_sale', $enabled_modules) && auth()->user()->can('direct_sell.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'create'], ['status' => 'draft']),
                                __('lang_v1.add_draft'),
                                ['icon' => '', 'active' => request()->get('status') == 'draft']
                            );
                        }
                        if (in_array('add_sale', $enabled_modules) && ($is_admin || auth()->user()->hasAnyPermission(['draft.view_all', 'draft.view_own']))) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'getDrafts']),
                                __('lang_v1.list_drafts'),
                                ['icon' => '', 'active' => request()->segment(1) == 'sells' && request()->segment(2) == 'drafts']
                            );
                        }
                        if (in_array('add_sale', $enabled_modules) && auth()->user()->can('direct_sell.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'create'], ['status' => 'quotation']),
                                __('lang_v1.add_quotation'),
                                ['icon' => '', 'active' => request()->get('status') == 'quotation']
                            );
                        }
                        if (in_array('add_sale', $enabled_modules) && ($is_admin || auth()->user()->hasAnyPermission(['quotation.view_all', 'quotation.view_own']))) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'getQuotations']),
                                __('lang_v1.list_quotations'),
                                ['icon' => '', 'active' => request()->segment(1) == 'sells' && request()->segment(2) == 'quotations']
                            );
                        }

                        if (auth()->user()->can('access_sell_return') || auth()->user()->can('access_own_sell_return')) {
                            // ADR 0465, onda 1 passo 4: a lista é a das ocorrências (/vendas/devolucoes),
                            // aberta sem recarregar (prefixo em LegacyMenuAdapter::isInertiaRoute).
                            $sub->url(
                                route('vendas.devolucoes.index'),
                                __('lang_v1.list_sell_return'),
                                ['icon' => '', 'active' => (request()->segment(1) == 'vendas' && request()->segment(2) == 'devolucoes')
                                    || request()->segment(1) == 'sell-return']
                            );
                        }

                        // Onda 8 do roteiro Devolução V3.2: Vendas › Consignações (remessa ao revendedor e
                        // acerto), só com a consignação ligada para a empresa (Regras da loja ou servidor).
                        if (auth()->user()->can('sell.view')
                            && \App\Domain\Devolucao\Services\ConsignacaoDaVenda::ligadaPara((int) request()->session()->get('user.business_id'))) {
                            $sub->url(
                                route('vendas.consignacoes.index'),
                                'Consignações',
                                ['icon' => '', 'active' => request()->segment(1) == 'vendas' && request()->segment(2) == 'consignacoes']
                            );
                        }
                        // Condicional da loja (UC-VLOJ-100): só com a chave `condicional` da empresa.
                        if (auth()->user()->can('sell.view')
                            && app(\App\Services\Loja\Condicional::class)->ligada((int) request()->session()->get('user.business_id'))) {
                            $sub->url(
                                route('vendas.condicionais.index'),
                                'Condicionais',
                                ['icon' => '', 'active' => request()->segment(1) == 'vendas' && request()->segment(2) == 'condicionais']
                            );
                        }

                        if ($is_admin || auth()->user()->hasAnyPermission(['access_shipping', 'access_own_shipping', 'access_commission_agent_shipping'])) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'shipments']),
                                __('lang_v1.shipments'),
                                ['icon' => '', 'active' => request()->segment(1) == 'shipments']
                            );
                        }

                        // D1 [W] 2026-10-02: quem só VÊ também acha a tela no menu.
                        if (auth()->user()->can('discount.view') || auth()->user()->can('discount.manage')) {
                            $sub->url(
                                action([\App\Http\Controllers\DiscountController::class, 'index']),
                                __('lang_v1.discounts'),
                                ['icon' => '', 'active' => request()->segment(1) == 'discount']
                            );
                        }
                        // UC-VLOJ-200 a 239 — telas da loja: só com a chave da empresa ligada e a permissão da tela.
                        foreach (app(\App\Services\Loja\MenuDaLoja::class)->itens(auth()->user()) as $item) {
                            $sub->url($item['url'], $item['nome'], ['icon' => '', 'active' => request()->is(ltrim($item['url'], '/').'*')]);
                        }
                        if (in_array('subscription', $enabled_modules) && auth()->user()->can('direct_sell.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\SellPosController::class, 'listSubscriptions']),
                                __('lang_v1.subscriptions'),
                                ['icon' => '', 'active' => request()->segment(1) == 'subscriptions']
                            );
                        }

                        if (auth()->user()->can('sell.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\ImportSalesController::class, 'index']),
                                __('lang_v1.import_sales'),
                                ['icon' => '', 'active' => request()->segment(1) == 'import-sales']
                            );
                        }
                    },
                    [
                        'icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M12 15v-12"></path>
                    <path d="M16 7l-4 -4l-4 4"></path>
                    <path d="M3 12a9 9 0 0 0 18 0"></path>
                  </svg>',
                        'id' => 'tour_step7',
                        // Wagner 2026-05-26: ghosts canon ADR 0180 — canais de venda
                        // (Catálogo QR + WooCommerce) viraram ghosts do hub Vendas.
                        // Antes eram entries top-level no grupo COMERCIAL (orders
                        // 88 + 95). Movidos pra cá pra reduzir poluição visual da
                        // sidebar; acessíveis via PageHeader overflow [...] da
                        // tela /sells. Companion: Modules/ProductCatalogue +
                        // Modules/Woocommerce DataController.modifyAdminMenu
                        // viraram NO-OP nesta mesma onda.
                        'group'  => 'comercial',
                        // Catálogo QR só aparece para quem a rota deixa entrar: a guarda é a
                        // mesma do controller (CatalogueQrService::authorizeAccess — pacote
                        // productcatalogue_module + product.view). Antes o item aparecia para
                        // todo mundo do hub Vendas e levava a 403 (lote 4, 2026-11-12).
                        'ghosts' => array_values(array_filter([
                            $catalogue_qr_visible
                                ? ['key' => 'catalogue-qr', 'label' => 'Catálogo QR', 'href' => '/product-catalogue/catalogue-qr']
                                : null,
                            $woocommerce_visible
                                ? ['key' => 'woocommerce',  'label' => 'WooCommerce', 'href' => '/woocommerce']
                                : null,
                        ])),
                    ]
                )->order(30);
            }

            //Stock transfer dropdown
            if (in_array('stock_transfers', $enabled_modules) && (auth()->user()->can('purchase.view') || auth()->user()->can('purchase.create') || auth()->user()->can('view_own_purchase'))) {
                $menu->dropdown(
                    __('lang_v1.stock_transfers'),
                    function ($sub) {
                        if (auth()->user()->can('purchase.view') || auth()->user()->can('view_own_purchase')) {
                            $sub->url(
                                action([\App\Http\Controllers\StockTransferController::class, 'index']),
                                __('lang_v1.list_stock_transfers'),
                                ['icon' => '', 'active' => request()->segment(1) == 'stock-transfers' && request()->segment(2) == null]
                            );
                        }
                        if (auth()->user()->can('purchase.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\StockTransferController::class, 'create']),
                                __('lang_v1.add_stock_transfer'),
                                ['icon' => '', 'active' => request()->segment(1) == 'stock-transfers' && request()->segment(2) == 'create']
                            );
                            // UC-VLOJ-169 e 178: só com as chaves `remanejamento` e `minimo_maximo` da empresa.
                            $regras_da_loja = app(\App\Services\Loja\RegrasDaLoja::class);
                            $empresa_da_loja = (int) request()->session()->get('user.business_id');
                            if ($regras_da_loja->ligada($empresa_da_loja, 'remanejamento')) {
                                $sub->url('/loja/colecao?aba=remanejar', 'Remanejar entre lojas',
                                    ['icon' => '', 'active' => request()->segment(1) == 'loja' && request()->segment(2) == 'colecao']);
                            }
                            if ($regras_da_loja->ligada($empresa_da_loja, 'minimo_maximo')) {
                                $sub->url('/loja/minimo-maximo', 'Mínimo e máximo por loja',
                                    ['icon' => '', 'active' => request()->segment(1) == 'loja' && request()->segment(2) == 'minimo-maximo']);
                            }
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M7 17m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0"></path>
                    <path d="M17 17m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0"></path>
                    <path d="M5 17h-2v-4m-1 -8h11v12m-4 0h6m4 0h2v-6h-8m0 -5h5l3 5"></path>
                    <path d="M3 9l4 0"></path>
                  </svg>']
                )->order(35);
            }

            //stock adjustment dropdown
            if (in_array('stock_adjustment', $enabled_modules) && (auth()->user()->can('purchase.view') || auth()->user()->can('purchase.create') || auth()->user()->can('view_own_purchase')
                // US-ESTOQUE-080: quem só fecha o mês também precisa achar a tela.
                || (auth()->user()->canAny(['estoque.fechar_mes', 'estoque.reabrir_mes']) && app(\App\Services\Suprimentos\RegrasDeSuprimentos::class)->ligada((int) session('user.business_id'), 'fechar_o_mes')))) {
                $menu->dropdown(
                    __('stock_adjustment.stock_adjustment'),
                    function ($sub) {
                        if (auth()->user()->can('purchase.view')  || auth()->user()->can('view_own_purchase')) {
                            $sub->url(
                                action([\App\Http\Controllers\StockAdjustmentController::class, 'index']),
                                __('stock_adjustment.list'),
                                ['icon' => '', 'active' => request()->segment(1) == 'stock-adjustments' && request()->segment(2) == null]
                            );
                        }
                        if (auth()->user()->can('purchase.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\StockAdjustmentController::class, 'create']),
                                __('stock_adjustment.add'),
                                ['icon' => '', 'active' => request()->segment(1) == 'stock-adjustments' && request()->segment(2) == 'create']
                            );
                        }
                        // US-ESTOQUE-012: cada grupo aparece com o primeiro controle que a empresa liga.
                        foreach (app(\App\Services\Suprimentos\Painel\Catalogo::class)->menu((int) session('user.business_id'), auth()->user(), 'estoque') as $grupo => $titulo) {
                            $sub->url('/suprimentos/'.$grupo, $titulo, ['icon' => '', 'active' => request()->segment(1) == 'suprimentos' && request()->segment(2) == $grupo]);
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M12 6m-8 0a8 3 0 1 0 16 0a8 3 0 1 0 -16 0"></path>
                    <path d="M4 6v6a8 3 0 0 0 16 0v-6"></path>
                    <path d="M4 12v6a8 3 0 0 0 16 0v-6"></path>
                  </svg>']
                )->order(40);
            }

            // Contagem de estoque (UC-VLOJ-116): só com a chave da empresa e para quem conta ou aprova.
            if (auth()->user()->canAny(['estoque.contar', 'estoque.aprovar_contagem'])
                && app(\App\Services\Estoque\ContagemDaLoja::class)->ligada((int) request()->session()->get('user.business_id'))) {
                $menu->url(
                    route('estoque.contagens.index'),
                    'Contagem de estoque',
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 7v-1a2 2 0 0 1 2 -2h2"></path>
                    <path d="M4 17v1a2 2 0 0 0 2 2h2"></path>
                    <path d="M16 4h2a2 2 0 0 1 2 2v1"></path>
                    <path d="M16 20h2a2 2 0 0 0 2 -2v-1"></path>
                    <path d="M7 8v8"></path><path d="M12 8v8"></path><path d="M17 8v8"></path>
                  </svg>', 'active' => request()->segment(1) == 'estoque' && request()->segment(2) == 'contagens']
                )->order(41);
            }

            //Expense dropdown
            // Visibilidade per-business via $enabled_modules (vem do package
            // subscription do business) + permission Spatie. NUNCA hardcode biz=N.
            // Wagner 2026-05-20 Fase 1: escondido quando Modules/Financeiro habilitado
            // (substituído por Contas a Pagar + Visão Unificada + Categorias do Financeiro).
            if (in_array('expenses', $enabled_modules) && (auth()->user()->can('all_expense.access') || auth()->user()->can('view_own_expense')) && ! $financeiro_enabled) {
                $menu->dropdown(
                    __('expense.expenses'),
                    function ($sub) {
                        $sub->url(
                            action([\App\Http\Controllers\ExpenseController::class, 'index']),
                            __('lang_v1.list_expenses'),
                            ['icon' => '', 'active' => request()->segment(1) == 'expenses' && request()->segment(2) == null]
                        );

                        if (auth()->user()->can('expense.add')) {
                            $sub->url(
                                action([\App\Http\Controllers\ExpenseController::class, 'create']),
                                __('expense.add_expense'),
                                ['icon' => '', 'active' => request()->segment(1) == 'expenses' && request()->segment(2) == 'create']
                            );
                        }

                        if (auth()->user()->can('expense.add') || auth()->user()->can('expense.edit')) {
                            $sub->url(
                                action([\App\Http\Controllers\ExpenseCategoryController::class, 'index']),
                                __('expense.expense_categories'),
                                ['icon' => '', 'active' => request()->segment(1) == 'expense-categories']
                            );
                        }
                    },
                    ['icon' => ' <svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M5 21v-16a2 2 0 0 1 2 -2h10a2 2 0 0 1 2 2v16l-3 -2l-2 2l-2 -2l-2 2l-2 -2l-3 2"></path>
                    <path d="M14.8 8a2 2 0 0 0 -1.8 -1h-2a2 2 0 1 0 0 4h2a2 2 0 1 1 0 4h-2a2 2 0 0 1 -1.8 -1"></path>
                    <path d="M12 6v10"></path>
                  </svg>']
                )->order(45);
            }
            //Accounts dropdown
            // Wagner 2026-05-20 Fase 1: escondido quando Modules/Financeiro habilitado
            // (substituído por Contas Bancárias + Fluxo de Caixa + DRE do Financeiro).
            if (auth()->user()->can('account.access') && in_array('account', $enabled_modules) && ! $financeiro_enabled) {
                $menu->dropdown(
                    __('lang_v1.payment_accounts'),
                    function ($sub) {
                        $sub->url(
                            action([\App\Http\Controllers\AccountController::class, 'index']),
                            __('account.list_accounts'),
                            ['icon' => '', 'active' => request()->segment(1) == 'account' && request()->segment(2) == 'account']
                        );
                        $sub->url(
                            action([\App\Http\Controllers\AccountReportsController::class, 'balanceSheet']),
                            __('account.balance_sheet'),
                            ['icon' => '', 'active' => request()->segment(1) == 'account' && request()->segment(2) == 'balance-sheet']
                        );
                        $sub->url(
                            action([\App\Http\Controllers\AccountReportsController::class, 'trialBalance']),
                            __('account.trial_balance'),
                            ['icon' => '', 'active' => request()->segment(1) == 'account' && request()->segment(2) == 'trial-balance']
                        );
                        $sub->url(
                            action([\App\Http\Controllers\AccountController::class, 'cashFlow']),
                            __('lang_v1.cash_flow'),
                            ['icon' => '', 'active' => request()->segment(1) == 'account' && request()->segment(2) == 'cash-flow']
                        );
                        $sub->url(
                            action([\App\Http\Controllers\AccountReportsController::class, 'paymentAccountReport']),
                            __('account.payment_account_report'),
                            ['icon' => '', 'active' => request()->segment(1) == 'account' && request()->segment(2) == 'payment-account-report']
                        );
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M3 5m0 3a3 3 0 0 1 3 -3h12a3 3 0 0 1 3 3v8a3 3 0 0 1 -3 3h-12a3 3 0 0 1 -3 -3z"></path>
                    <path d="M3 10l18 0"></path>
                    <path d="M7 15l.01 0"></path>
                    <path d="M11 15l2 0"></path>
                  </svg>']
                )->order(50);
            }

            //Reports dropdown
            if (auth()->user()->can('purchase_n_sell_report.view') || auth()->user()->can('contacts_report.view')
                || auth()->user()->can('stock_report.view') || auth()->user()->can('tax_report.view')
                || auth()->user()->can('trending_product_report.view') || auth()->user()->can('sales_representative.view') || auth()->user()->can('register_report.view')
                || auth()->user()->can('expense_report.view')) {
                $menu->dropdown(
                    __('report.reports'),
                    function ($sub) use ($enabled_modules, $is_admin) {
                        // UC-VLOJ-163: só com a chave `colecao` da empresa.
                        if (auth()->user()->can('stock_report.view')
                            && app(\App\Services\Loja\ColecaoDaPeca::class)->ligada((int) request()->session()->get('user.business_id'))) {
                            $sub->url('/loja/colecao', 'Desempenho da coleção',
                                ['icon' => '', 'active' => request()->segment(1) == 'loja' && request()->segment(2) == 'colecao']);
                        }
                        if (auth()->user()->can('profit_loss_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getProfitLoss']),
                                __('report.profit_loss'),
                                ['icon' => '', 'active' => request()->segment(2) == 'profit-loss']
                            );
                        }
                        if (config('constants.show_report_606') == true) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'purchaseReport']),
                                'Report 606 (' . __('lang_v1.purchase') . ')',
                                ['icon' => '', 'active' => request()->segment(2) == 'purchase-report']
                            );
                        }
                        if (config('constants.show_report_607') == true) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'saleReport']),
                                'Report 607 (' . __('business.sale') . ')',
                                ['icon' => '', 'active' => request()->segment(2) == 'sale-report']
                            );
                        }
                        if ((in_array('purchases', $enabled_modules) || in_array('add_sale', $enabled_modules) || in_array('pos_sale', $enabled_modules)) && auth()->user()->can('purchase_n_sell_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getPurchaseSell']),
                                __('report.purchase_sell_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'purchase-sell']
                            );
                        }

                        if (auth()->user()->can('tax_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getTaxReport']),
                                __('report.tax_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'tax-report']
                            );
                        }
                        if (auth()->user()->can('contacts_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getCustomerSuppliers']),
                                __('report.contacts'),
                                ['icon' => '', 'active' => request()->segment(2) == 'customer-supplier']
                            );
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getCustomerGroup']),
                                __('lang_v1.customer_groups_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'customer-group']
                            );
                        }
                        if (auth()->user()->can('stock_report.view')) {
                            // US-ESTOQUE-011: só na empresa que ligou as consultas.
                            if (app(\App\Services\Suprimentos\RegrasDeSuprimentos::class)->ligada((int) session('user.business_id'), 'consultas_de_estoque')) {
                                $sub->url('/estoque/consultas', 'Consultas de estoque', ['icon' => '', 'active' => request()->segment(1) == 'estoque' && request()->segment(2) == 'consultas']);
                            }
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getStockReport']),
                                __('report.stock_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'stock-report']
                            );
                            if (session('business.enable_product_expiry') == 1) {
                                $sub->url(
                                    action([\App\Http\Controllers\ReportController::class, 'getStockExpiryReport']),
                                    __('report.stock_expiry_report'),
                                    ['icon' => '', 'active' => request()->segment(2) == 'stock-expiry']
                                );
                            }
                            if (session('business.enable_lot_number') == 1) {
                                $sub->url(
                                    action([\App\Http\Controllers\ReportController::class, 'getLotReport']),
                                    __('lang_v1.lot_report'),
                                    ['icon' => '', 'active' => request()->segment(2) == 'lot-report']
                                );
                            }

                            if (in_array('stock_adjustment', $enabled_modules)) {
                                $sub->url(
                                    action([\App\Http\Controllers\ReportController::class, 'getStockAdjustmentReport']),
                                    __('report.stock_adjustment_report'),
                                    ['icon' => '', 'active' => request()->segment(2) == 'stock-adjustment-report']
                                );
                            }
                        }

                        if (auth()->user()->can('trending_product_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getTrendingProducts']),
                                __('report.trending_products'),
                                ['icon' => '', 'active' => request()->segment(2) == 'trending-products']
                            );
                        }

                        if (auth()->user()->can('purchase_n_sell_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'itemsReport']),
                                __('lang_v1.items_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'items-report']
                            );

                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getproductPurchaseReport']),
                                __('lang_v1.product_purchase_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'product-purchase-report']
                            );

                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getproductSellReport']),
                                __('lang_v1.product_sell_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'product-sell-report']
                            );

                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'purchasePaymentReport']),
                                __('lang_v1.purchase_payment_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'purchase-payment-report']
                            );

                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'sellPaymentReport']),
                                __('lang_v1.sell_payment_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'sell-payment-report']
                            );
                        }
                        if (in_array('expenses', $enabled_modules) && auth()->user()->can('expense_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getExpenseReport']),
                                __('report.expense_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'expense-report']
                            );
                        }
                        if (auth()->user()->can('register_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getRegisterReport']),
                                __('report.register_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'register-report']
                            );
                        }
                        if (auth()->user()->can('sales_representative.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getSalesRepresentativeReport']),
                                __('report.sales_representative'),
                                ['icon' => '', 'active' => request()->segment(2) == 'sales-representative-report']
                            );
                        }
                        if (auth()->user()->can('purchase_n_sell_report.view') && in_array('tables', $enabled_modules)) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getTableReport']),
                                __('restaurant.table_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'table-report']
                            );
                        }

                        if (auth()->user()->can('tax_report.view') && !empty(config('constants.enable_gst_report_india'))) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'gstSalesReport']),
                                __('lang_v1.gst_sales_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'gst-sales-report']
                            );

                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'gstPurchaseReport']),
                                __('lang_v1.gst_purchase_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'gst-purchase-report']
                            );
                        }

                        if (auth()->user()->can('sales_representative.view') && in_array('service_staff', $enabled_modules)) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getServiceStaffReport']),
                                __('restaurant.service_staff_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'service-staff-report']
                            );
                        }

                        if ($is_admin) {
                            // Modules/Auditoria (ADR 0127 §F3) sobrescreveu /reports/activity-log
                            // com redirect 301 → /auditoria. Quando módulo habilitado, apontamos
                            // direto pra `auditoria.index`; senão, fallback pra rota legacy.
                            $sub->url(
                                \Route::has('auditoria.index')
                                    ? route('auditoria.index')
                                    : url('/reports/activity-log'),
                                __('lang_v1.activity_log'),
                                ['icon' => '', 'active' => in_array(request()->segment(1), ['auditoria']) || request()->segment(2) == 'activity-log']
                            );
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M8 5h-2a2 2 0 0 0 -2 2v12a2 2 0 0 0 2 2h5.697"></path>
                    <path d="M18 14v4h4"></path>
                    <path d="M18 11v-4a2 2 0 0 0 -2 -2h-2"></path>
                    <path d="M8 3m0 2a2 2 0 0 1 2 -2h2a2 2 0 0 1 2 2v0a2 2 0 0 1 -2 2h-2a2 2 0 0 1 -2 -2z"></path>
                    <path d="M18 18m-4 0a4 4 0 1 0 8 0a4 4 0 1 0 -8 0"></path>
                    <path d="M8 11h4"></path>
                    <path d="M8 15h3"></path>
                  </svg>', 'id' => 'tour_step8']
                )->order(55);
            }

            //Backup menu
            if (auth()->user()->can('backup')) {
                $menu->url(action([\App\Http\Controllers\BackUpController::class, 'index']), __('lang_v1.backup'), ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                <path d="M12 18.004h-5.343c-2.572 -.004 -4.657 -2.011 -4.657 -4.487c0 -2.475 2.085 -4.482 4.657 -4.482c.393 -1.762 1.794 -3.2 3.675 -3.773c1.88 -.572 3.956 -.193 5.444 1c1.488 1.19 2.162 3.007 1.77 4.769h.99c1.38 0 2.57 .811 3.128 1.986"></path>
                <path d="M19 22v-6"></path>
                <path d="M22 19l-3 -3l-3 3"></path>
              </svg>', 'active' => request()->segment(1) == 'backup'])->order(4); // logo apos Modulos (order=3)
            }

            //Modules menu
            if (auth()->user()->can('manage_modules')) {
                $menu->url(route('modules.index'), __('lang_v1.modules'), ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
              <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
              <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
              <path d="M12 4l-8 4l8 4l8 -4l-8 -4"></path>
              <path d="M4 12l8 4l8 -4"></path>
              <path d="M4 16l8 4l8 -4"></path>
            </svg>', 'active' => request()->segment(1) == 'modulos'])->order(3); // junto com Officeimpresso (order=2), perto do Superadmin
            }

            // Reservas, Cozinha e Pedidos moram no Modules/Restaurante (ADR 0503): o menu vem do
            // DataController do módulo, atrás do pacote restaurante_module.

            //Settings Dropdown
            if (auth()->user()->can('business_settings.access') ||
                auth()->user()->can('barcode_settings.access') ||
                auth()->user()->can('invoice_settings.access') ||
                auth()->user()->can('tax_rate.view') ||
                auth()->user()->can('tax_rate.create') ||
                // sistema/playbook/11 — o filho "Impressoras" (abaixo) é gateado por `access_printers`,
                // mas a condição do grupo não listava a permissão: quem só tinha ela não via o grupo
                // nem as abas do ConfiguracoesSubNav (que derivam deste dropdown). Limite do UC-IMPR-05.
                auth()->user()->can('access_printers') ||
                // US-GOV-059 classe D: drift de namespace. O modulo Superadmin declara
                // `superadmin.access_package_subscriptions` (DataController) e gateia o
                // SubscriptionController com esse nome; o sidebar do core ficou com o
                // nome sem prefixo, que nao existe em lugar nenhum.
                auth()->user()->can('superadmin.access_package_subscriptions') ||
                // P7 — "Modelos de notificação" saiu de item solto pra dentro deste grupo.
                // A permissão entra AQUI também, senão quem tem só `send_notification` (e
                // nenhuma das de configuração) perderia o acesso ao item — o dropdown
                // inteiro não renderizaria. O patch original não previa isso.
                auth()->user()->can('send_notification')) {
                $menu->dropdown(
                    __('business.settings'),
                    function ($sub) use ($enabled_modules) {
                        if (auth()->user()->can('business_settings.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\BusinessController::class, 'getBusinessSettings']),
                                __('business.business_settings'),
                                ['icon' => '', 'active' => request()->segment(1) == 'business', 'id' => 'tour_step2']
                            );
                            $sub->url(
                                action([\App\Http\Controllers\BusinessLocationController::class, 'index']),
                                __('business.business_locations'),
                                ['icon' => '', 'active' => request()->segment(1) == 'business-location']
                            );
                        }
                        if (auth()->user()->can('invoice_settings.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\InvoiceSchemeController::class, 'index']),
                                __('invoice.invoice_settings'),
                                ['icon' => '', 'active' => in_array(request()->segment(1), ['invoice-schemes', 'invoice-layouts'])]
                            );
                        }
                        if (auth()->user()->can('barcode_settings.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\BarcodeController::class, 'index']),
                                __('barcode.barcode_settings'),
                                ['icon' => '', 'active' => request()->segment(1) == 'barcodes']
                            );
                        }
                        // P7 — o item vive no grupo de configurações, junto de Preferências
                        // e Backup, como no protótipo. Uma lei só de navegação.
                        if (auth()->user()->can('send_notification')) {
                            $sub->url(
                                action([\App\Http\Controllers\NotificationTemplateController::class, 'index']),
                                __('lang_v1.notification_templates'),
                                ['icon' => '', 'active' => request()->segment(1) == 'notification-templates']
                            );
                        }
                        if (auth()->user()->can('access_printers')) {
                            $sub->url(
                                action([\App\Http\Controllers\PrinterController::class, 'index']),
                                __('printer.receipt_printers'),
                                ['icon' => '', 'active' => request()->segment(1) == 'printers']
                            );
                        }

                        if (auth()->user()->can('tax_rate.view') || auth()->user()->can('tax_rate.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\TaxRateController::class, 'index']),
                                __('tax_rate.tax_rates'),
                                ['icon' => '', 'active' => request()->segment(1) == 'tax-rates']
                            );
                        }

                        // Mesas e Modificadores: menu do Modules/Restaurante (ADR 0503).

                        if (in_array('types_of_service', $enabled_modules) && auth()->user()->can('access_types_of_service')) {
                            $sub->url(
                                action([\App\Http\Controllers\TypesOfServiceController::class, 'index']),
                                __('lang_v1.types_of_service'),
                                ['icon' => '', 'active' => request()->segment(1) == 'types-of-service']
                            );
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M10.325 4.317c.426 -1.756 2.924 -1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543 -.94 3.31 .826 2.37 2.37a1.724 1.724 0 0 0 1.065 2.572c1.756 .426 1.756 2.924 0 3.35a1.724 1.724 0 0 0 -1.066 2.573c.94 1.543 -.826 3.31 -2.37 2.37a1.724 1.724 0 0 0 -2.572 1.065c-.426 1.756 -2.924 1.756 -3.35 0a1.724 1.724 0 0 0 -2.573 -1.066c-1.543 .94 -3.31 -.826 -2.37 -2.37a1.724 1.724 0 0 0 -1.065 -2.572c-1.756 -.426 -1.756 -2.924 0 -3.35a1.724 1.724 0 0 0 1.066 -2.573c-.94 -1.543 .826 -3.31 2.37 -2.37c1 .608 2.296 .07 2.572 -1.065z"></path>
                    <path d="M9 12a3 3 0 1 0 6 0a3 3 0 0 0 -6 0"></path>
                  </svg>', 'id' => 'tour_step3']
                )->order(85);
            }

            // Modo Suporte (ADR 0305/0309): [W] 2026-12-21 "não quero suporte" — o item saiu da
            // sidebar. A tela segue em /suporte/empresas (rota `suporte.empresas`, mesmo gate
            // SupportAccessService::isSupportAgent no controller), aberta pela ficha do cliente em
            // /superadmin/business. O item "Plataforma" também saiu ([W] 2026-12-22): os números dele
            // estão na Visão geral do Super Admin, e as telas, nas abas do módulo.

            // Gestão — as funções que a empresa ligou (App\Services\Gestao\FuncoesDaGestao). Sem nenhuma
            // ligada, só quem configura a empresa vê o item, para poder ligar. Cada tela confere a permissão.
            $gestao = app(\App\Services\Gestao\FuncoesDaGestao::class)->todas((int) session('user.business_id'));
            $abasGestao = array_values(array_filter([
                $gestao['painel'] ? ['key' => 'painel', 'label' => 'Painel', 'href' => '/gestao/painel'] : null,
                $gestao['metas'] ? ['key' => 'metas', 'label' => 'Metas', 'href' => '/gestao/metas'] : null,
                $gestao['comissao'] ? ['key' => 'comissao', 'label' => 'Comissão', 'href' => '/gestao/comissao'] : null,
                $gestao['pessoas'] ? ['key' => 'pessoas', 'label' => 'Pessoas', 'href' => '/gestao/pessoas'] : null,
                $gestao['folha'] && auth()->user()->can('essentials.view_all_payroll') ? ['key' => 'folha', 'label' => 'Resumo para o contador', 'href' => '/gestao/folha'] : null,
                $gestao['lucro_cliente'] && auth()->user()->can('profit_loss_report.view') ? ['key' => 'lucro', 'label' => 'Lucro por cliente', 'href' => '/gestao/lucro-por-cliente'] : null,
                $gestao['lucro_cliente'] ? ['key' => 'horas', 'label' => 'Horas por cliente', 'href' => '/gestao/horas'] : null,
                auth()->user()->can('business_settings.access') ? ['key' => 'funcoes', 'label' => 'Funções', 'href' => '/gestao/funcoes'] : null,
            ]));
            if ($abasGestao !== []) {
                $menu->url($abasGestao[0]['href'], 'Gestão', [
                    'icon' => 'fa fas fa-chart-line',
                    'active' => request()->segment(1) == 'gestao',
                    'group' => 'pessoas',
                    'ghosts' => $abasGestao,
                ])->order(86);
            }

            // Sistema › Fluxos e regras (ADR 0435) — modelos de fluxo por porte × atividade.
            // Permissão própria (migration 2026_10_16_150000); grupo SISTEMA declarado,
            // como no protótipo prototipo-ui/cowork/Wagner/fluxos-page.jsx.
            if (auth()->user()->can('fluxos.ver')) {
                $menu->url(
                    route('fluxos.index'),
                    __('Fluxos e regras'),
                    [
                        'icon'   => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M3 19a2 2 0 1 0 4 0a2 2 0 0 0 -4 0"></path>
                    <path d="M19 7a2 2 0 1 0 0 -4a2 2 0 0 0 0 4z"></path>
                    <path d="M11 19h5.5a3.5 3.5 0 0 0 0 -7h-8a3.5 3.5 0 0 1 0 -7h4.5"></path>
                  </svg>',
                        'active' => request()->segment(1) == 'fluxos',
                        'group'  => 'sistema',
                    ]
                )->order(88);
            }
        });

        //Add menus from modules
        $moduleUtil = new ModuleUtil;
        $moduleUtil->getModuleData('modifyAdminMenu');

        // Agrupamento visual (RH · FISCAL · IA & PRODUTIVIDADE) acontece no
        // frontend via SIDEBAR_GROUPS lookup table em
        // resources/js/Components/cockpit/Sidebar.tsx — padrão Financeiro/Estoque.
        // Cada DataController publica o próprio item; ordem PHP é só fallback.

        return $next($request);
    }
}
