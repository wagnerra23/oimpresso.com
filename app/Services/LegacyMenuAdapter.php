<?php

namespace App\Services;

use App\Utils\ModuleUtil;
use Menu;
use App\Services\Menu\MenuItem as NwidartItem;
use Throwable;

/**
 * Adapta a árvore de menu do UltimatePOS (nwidart/laravel-menus) para o shape
 * esperado pelo React AppShell.
 *
 * COMO FUNCIONA o sistema legado do UltimatePOS:
 *  1. O middleware `AdminSidebarMenu` (app/Http/Middleware/AdminSidebarMenu.php)
 *     cria a instância 'admin-sidebar-menu' via `Menu::create(...)` e popula o
 *     menu CORE (Home, POS, Vendas, Produtos, Contatos, Relatórios, Config).
 *  2. Depois chama `ModuleUtil::getModuleData('modifyAdminMenu')` que itera
 *     TODOS os módulos instalados em `Modules/` e invoca
 *     `Modules\<Nome>\Http\Controllers\DataController::modifyAdminMenu()`.
 *  3. Cada módulo instalado chama `Menu::modify('admin-sidebar-menu', ...)` e
 *     adiciona seus itens (URL, ícone SVG inline, order).
 *  4. No blade, `Menu::render('admin-sidebar-menu')` transforma em HTML.
 *
 * ESTE ADAPTER faz o passo "5": lê a instância já construída e converte para
 * JSON consumível pelo React. Chamar SEMPRE após middleware AdminSidebarMenu
 * ter rodado — ou seja, dentro de share() do HandleInertiaRequests (lazy),
 * pois lá o middleware stack já executou.
 *
 * Conversão de ícones: o legado usa SVG inline em string. Como React/Lucide
 * trabalha com nomes, mapeamos por heurística (palavra-chave no título/URL)
 * para o Lucide icon mais próximo. Fallback: 'Circle' (neutro).
 */
class LegacyMenuAdapter
{
    /** @var array<string, bool> pessoa e permissão => pode, só enquanto este objeto vive (um pedido) */
    private array $pode = [];

    /**
     * Mapa de palavras-chave (título ou URL) → ícone Lucide.
     * Ordem importa: primeira correspondência ganha.
     */
    protected array $iconMap = [
        'home'           => 'Home',
        'dashboard'      => 'LayoutDashboard',
        'pos'            => 'ShoppingCart',
        'venda'          => 'ReceiptText',
        'sell'           => 'ReceiptText',
        'purchase'       => 'ShoppingBag',
        'compra'         => 'ShoppingBag',
        'product'        => 'Package',
        'produto'        => 'Package',
        'estoque'        => 'Warehouse',
        'stock'          => 'Warehouse',
        'categoria'      => 'FolderTree',
        'categor'        => 'FolderTree',
        'cliente'        => 'Users',
        'fornecedor'     => 'Factory',
        'contact'        => 'Users',
        'report'         => 'BarChart3',
        'relatór'        => 'BarChart3',
        'relatório'      => 'BarChart3',
        'financ'         => 'TrendingUp',
        'pagamento'      => 'CreditCard',
        'payment'        => 'CreditCard',
        'caixa'          => 'Coins',
        'cash'           => 'Coins',
        'despesa'        => 'TrendingDown',
        'expense'        => 'TrendingDown',
        'transferência'  => 'ArrowLeftRight',
        'transfer'       => 'ArrowLeftRight',
        'usuário'        => 'UserCog',
        'user'           => 'UserCog',
        'permiss'        => 'ShieldCheck',
        'role'           => 'ShieldCheck',
        'papel'          => 'ShieldCheck',
        'config'         => 'Settings',
        'empresa'        => 'Building2',
        'business'       => 'Building2',
        'ponto'          => 'Clock',
        'projeto'        => 'FolderKanban',
        'project'        => 'FolderKanban',
        'repair'         => 'Wrench',
        'repar'          => 'Wrench',
        'fabric'         => 'Factory',
        'manufact'       => 'Factory',
        'woocommerce'    => 'ShoppingBag',
        'crm'            => 'HeartHandshake',
        'account'        => 'Calculator',
        'contábil'       => 'Calculator',
        'cms'            => 'LayoutList',
        'connector'      => 'Plug',
        'api'            => 'Plug',
        'ia'             => 'Sparkles',
        'ai'             => 'Sparkles',
        'chat'           => 'MessageSquare',
        'help'           => 'HelpCircle',
        'ajuda'          => 'HelpCircle',
        'superadmin'     => 'ShieldAlert',
        'asset'          => 'Boxes',
        'ativo'          => 'Boxes',
        'catalogue'      => 'BookOpen',
        'catalog'        => 'BookOpen',
        'qr'             => 'QrCode',
        'impressora'     => 'Printer',
        'nfe'            => 'FileSpreadsheet',
        'boleto'         => 'Receipt',
        'transportadora' => 'Truck',
        'tax'            => 'Percent',
        'tribut'         => 'Percent',
    ];

