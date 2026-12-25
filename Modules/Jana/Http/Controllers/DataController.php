<?php

namespace Modules\Jana\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Routing\Controller;
use Menu;

/**
 * DataController do módulo Copiloto.
 *
 * Descoberto automaticamente pelo middleware `AdminSidebarMenu` do core
 * UltimatePOS (convenção: Modules\Jana\Http\Controllers\DataController@modifyAdminMenu).
 *
 * Espelha o topnav declarativo em Modules/Copiloto/Resources/menus/topnav.php.
 *
 * IMPORTANTE: O módulo Copiloto ainda NÃO possui arquivos de tradução em
 * Modules/Copiloto/Resources/lang/. As chaves `copiloto::copiloto.*` usadas
 * abaixo serão resolvidas como literal pelo Laravel (fallback automático)
 * até que o lang file seja criado. Chaves esperadas:
 *  - copiloto::copiloto.module_label
 *  - copiloto::copiloto.permissao_acesso
 *  - copiloto::copiloto.permissao_chat
 *  - copiloto::copiloto.permissao_metas
 *  - copiloto::copiloto.permissao_admin_custos
 *  - copiloto::copiloto.menu.conversar
 *  - copiloto::copiloto.menu.dashboard
 *  - copiloto::copiloto.menu.metas
 *  - copiloto::copiloto.menu.alertas
 *  - copiloto::copiloto.menu.plataforma
 *  - copiloto::copiloto.menu.custos
 */
class DataController extends Controller
{
    /**
     * Feature flag do módulo para o painel Superadmin > Packages.
     *
     * @return array
     */
    public function superadmin_package()
    {
        return [
            [
                'name'    => 'jana_module',
                'label'   => __('copiloto::copiloto.module_label'),
                'default' => false,
            ],
            // TIER — `jana_pro_module`. Eixo DIFERENTE do de cima: `jana_module` é
            // BINÁRIO (o business tem a Jana), este é o PLANO dentro dela. A confusão
            // entre os dois é registrada: em 2026-08-27 [W] marcou `jana_module`, viu o
            // módulo acender e concluiu "Jana Pro está ativa" — razoável, e errado por
            // um eixo (PARIDADE §8.1, reforço de evidência de 2026-08-27).
            //
            // Sem billing, de propósito: a assinatura Asaas real é Sprint JANA-B
            // (ADR 0140, US-COPI-211/212). Aqui o tier é concedido à mão pelo
            // superadmin, como qualquer outro pacote — o que dá ao selo do header uma
            // fonte de verdade em vez de um literal, que era o bloqueio registrado.
            [
                'name'    => 'jana_pro_module',
                'label'   => __('copiloto::copiloto.module_label_pro'),
                'default' => false,
            ],
        ];
    }

    /**
     * Permissões expostas no cadastro de papéis (Roles) do UltimatePOS.
     * Espelha exatamente as permissões declaradas em
     * Modules/Copiloto/Resources/menus/topnav.php.
     *
     * @return array
     */
    /** Permissão que abre o menu da Jana: a mesma do grupo de rotas `/ia`. */
    public const PERMISSAO_DO_MENU = 'jana.access';

    /**
     * Quem vê o menu da Jana no sidebar. Pura (recebe o `can`) para o teste comparar com o
     * gate do grupo `/ia` sem montar o sidebar (Http/MenuIgualARotaTest).
     *
     * @param  callable(string): bool  $pode
     */
    public static function podeVerMenu(callable $pode): bool
    {
        return $pode(self::PERMISSAO_DO_MENU);
    }

    public function user_permissions()
    {
        return [
            [
                'value'   => 'jana.access',
                'label'   => __('copiloto::copiloto.permissao_acesso'),
                'default' => false,
            ],
            [
                'value'   => 'jana.chat',
                'label'   => __('copiloto::copiloto.permissao_chat'),
                'default' => false,
            ],
            [
                'value'   => 'jana.metas.manage',
                'label'   => __('copiloto::copiloto.permissao_metas'),
                'default' => false,
            ],
            [
                'value'   => 'jana.acoes.aprovar',
                'label'   => __('copiloto::copiloto.permissao_acoes_aprovar'),
                'default' => false,
            ],
            // `jana.superadmin` NÃO entra (decisão [W] 2026-10-14, resíduo (1) da ADR 0415).
            // É permissão de plataforma (`AuthServiceProvider::permissoesDePlataforma()`):
            // ofertá-la aqui deixava o dono da empresa concedê-la a um papel, e
            // `MetasController::store` aceita `business_id` alheio para quem a tem.
            // Sair desta lista tira o slug do catálogo aceito, então
            // `RoleController@__somenteDoCatalogo` o descarta até de POST forjado, e
            // `__preservaNaoOfertadas` mantém quem já tem (nada é revogado no save).
            // Mesmo mecanismo dos scopes `admin_only` (#6962). Conceder é ato de superadmin.
            [
                'value'   => 'jana.admin.custos.view',
                'label'   => __('copiloto::copiloto.permissao_admin_custos'),
                'default' => false,
            ],
            ...$this->mcpScopePermissions(),
        ];
    }

