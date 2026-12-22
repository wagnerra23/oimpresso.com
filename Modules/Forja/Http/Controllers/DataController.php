<?php

namespace Modules\Forja\Http\Controllers;

use App\System;
use App\Utils\ModuleUtil;
use Illuminate\Routing\Controller;
use Menu;
use Module;

/**
 * DataController do módulo Forja (chamado ProjectMgmt até 2026-07-30).
 *
 * Descoberto automaticamente pelo middleware `AdminSidebarMenu` do core
 * UltimatePOS (convenção: Modules\Forja\Http\Controllers\DataController@modifyAdminMenu).
 *
 * Espelha o topnav declarativo em Modules/Forja/Resources/menus/topnav.php.
 *
 * IMPORTANTE: as permissions reusam `jana.mcp.usage.all` (já existente)
 * — mesmo padrão do TeamMcp. Rename pra `project-mgmt.*` vira ADR + migration
 * em etapa futura.
 */
class DataController extends Controller
{
    /**
     * Texto do sino para o aviso da Jana ao dono (resumo da manhã ou decisão nova, ADR 0428 — sem Firebase).
     * Na web leva à tela do motor; o app usa o destino `jana` (NotificacoesController).
     *
     * @return array<string, mixed>
     */
    public function parse_notification($notification): array
    {
        if ($notification->type !== \Modules\Forja\Notifications\Motor\AvisoDaJanaNotification::class) {
            return [];
        }
        $data = (array) $notification->data;

        return [
            'msg'        => 'Jana: '.(string) ($data['texto'] ?? 'tem decisão esperando você.'),
            'icon_class' => 'fas fa-robot bg-purple',
            'link'       => url('/forja/motor'),
            'read_at'    => $notification->read_at,
            'created_at' => $notification->created_at?->diffForHumans(),
        ];
    }

    /**
     * Feature flag do módulo para o painel Superadmin > Packages.
     */
    public function superadmin_package()
    {
        return [
            [
                'name'    => 'project_mgmt_module',
                'label'   => 'Forja',
                'default' => false,
            ],
        ];
    }

    /**
     * Permissões expostas no cadastro de papéis (Roles) do UltimatePOS.
     *
     * As telas da Forja reusam `jana.mcp.usage.all` — não declaram permissão
     * própria.
     *
     * `brief.access` veio do ex-Modules/Brief (absorvido em 2026-07-30, ADR
     * 0091) e é declarada AQUI de propósito: ela é ENFORÇADA por
     * GenerateBriefRequest e ForceRefreshBriefRequest via `can('brief.access')`.
     * Sem este ponto de declaração o checkbox some de /roles/{id}/edit,
     * ninguém consegue conceder a permissão e os dois requests passam a negar
     * sempre. Habilitar/desabilitar é pela UI canônica, nunca por hardcode
     * (memory/proibicoes.md — Camada 3, Spatie por papel).
     *
     * O pacote `brief_module` NÃO foi trazido: nada o consumia
     * (`ModuleUtil::hasThePermissionInSubscription` não o referencia em lugar
     * nenhum) e a Forja já é gateada por `project_mgmt_module`.
     */
    public function user_permissions()
    {
        return [
            [
                'value'   => 'brief.access',
                'label'   => 'Brief: acessar tool brief-fetch + admin',
                'default' => false,
            ],
            // [W] 2026-10-07 (D7, thread 11 do playbook Forja): as rotas de escrita de
            // /ads/admin/{tools,team-scopes} deixam de exigir só login. Enforçadas no
            // controller: ToolsController::execute e TeamScopesController::grant/revoke.
            [
                'value'   => 'forja.tools.execute',
                'label'   => 'Forja: executar ferramentas MCP (Ferramentas → Try it)',
                'default' => false,
            ],
            [
                'value'   => 'forja.team_scopes.manage',
                'label'   => 'Forja: conceder e revogar acesso de devs a módulos (Escopos)',
                'default' => false,
            ],
        ];
    }