    /**
     * Varre Modules/<Nome>/Resources/menus/topnav.php e devolve map
     * ['<Nome>' => ['label' => ..., 'icon' => ..., 'items' => [...]]] filtrado
     * por permissões Spatie do user atual.
     *
     * Fonte INDEPENDENTE da sidebar (ADR arq/0011). A sidebar continua vindo
     * de DataController::modifyAdminMenu(). TopNav é opcional — módulo que
     * não tiver o arquivo simplesmente não expõe topnav.
     *
     * Shape do arquivo:
     *
     *   return [
     *       'label' => 'Ponto WR2',
     *       'icon'  => 'Clock',
     *       'items' => [
     *           ['label' => 'Dashboard', 'href' => '/ponto', 'icon' => 'LayoutDashboard', 'can' => 'ponto.access'],
     *           ...
     *       ],
     *   ];
     */
    public function buildTopNavs(): array
    {
        $statusesFile = base_path('modules_statuses.json');
        if (!file_exists($statusesFile)) return [];

        $statuses = json_decode(file_get_contents($statusesFile), true) ?: [];
        $active = array_keys(array_filter($statuses, fn ($v) => $v === true));

        $out = [];
        foreach ($active as $moduleName) {
            $path = base_path("Modules/{$moduleName}/Resources/menus/topnav.php");
            if (!file_exists($path)) continue;

            try {
                $config = require $path;
                if (!is_array($config) || empty($config['items'])) continue;

                $filteredItems = [];
                foreach ($config['items'] as $item) {
                    if (! $this->itemVisivel($item)) {
                        continue;
                    }
                    $filteredItems[] = [
                        'label'   => $this->resolveLabel($item['label'] ?? ''),
                        'icon'    => $item['icon'] ?? 'Circle',
                        'href'    => $item['href'] ?? '#',
                        'inertia' => $this->isInertiaRoute($item['href'] ?? null),
                        'badge'   => $item['badge'] ?? null,
                    ];
                }

                if (empty($filteredItems)) continue;

                $out[$moduleName] = [
                    'label' => $this->resolveLabel($config['label'] ?? $moduleName),
                    'icon'  => $config['icon'] ?? 'Circle',
                    'items' => $filteredItems,
                ];
            } catch (Throwable $e) {
                report($e);
            }
        }

        // Core topnavs (módulos UltimatePOS legado em app/Http/Controllers/, não em Modules/).
        // Lidos de config/core_topnavs.php — ADR 0107 §gap topnav.
        foreach (config('core_topnavs', []) as $moduleName => $config) {
            try {
                if (!is_array($config) || empty($config['items'])) continue;

                $filteredItems = [];
                foreach ($config['items'] as $item) {
                    if (! $this->itemVisivel($item)) {
                        continue;
                    }
                    $filteredItems[] = [
                        'label'   => $this->resolveLabel($item['label'] ?? ''),
                        'icon'    => $item['icon'] ?? 'Circle',
                        'href'    => $item['href'] ?? '#',
                        'inertia' => $this->isInertiaRoute($item['href'] ?? null),
                        'badge'   => $item['badge'] ?? null,
                    ];
                }

                if (empty($filteredItems)) continue;

                // COLISAO DE CHAVE entre os dois loops (2026-07-30): o loop de cima indexa
                // por nome de MODULO e este indexa por chave de `core_topnavs`. Quando as
                // duas coincidem, o `$out[$moduleName] =` cru DESCARTAVA o topnav do modulo
                // -- a nav sumia nas telas dele. Virou real quando `Modules/ProjectMgmt` foi
                // renomeado pra `Modules/Forja` e passou a colidir com `core_topnavs['Forja']`
                // (o cockpit /forja, que mora em Modules/Forja). Renomear qualquer um dos
                // lados nao serve: a chave `Forja` do config e asserida por
                // Modules/Forja/Tests/Feature/ForjaRoutesSmokeTest.
                // Os dois grupos sao legitimos e servem URLs distintas (/project-mgmt/* vs
                // /forja/*); o front (useAutoModuleNav) casa pelo 1o segmento do href do
                // ITEM, nao pela chave -- entao basta nao deixar um sobrescrever o outro.
                $chave = isset($out[$moduleName]) ? $moduleName . '__core' : $moduleName;

                $out[$chave] = [
                    'label' => $this->resolveLabel($config['label'] ?? $moduleName),
                    'icon'  => $config['icon'] ?? 'Circle',
                    'items' => $filteredItems,
                ];
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $out;
    }

    /**
     * Item de topnav visível para o usuário atual?
     *
     * `can` aceita o nome de uma permissão (o caso comum) ou uma Closure que recebe
     * o usuário e devolve bool. A Closure existe para regra que `can()` não consegue
     * expressar: o `Gate::before` do AuthServiceProvider libera QUALQUER ability para
     * o papel `Admin#{business}`, então um item cross-empresa (ex. licenças do
     * Officeimpresso, só da empresa operadora) apareceria para o Admin de todo cliente.
     * O menu tem de contar a mesma história da guarda do controller.
     *
     * Closure só em `Modules/<X>/Resources/menus/topnav.php` (carregado por `require`
     * a cada request) — nunca em `config/core_topnavs.php`, que o `config:cache` serializa.
     */
    protected function itemVisivel(array $item): bool
    {
        $can = $item['can'] ?? null;

        if (empty($can)) {
            return true;
        }

        $user = auth()->user();

        if ($can instanceof \Closure) {
            return $user !== null && (bool) $can($user);
        }

        // A mesma permissão guarda várias abas: pergunta uma vez por montagem do menu.
        return $this->pode[($user?->getAuthIdentifier() ?? '').'|'.$can] ??= (bool) $user?->can($can);
    }

    /**
     * Resolve string de label. Aceita literal ("Dashboard") ou chave i18n
     * ("ponto::lang.dashboard") — trans() resolve o que for.
     */
    protected function resolveLabel(string $raw): string
    {
        if (empty($raw)) return '';
        if (str_contains($raw, '::')) {
            $translated = trans($raw);
            return $translated !== $raw ? $translated : $raw;
        }
        return $raw;
    }

    public function build(): array
    {
        $instance = Menu::instance('admin-sidebar-menu');
        if (!$instance) {
            return [];
        }

        $items = [];
        foreach ($instance->getItems() as $nwItem) {
            /** @var NwidartItem $nwItem */
            try {
                $converted = $this->convertItem($nwItem);
                if ($converted !== null) {
                    $items[] = $converted;
                }
            } catch (Throwable $e) {
                report($e); // silencia item quebrado, shell continua
            }
        }

        // nwidart já aplica `order()` mas vamos reforçar
        usort($items, fn ($a, $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));

        // Remove `order` do payload final (já foi usado pra sort)
        return array_map(function ($item) {
            unset($item['order']);
            return $item;
        }, $items);
    }

    protected function convertItem(NwidartItem $item): ?array
    {
        // Divider/header do nwidart não viram item — pulamos
        if ($item->isDivider() || $item->isHeader()) {
            return null;
        }

        $props = $item->getProperties();
        $title = $props['title'] ?? '';

        if (empty($title)) {
            return null;
        }

        $url = method_exists($item, 'getUrl') ? $item->getUrl() : ($props['url'] ?? null);
        // Normaliza URL absoluta (app.url/path) → path relativo (/path).
        // Inertia usa url relativo (/ponto/relatorios) e o matching do client
        // compara com startsWith — precisamos do mesmo formato.
        $url = $this->toRelative($url);

        // Rewrites: rotas antigas quebradas → versões React novas
        $rewrites = [
            '/manage-modules' => '/modulos',
        ];
        if ($url !== null && isset($rewrites[$url])) {
            $url = $rewrites[$url];
        }
        $order = $props['order'] ?? 0;

        $children = [];
        if ($item->hasSubMenu() || $item->hasChilds()) {
            foreach ($item->getChilds() as $child) {
                try {
                    $childConverted = $this->convertItem($child);
                    if ($childConverted !== null) {
                        $children[] = $childConverted;
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            }
            usort($children, fn ($a, $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));
            $children = array_map(function ($c) {
                unset($c['order']);
                return $c;
            }, $children);
        }

        $result = [
            'label'   => strip_tags($title),
            'icon'    => $this->guessIcon($title, $url),
            'order'   => $order,
            'inertia' => $this->isInertiaRoute($url),
        ];

        // Grupo sidebar declarado pelo DataController do módulo via attribute
        // 'group' OU 'sidebar_group'. Quando presente, frontend Sidebar usa este
        // valor em findGroupKey antes do label match (evita hardcode de label
        // string em SIDEBAR_GROUPS pra cada novo item — Wagner 2026-05-19).
        $group = $props['group'] ?? $props['sidebar_group'] ?? $props['attributes']['group'] ?? null;
        if (! empty($group)) {
            $result['group'] = (string) $group;
        }

        // ADR 0180 Fase 4 — propaga atalho kbd + primary action + ghosts tabs
        // declarados pelo DataController do módulo. Lidos quando MenuItem.tsx
        // (sidebar) usa shortcut como dica visual, e quando PageHeaderTabs
        // (Components/shared, Fase 3) consome primary+ghosts pra renderizar
        // tabs no header da tela. Não é propagada estrutura — apenas pass-through
        // do payload exatamente como o backend declarou.
        // `rotas`: endereços que também marcam o item como a tela atual.
        foreach (['shortcut', 'primary', 'ghosts', 'rotas'] as $extraKey) {
            $value = $props[$extraKey] ?? $props['attributes'][$extraKey] ?? null;
            if ($value !== null && $value !== '' && $value !== []) {
                $result[$extraKey] = $value;
            }
        }

        // Número ao lado do item: quantos esperam ação. Zero não mostra nada.
        $pendentes = (int) ($props['pendentes'] ?? $props['attributes']['pendentes'] ?? 0);
        if ($pendentes > 0) {
            $result['pendentes'] = $pendentes;
        }

        if (!empty($children)) {
            $result['children'] = $children;
            // Pais dropdown geralmente não têm URL própria no nwidart — deixamos undef
            if (!empty($url) && $url !== '#') {
                $result['href'] = $url;
            }
        } else {
            $result['href'] = $url ?? '#';
        }

        return $result;
    }

    /**
     * Heurística: palavra-chave no título ou URL → Lucide icon.
     * Case-insensitive. Primeira correspondência ganha.
     */
    protected function guessIcon(string $title, ?string $url): string
    {
        $haystack = mb_strtolower($title . ' ' . ($url ?? ''), 'UTF-8');

        foreach ($this->iconMap as $keyword => $icon) {
            if (str_contains($haystack, $keyword)) {
                return $icon;
            }
        }

        return 'Circle';
    }

    /**
     * Rotas Inertia já migradas (retornam Inertia\Response). Mantenha curta:
     * cada vez que uma tela migrar, adicione o PREFIXO aqui.
     */
    protected function isInertiaRoute(?string $url): bool
    {
        if (empty($url)) return false;
        $path = $this->toRelative($url) ?? '';

        $inertiaPrefixes = [
            '/ponto/relatorios',
            '/ponto/intercorrencias',
            '/ponto/aprovacoes',
            '/ponto/espelho',
            '/ponto/banco-horas',
            '/ponto/escalas',
            '/ponto/importacoes',
            '/ponto/colaboradores',
            '/ponto/configuracoes',
            '/modulos',
            '/essentials/todo',
            '/essentials/messages',
            '/essentials/knowledge-base',
            '/essentials/document',
            '/essentials/reminder',
            '/hrm/holiday',
            '/hrm/settings',
            '/docs',
            // Sem /financeiro, clicar no item da sidebar dispara full reload e
            // remonta o AppShell — perde o estado (filtros, accordion, sheet aberta).
            // Ver memory/claude/preference_persistent_layouts.md.
            '/financeiro',
            // Modo Suporte (ADR 0305/0309) — telas React Suporte/Empresas + Suporte/Visao.
            '/suporte',
            // Sistema › Fluxos e regras (ADR 0435).
            '/fluxos',
            // Vendas › Devoluções: lista e registro das ocorrências (ADR 0465, onda 1 passo 4).
            '/vendas/devolucoes',
            // Vendas › Consignações: remessa ao revendedor e acerto (roteiro Devolução V3.2, onda 8).
            '/vendas/consignacoes',
            // Vendas › Condicionais e Contagem de estoque (chaves da loja, UC-VLOJ-100 a 129).
            '/vendas/condicionais',
            '/estoque/contagens',
            // Adicione aqui conforme migrar telas.
        ];
        // Dashboard do Ponto é `/ponto` exato (não prefixo) — o startsWith pegaria
        // /ponto/espelho também e marcaria como Inertia por engano. Tratamento à parte.
        if ($path === '/ponto') return true;

        foreach ($inertiaPrefixes as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Remove scheme+host de URL absoluta, preservando path+query.
     * `https://oimpresso.test/ponto/espelho?x=1` → `/ponto/espelho?x=1`
     * Valores já relativos passam intactos.
     */
    protected function toRelative(?string $url): ?string
    {
        if ($url === null || $url === '' || $url === '#') {
            return $url;
        }
        $parts = parse_url($url);
        if ($parts === false) return $url;

        $path = $parts['path'] ?? '';
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        $frag = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';

        // Se não tinha host, já era relativo — mantém original
        if (!isset($parts['host'])) {
            return $url;
        }

        return ($path !== '' ? $path : '/') . $query . $frag;
    }
}