    /**
     * Scopes MCP (`jana.mcp.*`) como checkbox na tela de roles.
     *
     * POR QUE EXISTE (incidente 2026-07-29, 4ª volta da mesma classe):
     * `RoleController@update` faz `syncPermissions($request->input('permissions'))`,
     * que é DESTRUTIVO — remove toda permission que não veio no POST. Como
     * nenhum módulo expunha os `jana.mcp.*` aqui, eles não viravam checkbox,
     * não iam no POST, e **qualquer save de qualquer role apagava a família
     * inteira**. Em 29/07 um save na role `Operacional#1` (biz=1) zerou os 17
     * scopes e derrubou o MCP dos 4 users do time (WR23, Felipe, Maiara, Luiz):
     * token válido + `403 no_permission` no gate `jana.mcp.use`.
     *
     * A prova de que era isso e não outra coisa: depois do save, o conjunto
     * `jana.*` da role era EXATAMENTE os 5 itens que este método devolvia.
     *
     * DERIVADO, não escrito à mão (ADR 0256): a lista vem do catálogo do
     * `McpScopesSeeder` — a mesma fonte que cria as Spatie permissions. Scope
     * novo no seeder aparece aqui sozinho. `McpScopesVisiveisNoRoleEditTest`
     * trava a paridade.
     *
     * `default => false` de propósito: aparecer na tela ≠ vir marcado. Quem
     * concede é o admin do business (Camada 3, multi-tenant).
     *
     * ── EXCEÇÃO `admin_only` (Tier 0, 2026-09-07) ────────────────────────────
     *
     * Scope marcado `admin_only => true` NÃO entra. Eram 5 de 22
     * (`jana.mcp.usage.all`, `jana.mcp.memory.manage`, `jana.mcp.projects.manage`,
     * `jana.cc.read.all`, `jana.cc.curate`), e o `jana.mcp.usage.all` é o ÚNICO
     * gate de `/governance/qualidade-ia` e das 8 telas do hub da Forja.
     *
     * O que este filtro fecha não é a UI — é a CONCESSÃO. `PermissionCatalog`
     * é alimentado por `ModuleUtil::getModuleData('user_permissions')`, que é
     * este mesmo método (`RoleController:416`); o que sai daqui sai também do
     * catálogo aceito, então `RoleController@__somenteDoCatalogo` passa a
     * DESCARTAR o slug do POST — inclusive de um POST forjado, que a tela
     * sozinha nunca barraria. Ver `McpScopeAdminOnlyNaoAutoConcedivelTest`.
     *
     * E a razão original (não apagar no save) não depende mais de estar no
     * form: `RoleController@__preservaNaoOfertadas` preserva do estado ATUAL
     * da role tudo o que o form não oferece — garantia mais forte que a de
     * 2026-07-29, porque não depende de o checkbox vir marcado no POST.
     *
     * Conceder `admin_only` é ato de superadmin, pelo caminho que o próprio
     * seeder documenta (`Role::findByName(...)->givePermissionTo(...)`).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function mcpScopePermissions(): array
    {
        $ofertaveis = array_filter(
            \Modules\Jana\Database\Seeders\McpScopesSeeder::catalogo(),
            static fn (array $scope): bool => ($scope['admin_only'] ?? false) !== true
        );

        return array_values(array_map(
            static fn (array $scope): array => [
                'value'   => $scope['slug'],
                'label'   => 'MCP: '.$scope['nome'],
                'default' => false,
            ],
            $ofertaveis
        ));
    }

    /**
     * Injeta o item do módulo na sidebar do AdminLTE.
     *
     * Padrão UltimatePOS: o core chama este método a cada request via
     * middleware `AdminSidebarMenu`, e o item só aparece se o módulo estiver
     * habilitado para o business_id corrente (ou se o usuário for superadmin).
     *
     * @return void
     */
    public function modifyAdminMenu()
    {
        $module_util = new ModuleUtil();

        if (auth()->user()->can('superadmin')) {
            $is_enabled = $module_util->isModuleInstalled('Jana');
        } else {
            $business_id = session()->get('user.business_id');
            // `jana_module`, não `copiloto_module` — decisão [W] 2026-08-26, textual:
            // *"copiloto_module é erro"*. Sub-decisão da ADR 0088, que prevê o movimento:
            // "Reabrir 0088 quando Wagner decidir mover qualquer dimensão da fachada."
            //
            // Back-compat medido em produção no mesmo dia, antes da troca: dos 75 pacotes,
            // 1 tinha `copiloto_module` e 2 tinham `jana_module`; das 12 assinaturas ATIVAS,
            // ZERO tinham `copiloto_module` e 1 tinha `jana_module` (sub=118, biz=1).
            // Ninguém perde acesso — não havia acesso concedido pela chave antiga.
            $is_enabled = (bool) $module_util->hasThePermissionInSubscription(
                $business_id,
                'jana_module',
                'superadmin_package'
            );
        }

        if (! $is_enabled) {
            return;
        }

        // Quem vê o menu é quem passa no grupo `/ia` (`can:jana.access`, routes.php).
        // Antes também entravam `superadmin` e `jana.chat`, e quem tinha só um deles via o
        // item e tomava 403 em todo destino (auditoria Jana 2026-12-22, P6.1).
        if (! self::podeVerMenu(fn (string $p): bool => (bool) auth()->user()->can($p))) {
            return;
        }

        // Conectar meu Claude (US-COPI-155): configuração da empresa, por isso fica em SISTEMA e
        // não nas abas da Jana. Mesma pergunta que a tela faz: quem não abre não vê.
        if (ConectarClaudeController::podeVer()) {
            Menu::modify('admin-sidebar-menu', function ($menu) {
                $menu->url(url('/ia/conectar-claude'), 'Conectar meu Claude', [
                    'icon'   => 'fa fas fa-plug',
                    'active' => request()->segment(2) === 'conectar-claude',
                    'group'  => 'sistema',
                ]);
            });
        }

        $background_color = config('app.env') == 'demo' ? '#a8d8ea' : '';
        $segmento_ativo = request()->segment(1) == 'jana';

        Menu::modify(
            'admin-sidebar-menu',
            function ($menu) use ($background_color, $segmento_ativo) {
                // ADR 0180 Fase 4 Wave C TOPO (2026-05-21): entry dropdown principal
                // declara atributos extras propagados pelo LegacyMenuAdapter pro
                // frontend Sidebar.tsx (v3 — grupo 'ia' no TOPO):
                //  - `shortcut` G I → atalho kbd canônico (overlay Fase 8)
                //  - `primary`     → "Conversar com Jana" (entry-point IA do módulo)
                //  - `ghosts`      → 6 sub-views (conversar/dashboard/metas/alertas/custos/plataforma)
                //
                // group: 'ia' canon — LegacyMenuAdapter propaga pro Sidebar.tsx,
                // que renderiza Jana no TOPO junto com KB/Brief/SRS (ghosts de IA).
                //
                // hrefs absolutos (não usa route() helper aqui pra evitar interpretação
                // no LegacyMenuAdapter::toRelative). Permission gates específicos
                // (jana.chat, jana.metas.manage, jana.admin.custos.view, jana.superadmin)
                // permanecem enforce nos Controllers individuais — gate global
                // hasThePermissionInSubscription já cobre módulo on/off na entry.
                $menu->dropdown(
                    __('copiloto::copiloto.module_label'),
                    function ($sub) {
                        // Jana — a tela única (2026-12-17, decisão [W] sobre a tabela do menu).
                        // Desde o #12645 `/ia` abre a tela única em toda empresa; o menu ainda
                        // levava à conversa antiga (`/ia/conversa`) e chamava `/ia` de "Painel".
                        // Protótipo `prototipo-ui/cowork/Wagner/data.jsx` l.18-19: o item "Jana"
                        // abre a tela única, e a versão em abas fica FORA do menu (`FORA_DA_NAV`,
                        // l.386) — por isso "Conversar" e "Painel" saíram daqui. Elas seguem pelas
                        // abas das próprias telas antigas (ghosts abaixo) e por `/ia?classico=1`.
                        // Sem gate de `jana.chat`: a tela única pede `jana.access` (charter), que
                        // o grupo `/ia` já exige — é o mesmo alcance do "Painel" que ela substitui.
                        $sub->url(
                            route('jana.unica'),
                            // Nome do produto, literal como o "Conversar com Jana" do `primary`:
                            // o lang do módulo só existe em `pt`, e fora dele `__()` devolveria a chave.
                            'Jana',
                            [
                                'icon'   => 'fa fas fa-robot',
                                'active' => request()->segment(1) === 'ia'
                                            && request()->segment(2) === 'unica',
                            ]
                        );

                        // Metas — ler a lista pede só `jana.access`, como a rota `jana.metas.index`;
                        // criar e editar seguem com `jana.metas.manage` nas rotas de escrita. O item
                        // pedia `jana.metas.manage` e escondia a leitura de quem podia ler (P6.2).
                        $sub->url(
                            route('jana.metas.index'),
                            __('copiloto::copiloto.menu.metas'),
                            [
                                'icon'   => 'fa fas fa-bullseye',
                                'active' => request()->segment(2) == 'metas',
                            ]
                        );

                        // Alertas — REATIVADO em 2026-09-02: a tela deixou de ser stub
                        // (`AlertasController@index` → Inertia `Jana/Alertas`, lista do
                        // `AlertaService::listar`). Tinha saído em 2026-05-25 porque era
                        // "spec-ready ver US-COPI-060" sem implementação. Mesmo gate do
                        // grupo /ia (`can:jana.access`) — o protótipo (`JmTabs`) mostra a
                        // aba a todo papel; só a CONFIG é `jana.metas.manage`.
                        $sub->url(
                            route('jana.alertas.index'),
                            __('copiloto::copiloto.menu.alertas'),
                            [
                                'icon'   => 'fa fas fa-bell',
                                'active' => request()->segment(2) == 'alertas',
                            ]
                        );

                        // Ações (fila HITL) — entrou em 2026-09-02 com a tela `Jana/Acoes`.
                        $sub->url(
                            route('jana.acoes.index'),
                            __('copiloto::copiloto.menu.acoes'),
                            [
                                'icon'   => 'fa fas fa-lightbulb',
                                'active' => request()->segment(2) == 'acoes',
                            ]
                        );

                        // Custos de IA MOVIDO pra Modules/Governance em 2026-08-05
                        // (ADR 0366 §D-B). Este bloco tinha que sair JUNTO com a rota:
                        // ele chamava `route('jana.admin.custos.index')`, e um nome de
                        // rota inexistente lança RouteNotFoundException — derrubaria o
                        // sidebar INTEIRO, não só este item. A entrada agora vive no
                        // ghost `custos` do DataController da Governança.

                        // Plataforma (superadmin-only). O gate é o REAL — `can('jana.superadmin')`
                        // é bypassado pelo `Gate::before` pra todo Admin#{biz} (P0 #6421), e o
                        // link aparecia pra dono de empresa que depois tomava 403.
                        if (self::podeVerPlataforma()) {
                            $sub->url(
                                route('jana.superadmin.metas'),
                                __('copiloto::copiloto.menu.plataforma'),
                                [
                                    'icon'   => 'fa fas fa-building',
                                    'active' => request()->segment(2) == 'superadmin',
                                ]
                            );
                        }
                    },
                    [
                        'icon'     => 'fa fas fa-compass',
                        'style'    => 'background-color:' . $background_color,
                        'active'   => $segmento_ativo,
                        'group'    => 'ia',
                        'shortcut' => 'G I',
                        'primary'  => [
                            'label'    => 'Conversar com Jana',
                            // Tela única (2026-12-17, [W]): era `/ia/conversa`, a conversa
                            // antiga. A conversa agora mora no centro da tela única.
                            'href'     => '/ia/unica',
                            'shortcut' => 'N',
                            'acao'     => 'navegar', // só leva à tela: sem o "+" de criação ([W] 2026-09-29)
                        ],
                        // ADR 0182 + GUIA-SIDEBAR-V3 Wagner 2026-05-21: hub IA com
                        // sub-views canon do guia (Copiloto/Brief/Memórias/KB/Regras)
                        // + ghosts internos Jana (Dashboard/Metas/Custos).
                        // Labels CURTOS (≤2 palavras). PageHeaderTabs auto-promove ghost
                        // ativo inline mesmo se index >= maxVisible.
                        //
                        // Wagner 2026-05-22: hrefs /jana → /ia (vertical-slice IA piloto
                        // sidebar v3 — URL canon casa com label "IA" do topo).
                        'ghosts'   => [
                            // Wagner 2026-05-25: Dashboard PROMOVIDO pra primeira aba canon
                            // da Jana — destino pós-login (`/home → /ia/dashboard`). Charter
                            // [2026-09-08] o "destino pós-login" caducou: `/home` vai pra
                            // `/dashboard-legacy` (Visão geral). A promoção do Painel a
                            // PRIMEIRA ABA da Jana, que é o que este bloco decide, segue
                            // valendo — ela nunca dependeu de ser o alvo do login.
                            // Pages/Jana/Index.charter.md já cobre empty state. Substitui
                            // Copiloto (chat) como entry-point default da Jana — chat continua
                            // acessível em 2ª aba e via FAB. Tentativas anteriores travaram em
                            // DashboardController@index redirect "sem metas → chat" (removido).
                            // ── Onda 2 da fusão (US-COPI-148, 2026-08-07) ──────────────
                            // Vocabulário das abas passa a ser `Painel | Conversa | Memória`,
                            // que é o do protótipo aprovado. Só o LABEL muda: as `key` são
                            // identificador interno, casadas com `activeGhostKey` do
                            // PageHeaderTabs e com o `mapActiveToGhostKey` do JanaAreaHeader —
                            // renomeá-las quebraria o match em silêncio (a aba simplesmente
                            // deixaria de acender) sem nenhum ganho visível. As `key` viram
                            // `painel`/`conversa` na onda 3, junto com o rename do arquivo.
                            // 2026-12-17: `/ia` abre a tela única (#12645), então a aba "Painel" das
                            // telas antigas levava para fora do modo antigo. `?classico=1` é a porta
                            // do Painel (IndexController). A `key` fica — é o match do destaque.
                            ['key' => 'dashboard', 'label' => 'Painel',   'href' => '/ia?classico=1'],
                            // Decisões do dia (ADR 0496/0499): a tela vive na Forja, a porta é a
                            // Jana. Só o dono da empresa; o spread vazio some para os demais.
                            ...(self::podeVerDecisoes()
                                ? [['key' => 'decisoes', 'label' => 'Decisões', 'href' => '/forja/motor']]
                                : []),
                            // Aprovações da equipe ([W] 2026-12-22: "um topo só"): a mesa vive na
                            // Forja e usa estas mesmas abas (ForjaHub). Só quem abre a tela vê.
                            ...(self::podeVerAprovacoes()
                                ? [['key' => 'aprovacoes', 'label' => 'Aprovações', 'href' => '/forja/aprovacoes']]
                                : []),
                            ['key' => 'copiloto',  'label' => 'Conversa', 'href' => '/ia/conversa'],
                            // Alertas — 3ª aba da âncora `jana-merge.jsx` §JmTabs (ordem:
                            // Painel · Conversa · Alertas · Ações · Memória · Plataforma).
                            // Entrou em 2026-09-02 junto com a tela Inertia `Jana/Alertas`
                            // (paridade com o protótipo, handoff 2026-08-31 §Paridade Painel).
                            // key = segmento da URL, casada com `JanaAreaHeader active="alertas"`.
                            ['key' => 'alertas',   'label' => 'Alertas',  'href' => '/ia/alertas'],
                            // Ações — 4ª aba da âncora (`JmTabs`); a fila HITL de `/ia/acoes`
                            // (2026-09-02). key = segmento da URL, casada com `active="acoes"`.
                            ['key' => 'acoes',     'label' => 'Ações',    'href' => '/ia/acoes'],
                            // Ghost 'brief' removido 2026-06-15 (Wagner): /ia/brief era stub
                            // redundante (brief vive no chat + brief-fetch MCP + seção "Brief
                            // diário" do dashboard). Rota + BriefController + Page apagados.
                            // href passa a apontar pro destino REAL. `/ia/memorias` é
                            // `Route::redirect(…, '/ia/memoria', 302)` (routes.php:243) — item de
                            // menu que só redireciona é a "fronteira suja" que motivou a remoção
                            // do ghost `kb` neste mesmo bloco em 2026-08-05 (ADR 0366). A key
                            // `memorias` fica: é o alvo do `mapActiveToGhostKey('memoria')`.
                            ['key' => 'memorias',  'label' => 'Memória',  'href' => '/ia/memoria'],
                            // Plataforma — 6ª aba da âncora (`JmTabs`), só com `jana.superadmin`
                            // REAL (2026-09-02; tela Inertia `Jana/Plataforma`). O spread vazio
                            // some da lista pra quem não pode — o protótipo faz o mesmo (`can(...)`).
                            ...(self::podeVerPlataforma()
                                ? [['key' => 'plataforma', 'label' => 'Plataforma', 'href' => '/ia/superadmin/metas']]
                                : []),
                            // Ghost 'kb' removido 2026-08-05 ([W]: "governança, KB, saem"):
                            // `/ia/kb` é `Route::redirect(…, '/kb', 302)` — apontava pro
                            // redirect de uma tela que é do Modules/KB e tem entrada própria.
                            // Item de menu que só redireciona é fronteira suja (ADR 0366).
                            // Ghost 'regras' removido 2026-08-04 [W]: /ia/regras era stub de
                            // domínio ALHEIO — cobria policies do PolicyEngine ADS + governance
                            // MCP cross-team, e o núcleo do ADS foi pra Modules/Forja em jul/2026.
                            // Lia zero tabela; só apontava pra /ia/admin/governanca.
                            // Rota + RegrasController + Page + charter + scorecard apagados.
                            // Jana Pro — entry-point pro paywall/upgrade (ADR 0140). Ghost no hub IA
                            // pra ficar clicável de qualquer tela Jana (a própria /ia/pro é modo FOCO
                            // sem SubNav). Billing real fica pra Sprint JANA-B.
                            // Ghost 'pro' REMOVIDO 2026-08-25 [W] ("o correto é protótipo"):
                            // a razão acima — "clicável de qualquer tela Jana" — deixou de
                            // depender desta aba. O `JanaConfigDrawer` carrega `<Link href="/ia/pro">`
                            // e desde a onda 4 (#5922) é montado pelas TRÊS telas com SubNav
                            // (Index.tsx, Chat.tsx, Memoria.tsx) — medido antes de remover. O Painel
                            // ainda tem o upsell direto (Index.tsx). Nenhum acesso se perde.
                            // Paridade: a âncora `jana-merge.jsx` alcança a Pro por BOTÃO
                            // (`onGoTab("pro")`, L728 e L947), nunca pela barra de abas do `JmTabs`.
                            // A rota `jana.pro.index` e a tela seguem intactas.
                            // Wagner 2026-05-25: Governança canon (Modules/Governance · policies/audit/
                            // drift/module-grades) entra como ghost da Jana — "governança é da IA".
                            // Ghost 'governanca' removido 2026-08-05 ([W]: "governança, KB, saem").
                            // A justificativa original deste ghost era que a entry de sidebar da
                            // Governança estava DESLIGADA (early-return no modifyAdminMenu dela), então
                            // a Jana emprestava o acesso. Isso deixou de valer: o #5308 REATIVOU a
                            // entry, e a Governança ganhou faixa própria com as 7 sub-views. O ghost
                            // virou 2ª porta pro mesmo lugar — e o comentário que o defendia estava
                            // descrevendo um mundo que não existe mais desde o mesmo dia.
                            // Wagner 2026-05-23: ghost 'metas' removido — MetasController@index ainda
                            // retorna Blade view ('copiloto::metas.index'), o que faz Inertia Link no
                            // PageHeaderTabs silenciar (click no-op). Reintroduzir quando MetasController
                            // for migrado pra Inertia::render via MWART.
                            // Ghost 'custos' removido 2026-08-05 (ADR 0366 §D-B): a tela
                            // foi pra /governance/custos e agora é ghost da Governança.
                            // Ghost 'ads' REMOVIDO na parte 6 (ADR 0363): apontava pra
                            // /ads/admin/decisoes, tela do núcleo dual-brain que deixou de existir
                            // junto com o Modules/ADS. As telas que continuam sob /ads/ (projects,
                            // tools, team-scopes, graph) são da Forja e do KB, e a Forja tem entrada
                            // própria de sidebar no DataController dela — não ficam órfãs.
                            // Wagner 2026-05-25: promovidas pra ghosts após audit Jana
                            // (browser MCP smoke detectou 3 Pages órfãs sem link).
                            //  - cockpit: Jana V2 Analista IA (Brief + KPIs + análises) — Pages/Jana/Cockpit.tsx
                            //  - roadmap: Timeline Gantt das tasks MCP — Pages/Jana/Admin/Roadmap.tsx
                            // Painel.tsx fica acessível só por URL (mock Onda A1, sobreposto ao Cockpit).
                            // Ghost 'cockpit' REMOVIDO na onda 4 (US-COPI-148, 2026-08-07):
                            // a Page `Jana/Cockpit.tsx` e o `ChatController@cockpit` sairam
                            // juntos — ela servia MOCK em rota live (US-COPI-123 p0). O
                            // destino vivo e o Painel (`/ia`), que ja e a 1a aba desta faixa.
                            // `/ia/cockpit` segue como 301 -> /ia (routes.php).
                            // Ghost 'roadmap' removido 2026-08-05 (ADR 0366 §D-B + 0367 D4):
                            // o Gantt virou aba da Forja (/forja/roadmap-gantt). Tasks é Forja.
                            // Ghost 'qualidade-jana' removido 2026-08-05 (ADR 0366 §D-B):
                            // eval é gate de conformidade, foi pra /governance/qualidade-ia.
                            // Ghost 'governanca-mcp' removido 2026-08-05: a tela foi FUNDIDA
                            // no /governance/dashboard (ADR 0366 §D-C item 1). O ghost
                            // 'governanca' logo acima já aponta pra lá — manter os dois
                            // seria duas entradas pro mesmo destino.
                            //
                            // ⚠️ 2026-08-05 (2ª passada, [W] viu em PRODUÇÃO): os dois comentários
                            // acima chegaram no main SEM as remoções que anunciavam. #5312 tirou o
                            // 'governanca-mcp' e #5309 tirou o 'qualidade-jana', em hunks distintos
                            // do MESMO bloco — o git mergeou os dois comentários e preservou a linha
                            // que o outro PR apagava. Comentário dizia "removido", menu mostrava os
                            // dois. Mesma família do `drift_alerts` duplicado no SCOPE.md (#5328):
                            // merge paralelo no mesmo bloco não gera conflito e não valida o
                            // resultado. Agora as linhas saíram DE FATO — confira pelo menu, não
                            // por este comentário.
                        ],
                    ]
                )->order(90); // Logo após PontoWr2 (88)
            }
        );
    }