    /**
     * "Decisões do dia" (ADR 0496, motor de decisão) — para o DONO de cada empresa.
     *
     * Fica FORA do gate de assinatura/permissão do time logo abaixo, de propósito:
     * o motor é produto do tenant (piloto em todas as empresas, decisão [W]
     * 2026-12-11), não ferramenta do time. Aparece para o papel Admin#<empresa>
     * e para o superadmin; o controller repete a checagem.
     *
     * order 8: livre no main (medido 2026-12-12) e perto do topo — é a primeira
     * coisa que o dono deve ver no dia. Grupo `ia` (SidebarGroup::Ia).
     */
    private function menuDecisoesDoDia(): void
    {
        $user = auth()->user();
        $businessId = (int) session()->get('user.business_id');
        if (! $user || $businessId <= 0) {
            return;
        }

        $ehDono = (method_exists($user, 'hasRole') && $user->hasRole('Admin#'.$businessId)) || $user->can('superadmin');
        if (! $ehDono) {
            return;
        }

        Menu::modify('admin-sidebar-menu', function ($menu) {
            $menu->url('/forja/motor', 'Decisões do dia', [
                'icon'   => 'fa fas fa-lightbulb',
                'active' => request()->is('forja/motor*') && ! request()->is('forja/motor/conferencia*'),
                'group'  => 'ia',
            ])->order(8);
        });
    }

    /**
     * "Conferir cobranças" no grupo Finanças — para quem cuida do financeiro.
     *
     * A Conferência das cobranças (`/forja/motor/conferencia`) mostra os títulos a receber que o
     * motor não cobra até alguém arrumar. Quem arruma é o financeiro, que não vê "Decisões do dia"
     * (só do dono): sem esta entrada ele só chegava pela URL (simulação da semana da gráfica,
     * 2026-12-14). Mesmas permissões que o `ConferenciaController` aceita para abrir a tela; o
     * controller repete a checagem. Fica no módulo Forja: nenhuma classe do Financeiro conhece o
     * motor (ratchet do grafo de módulos).
     *
     * order 85.25: entre o hub do Financeiro (85.20) e o Banco (85.30), livre no main (medido 2026-12-14).
     */
    private function menuConferirCobrancas(): void
    {
        $user = auth()->user();
        $businessId = (int) session()->get('user.business_id');
        if (! $user || $businessId <= 0) {
            return;
        }

        $pode = $user->can('financeiro.contas_receber.view') || $user->can('financeiro.dashboard.view');
        if (! $pode) {
            return;
        }

        Menu::modify('admin-sidebar-menu', function ($menu) {
            $menu->url('/forja/motor/conferencia', 'Conferir cobranças', [
                'icon'   => 'fa fas fa-clipboard-check',
                'active' => request()->is('forja/motor/conferencia*'),
                'group'  => 'financas',
            ])->order(85.25);
        });
    }