    /**
     * Quem pode ver a aba/tela Plataforma — ESPELHA `SuperadminController::metas()`.
     * Duas portas, e nenhuma é o `can()` sozinho: `hasPermissionTo` consulta o Spatie
     * direto (imune ao `Gate::before`), e `user_type` é coluna, não ability.
     */
    public static function podeVerPlataforma(?\App\User $user = null): bool
    {
        $user ??= auth()->user();

        try {
            $temPermissaoReal = (bool) $user?->hasPermissionTo('jana.superadmin');
        } catch (\Throwable $e) {
            $temPermissaoReal = false; // permissão não cadastrada no guard ⇒ ninguém a tem
        }

        return $temPermissaoReal || in_array($user?->user_type, ['superadmin', 'user_oimpresso'], true);
    }

    /**
     * A aba "Decisões" aparece para este usuário? Só para o dono da empresa da sessão
     * (papel `Admin#<empresa>`) ou o superadmin, a mesma regra que o `MotorController`
     * repete ao abrir a tela. A pergunta é pela ROTA, não por classe da Forja: sem o
     * módulo, a rota não existe e a aba some.
     */
    public static function podeVerDecisoes(): bool
    {
        $user = auth()->user();
        $businessId = (int) session()->get('user.business_id');
        if (! $user || $businessId <= 0 || ! \Illuminate\Support\Facades\Route::has('forja.motor.index')) {
            return false;
        }

        return $user->hasRole('Admin#' . $businessId) || $user->can('superadmin');
    }

    /**
     * A aba "Aprovações" aparece para este usuário? É a mesma permissão que o
     * `AprovacoesController` exige. `jana.mcp.usage.all` é permissão de PLATAFORMA
     * (`McpScopesSeeder`, admin_only): o papel `Admin#<empresa>` sozinho não a tem,
     * então o dono de uma empresa cliente não vê esta aba.
     */
    public static function podeVerAprovacoes(): bool
    {
        return \Illuminate\Support\Facades\Route::has('forja.aprovacoes.index')
            && (bool) auth()->user()?->can('jana.mcp.usage.all');
    }
}