    /**
     * Injeta o item do módulo na sidebar do AdminLTE.
     */
    public function modifyAdminMenu()
    {
        $this->menuDecisoesDoDia();
        $this->menuConferirCobrancas();

        $module_util = new ModuleUtil();

        if (auth()->user()->can('superadmin')) {
            // FACHADA LEGACY (ADR 0088) — checagem explícita, de propósito.
            //
            // `ModuleUtil::isModuleInstalled($n)` assume que o nome nWidart e a chave
            // da row `system.{n}_version` coincidem. O rename ProjectMgmt→Forja
            // (2026-07-30) quebra essa assunção: o módulo é `Forja`, mas a row gravada
            // em produção — e ainda escrita por InstallController::moduleSystemKey() —
            // é `projectmgmt_version`. Nenhum argumento único serve: 'Forja' procuraria
            // `forja_version` (inexistente) e 'ProjectMgmt' falharia no Module::has().
            // Esta forma preserva o comportamento anterior ao rename.
            try {
                $is_enabled = Module::has('Forja')
                    && ! empty(System::getProperty('projectmgmt_version'));
            } catch (\Throwable $e) {
                // Fresh DB/CI: tabela `system` pode não existir antes do migrate —
                // mesmo tratamento do ModuleUtil original (não quebra o boot).
                $is_enabled = false;
            }
        } else {
            $business_id = session()->get('user.business_id');
            $is_enabled = (bool) $module_util->hasThePermissionInSubscription(
                $business_id,
                'project_mgmt_module',
                'superadmin_package'
            );
        }

        if (! $is_enabled) {
            return;
        }

        $usuario_pode_ver = auth()->user()->can('superadmin')
            || auth()->user()->can('jana.mcp.usage.all');

        if (! $usuario_pode_ver) {
            return;
        }

        // [W] 2026-09-08: "no sidebar pode colocar a Forja na PLATAFORMA, como
        // esta no prototipo". Isto SUPERSEDE duas decisoes anteriores: a de
        // 2026-05-22 (a entry saiu daqui e a Forja virou ghost do hub Equipe) e
        // a fusao de 2026-06-16 (o atalho de topo virou o hub unico). O atalho
        // de topo foi REMOVIDO no mesmo PR — manter os dois seria a mesma tela
        // em duas portas do mesmo menu (Constituicao UI v2, ADR UI-0013).
        //
        // Fonte: `prototipo-ui/cowork/Wagner/data.jsx`, grupo `PLATAFORMA`, entry
        // `projects` com `icon: "bot"` e label "Forja". Conferido contra o
        // Cowork VIVO por ID em 2026-09-08 (DesignSync.get_file de `data.jsx`,
        // `truncated: false`) — espelho e vivo identicos nesse bloco.
        //
        // Forma single-link, NAO o `Menu::dropdown` do bloco legado abaixo:
        // dropdown com submenu e o anti-padrao AP19 da ADR 0180 v3.
        //
        // SEM `ghosts` de proposito — o design nao da sub-itens a esta entry, e
        // o hub /forja ja publica as proprias abas pelo topnav declarativo
        // (Modules/Forja/Resources/menus/topnav.php, lido por
        // LegacyMenuAdapter::buildTopNavs). Repetir ali seria a mesma
        // duplicacao que o paragrafo acima acabou de desfazer.
        //
        // SEM `shortcut` de proposito: `G F` ja colide com o Financeiro no main,
        // e `tests/sidebarShortcut.spec.ts` prova que sequencia em conflito nao
        // navega nem vira dica — redeclarar so reconstruiria a colisao. O design
        // tambem nao da atalho a Forja (`MENU_SHORTCUTS` de data.jsx nao tem
        // `projects`).
        //
        // order 98: faixa 80-99 dos modulos custom (skill sidebar-menu-arch) e
        // livre no main — medido em 2026-09-08 varrendo `order(N)` de todos os
        // DataController.php e do AdminSidebarMenu (86,87,88,89,90,91,95,96,97
        // ocupados; 98 nao).
        Menu::modify('admin-sidebar-menu', function ($menu) {
            $menu->url('/forja', 'Forja', [
                'icon'   => 'fa fas fa-hammer',
                'active' => request()->segment(1) === 'forja',
                'group'  => 'plataforma',
            ])->order(98);
        });

        // O `return` abaixo continua INCONDICIONAL e segue barrando o bloco
        // legado: o dropdown que aponta /forja/* + /team-mcp/*, herdado do
        // Modules/TeamMcp. Ele nao virou a entry acima — a entry acima e nova e
        // segue o contrato v3. Fundir ou apagar o legado e decisao [W]
        // separada, como ja dizia a nota da Onda 11.
        //
        // Onda 11 (2026-09-02): o dropdown que apontava /project-mgmt/* foi
        // APAGADO, nao apenas desativado. Ele chamava route('project-mgmt.
        // board.index') e 5 irmas — nomes que a revogacao removeu. Deixa-lo
        // ali seria plantar RouteNotFoundException pro dia em que alguem
        // tirasse este return.
        return;

        // ------------------------------------------------------------------
        // Menu herdado do Modules/TeamMcp (apagado em 2026-07-31). Bloco
        // relocado COMO ESTAVA: os dois dropdowns 'Forja' ja coexistiam em
        // producao — este aponta /forja/* + /team-mcp/*, o de cima aponta
        // /project-mgmt/*. Fundir os dois e decisao [W] (deletaria uma das
        // implementacoes), separada desta deprecacao.
        //
        // Gate trocado de propósito: era isModuleInstalled('TeamMcp') +
        // 'team_mcp_module'. Medido em prod 2026-07-31: ZERO dos 70 pacotes
        // tinham team_mcp_module ligado, entao so o superadmin via este menu.
        // Passa a seguir o modulo Forja — mesma audiencia efetiva.
        // ------------------------------------------------------------------
        $module_util = new ModuleUtil();

        if (auth()->user()->can('superadmin')) {
            $is_enabled = $module_util->isModuleInstalled('Forja');
        } else {
            $business_id = session()->get('user.business_id');
            $is_enabled = (bool) $module_util->hasThePermissionInSubscription(
                $business_id,
                'forja_module',
                'superadmin_package'
            );
        }

        if (! $is_enabled) {
            return;
        }

        $usuario_pode_ver = auth()->user()->can('superadmin')
            || auth()->user()->can('jana.mcp.usage.all')
            || auth()->user()->can('jana.cc.read.team');

        if (! $usuario_pode_ver) {
            return;
        }

        // Agrupamento visual em "IA & Produtividade" acontece no frontend
        // (SIDEBAR_GROUPS em resources/js/Components/cockpit/Sidebar.tsx).
        // DataController publica o dropdown padrão.
        $background_color = config('app.env') == 'demo' ? '#a8d8ea' : '';
        $segmento_ativo = request()->segment(1) == 'team-mcp';

        Menu::modify(
            'admin-sidebar-menu',
            function ($menu) use ($background_color, $segmento_ativo) {
                // ADR 0180 Fase 4 Wave C TOPO (2026-05-21): entry dropdown TeamMcp
                // declara atributos extras propagados pelo LegacyMenuAdapter pro
                // frontend Sidebar.tsx (v3 — grupo 'equipe' no TOPO):
                //  - `shortcut` G E → atalho kbd canônico (overlay Fase 8)
                //  - `ghosts`      → 3 sub-views (team/tasks/cc-sessions)
                //  - NÃO declara `primary` (módulo é read-only — observabilidade do
                //    uso MCP/CC pelo time, sem ação de criação primária).
                //
                // group: 'equipe' canon — LegacyMenuAdapter propaga pro Sidebar.tsx,
                // que renderiza TeamMcp no TOPO junto com ProjectMgmt (ghost de Equipe).
                //
                // Permission gates específicos (jana.mcp.usage.all, jana.cc.read.team)
                // permanecem enforce nos sub-itens — gate global hasThePermissionInSubscription
                // já cobre módulo on/off na entry principal.
                $menu->dropdown(
                    'Forja',
                    function ($sub) {
                        // Fusão 2026-06-16 (Wagner: "não pode ficar duas concorrentes"):
                        // hub ÚNICO. Abas próprias da Forja + telas TeamMcp absorvidas.
                        $sub->url('/forja/triagem',   'Triagem',   ['icon' => 'fa fas fa-inbox',    'active' => request()->path() === 'forja/triagem']);
                        $sub->url('/forja/backlog',   'Backlog',   ['icon' => 'fa fas fa-list-ul',  'active' => request()->segment(2) === 'backlog']);
                        $sub->url('/forja/quadro',    'Quadro',    ['icon' => 'fa fas fa-columns',  'active' => request()->segment(2) === 'quadro']);
                        $sub->url('/forja/changelog', 'Changelog', ['icon' => 'fa fas fa-history',  'active' => request()->segment(2) === 'changelog']);
                        $sub->url('/forja/mcp',       'MCP',       ['icon' => 'fa fas fa-plug',     'active' => request()->segment(2) === 'mcp']);
                        if (auth()->user()->can('superadmin') || auth()->user()->can('jana.mcp.usage.all')) {
                            $sub->url(
                                route('team-mcp.team.index'),
                                __('projectmgmt::projectmgmt.menu.team'),
                                [
                                    'icon'   => 'fa fas fa-users',
                                    'active' => request()->segment(2) == 'team',
                                ]
                            );
                        }

                        if (auth()->user()->can('superadmin') || auth()->user()->can('jana.mcp.usage.all')) {
                            $sub->url(
                                route('team-mcp.tasks.index'),
                                __('projectmgmt::projectmgmt.menu.tasks'),
                                [
                                    'icon'   => 'fa fas fa-columns',
                                    'active' => request()->segment(2) == 'tasks',
                                ]
                            );
                        }

                        if (auth()->user()->can('superadmin') || auth()->user()->can('jana.cc.read.team')) {
                            $sub->url(
                                route('team-mcp.cc.index'),
                                __('projectmgmt::projectmgmt.menu.cc_sessions'),
                                [
                                    'icon'   => 'fa fas fa-code',
                                    'active' => request()->segment(2) == 'cc-sessions',
                                ]
                            );
                        }

                        if (auth()->user()->can('superadmin') || auth()->user()->can('jana.mcp.usage.all')) {
                            $sub->url(
                                route('team-mcp.scorecard.index'),
                                'Saúde',
                                [
                                    'icon'   => 'fa fas fa-heartbeat',
                                    'active' => request()->segment(2) == 'scorecard',
                                ]
                            );
                        }
                    },
                    [
                        'icon'     => 'fa fas fa-hammer',
                        'style'    => 'background-color:' . $background_color,
                        'active'   => request()->segment(1) === 'forja' || $segmento_ativo,
                        'group'    => 'equipe',
                        'shortcut' => 'G J', // o protótipo não dá letra à Forja; G F é do Financeiro (sidebar.jsx). Era G F, repetido: não ligava em nenhum dos dois
                        'ghosts'   => [
                            ['key' => 'triagem',     'label' => 'Triagem',     'href' => '/forja/triagem'],
                            ['key' => 'backlog-f',   'label' => 'Backlog',     'href' => '/forja/backlog'],
                            ['key' => 'quadro',      'label' => 'Quadro',      'href' => '/forja/quadro'],
                            ['key' => 'changelog',   'label' => 'Changelog',   'href' => '/forja/changelog'],
                            ['key' => 'mcp',         'label' => 'MCP',         'href' => '/forja/mcp'],
                            ['key' => 'scorecard',   'label' => 'Saúde',       'href' => '/team-mcp/scorecard'],
                            ['key' => 'team',        'label' => 'Equipe',      'href' => '/team-mcp/team'],
                            ['key' => 'tasks',       'label' => 'Tarefas',     'href' => '/team-mcp/tasks'],
                            ['key' => 'cc-sessions', 'label' => 'CC Sessions', 'href' => '/team-mcp/cc-sessions'],
                            // Onda 11 (2026-09-02): os 7 ghosts de /project-mgmt/* sairam
                            // com as telas (ADR 0367 D1 + PARIDADE §11). Board e Backlog
                            // sao hoje segmentos de /forja/trabalho; a Triagem e aba do
                            // hub; My Work, Caixa de entrada, Activity e Burndown foram
                            // perda consciente (D5/D1). Fica so o quarter view, que a D7
                            // preserva ate o Gantt provar que substitui.
                            ['key' => 'roadmap',     'label' => 'Roadmap',     'href' => '/project-mgmt/roadmap'],
                            // Gantt recebido do Modules/Jana em 2026-08-05 (ADR 0366 §D-B +
                            // ADR 0367 D4). Key e label DIFEREM do ghost 'roadmap' acima de
                            // propósito: são duas leituras distintas do mesmo backlog e as
                            // DUAS ficam — o quarter view agrupa epics por trimestre, o Gantt
                            // agrupa tasks no tempo, e nenhum responde a pergunta do outro
                            // (o quarter não tem due_date/blocked_by; o Gantt não tem epic_id).
                            // A 0367 D7: o quarter view "só sai quando o Gantt provar que
                            // substitui". Key duplicada faria os dois disputarem o destaque
                            // ativo no PageHeaderTabs.
                            ['key' => 'roadmap-gantt', 'label' => 'Roadmap (Gantt)', 'href' => '/forja/roadmap-gantt'],
                        ],
                    ]
                )->order(91); // Logo após Copiloto (90) — hub único Forja (fusão 2026-06-16)
            }
        );
    }
}
