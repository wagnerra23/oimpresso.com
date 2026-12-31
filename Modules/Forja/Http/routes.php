<?php

use App\Http\Middleware\SoComTodasAsContas;
use Illuminate\Support\Facades\Route;
// FQCN obrigatório (.claude/rules/routes.md — `route:cache` ATIVO em prod desde
// PR #843; string sem namespace vira ReflectionException silenciosa no build).
use Modules\Forja\Http\Controllers\Admin\ProjectsController;
use Modules\Forja\Http\Controllers\Admin\TeamScopesController;
use Modules\Forja\Http\Controllers\Admin\ToolsController;
// Controller de OUTRO módulo (KB). Este arquivo só hospeda a ROTA — o código
// segue sendo do KB. Veio na parte 6 (ADR 0363); ver bloco "Graph do KB".
use Modules\KB\Http\Controllers\Admin\GraphController;

/*
|--------------------------------------------------------------------------
| Rotas do módulo Forja
|--------------------------------------------------------------------------
|
| Padrão UltimatePOS (ref.: Modules/Forja/Http/routes.php).
| Promovido a módulo próprio em 2026-05-04 (ADR 0070) — Jira-style PM
| sobre tabelas mcp_jira_projects/epics/cycles/tasks.
|
| Permissões herdadas do Copiloto (`jana.mcp.usage.all`) — mesmo padrão
| do TeamMcp pra evitar quebrar usuários com setup atual.
|
*/

// ===========================================================================
// 1) Prefixo /project-mgmt — REVOGADO na Onda 11 (ADR 0367 D1 + PARIDADE §11)
// ===========================================================================
// As 7 telas que serviam este prefixo sairam; o receptor de cada uma esta no ar
// (Backlog/Board -> /forja/trabalho · Triagem -> aba /forja · MyWork, Inbox,
// Burndown e Activity -> perda consciente declarada, ADR 0367 D5/D1).
//
// O que sobra, e por que:
//   · /roadmap (quarter view) NAO morre. A ADR 0367 D7 condiciona a saida a
//     "o Gantt provar que substitui" (filtro por cycle efetivo + volume domado)
//     e a Onda 6 nao rodou. Revogar aqui seria sobrepor ADR aceita.
//   · 301 dos caminhos antigos — medido: 113 citacoes de /project-mgmt/* em
//     memory/**, e o time que entra pelo MCP segue esses links. Redirect e mais
//     honesto que 404 pra ferramenta interna cujo hub existe.
//
// A busca global NAO estava aqui por ser tela — ela serve o ⌘K do AppShellV2
// (CommandPalette.tsx a consome em toda a app). Mudou de prefixo, nao morreu:
// virou /forja/search no bloco 1-bis.
Route::group(
    [
        'middleware' => ['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'],
        'prefix'     => 'project-mgmt',
        'namespace'  => 'Modules\Forja\Http\Controllers',
    ],
    function () {
        // ---- Quarter view — sobrevive por decisao (ADR 0367 D7) ------------
        Route::get('/roadmap', 'RoadmapController@index')
            ->name('project-mgmt.roadmap.index');
    }
);

// ---------------------------------------------------------------------------
// 1-bis) 301 das telas revogadas — FORA do grupo autenticado de proposito:
// link velho em doc tem de resolver pro destino novo mesmo sem sessao (quem
// pede login e o destino). Sem `name()`: rota morta nao volta pelo nome.
// ---------------------------------------------------------------------------
Route::middleware(['web'])->prefix('project-mgmt')->group(function () {
    // Board e Backlog respondiam a MESMA pergunta que /forja/trabalho passou a
    // responder inteira (SCOPE.md:13 — "funde os TRES backlogs").
    Route::permanentRedirect('/board', '/forja/trabalho?visao=quadro');
    Route::permanentRedirect('/backlog', '/forja/trabalho?visao=lista');
    // A triagem virou aba do hub (ADR 0367 D6 — "morre a tela, fica a aba").
    Route::permanentRedirect('/triage', '/forja/triagem');
    // Sem receptor (D5/D1): caem no ponto da area mais proximo do que faziam.
    Route::permanentRedirect('/my-work', '/forja/trabalho');
    Route::permanentRedirect('/inbox', '/forja');
    Route::permanentRedirect('/activity', '/forja/changelog');
    Route::permanentRedirect('/burndown', '/forja');
    Route::permanentRedirect('/', '/forja');
});

// ---------------------------------------------------------------------------
// 1-ter) Busca global (⌘K). Nunca foi tela: CommandPalette.tsx a chama de
// qualquer lugar da app (AppShellV2 + 4 telas). Sai do prefixo revogado.
// ---------------------------------------------------------------------------
Route::group(
    [
        'middleware' => ['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'],
        'prefix'     => 'forja',
        'namespace'  => 'Modules\Forja\Http\Controllers',
    ],
    function () {
        Route::get('/search', 'SearchController@index')->name('forja.search');
    }
);

// ===========================================================================
// 2) Rotas de instalação 1-clique — prefixo /project-mgmt/install
// ===========================================================================
// Padrão BaseModuleInstallController + ADR 0024.
// As 3 rotas abaixo são OBRIGATÓRIAS — sem elas o botão Install em
// /manage-modules fica sem ação (action() → '#').
Route::group(
    [
        'middleware' => ['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'],
        'namespace'  => 'Modules\Forja\Http\Controllers',
        'prefix'     => 'project-mgmt/install',
    ],
    function () {
        Route::get('/',          'InstallController@index')->name('project-mgmt.install.index');
        Route::post('/',         'InstallController@install')->name('project-mgmt.install.run');
        Route::match(['get', 'post'], '/uninstall', 'InstallController@uninstall')->name('project-mgmt.install.uninstall');
        Route::match(['get', 'post'], '/update',    'InstallController@update')->name('project-mgmt.install.update');
    }
);

// ===========================================================================
// 3) MCP server endpoints (ADR 0053) — prefixo /api/mcp
// ===========================================================================
// Públicos (sem auth):
//   POST /api/mcp/sync-memory  — webhook GitHub (auth via X-MCP-Sync-Token)
//   GET  /api/mcp/health       — status básico do server
// Autenticados (Bearer mcp_*):
//   GET  /api/mcp/health/auth  — info do user/token autenticado
// Vieram de Modules/Jana em 2026-07-30 (decisão [W] "MCP vai para Forja" —
// proposal 2026-07-30-mcp-e-forja-jana-e-usuario: o MCP é plataforma/dev, a
// Jana é o produto do tenant). Medido: mcp_memory_documents tem business_id,
// mas as 2082 linhas são TODAS business_id=1 — a coluna é nominal; o canon
// é conteúdo de plataforma. URLs e names (jana.mcp.*) INALTERADOS — renomear
// namespace é a fase F1-F3 da proposal (gate aditivo), não aqui.
Route::group(
    [
        'middleware' => ['api'],
        'prefix'     => 'api/mcp',
        'namespace'  => 'Modules\Forja\Http\Controllers\Mcp',
    ],
    function () {
        // Públicos
        Route::post('/sync-memory', 'SyncMemoryWebhookController@handle')
            ->name('jana.mcp.sync-memory');
        Route::get('/health', 'HealthController@publico')
            ->name('jana.mcp.health');

        // Drift sentinel (ADR 0256): token DEDICADO MCP_DRIFT_TOKEN checado no
        // controller (sem mcp.auth/RBAC/user) — vazar revela só o SHA do commit.
        Route::get('/version', 'HealthController@versao')
            ->name('jana.mcp.version');

        // G6 (porta de saída do loop): cycle ATIVO pro cron do shipped-log descobrir
        // cycle+janela sem depender do shipped-log anterior. Mesmo token do /version.
        Route::get('/cycle-active', 'HealthController@cicloAtivo')
            ->name('jana.mcp.cycle-active');

        // Autenticados via McpAuth
        Route::group(['middleware' => 'mcp.auth'], function () {
            Route::get('/health/auth', 'HealthController@autenticado')
                ->name('jana.mcp.health.auth');
        });
    }
);

// ===========================================================================
// 4) Endpoint MCP do Daily Brief — POST /api/mcp/tools/brief-fetch
// ===========================================================================
// Ex-Modules/Brief/Routes/api.php, absorvido em 2026-07-30 (ADR 0091).
// O NOME da tool não mudou (`brief-fetch`) — só o módulo dono. Por isso
// CLAUDE.md passo 1, o hook SessionStart e os 6 agentes seguem intactos.
//
// Middleware:
// - mcp.auth: registrado pelo JanaServiceProvider (ADR 0053). Garante token
//   válido em mcp_tokens + carrega scopes Spatie.
// - throttle:60,1: 60 req/min/IP — proteção contra loop em agent.
Route::middleware(['api', 'mcp.auth', 'throttle:60,1'])
    ->prefix('api/mcp')
    ->group(function () {
        Route::post('/tools/brief-fetch', \Modules\Forja\Http\Controllers\BriefFetchController::class)
            ->name('mcp.tools.brief-fetch');
    });

// MEM-CC-1 (ADR 0053 + SPEC-cc-sessions) — Endpoint ingest pra watcher Node
//   POST /api/cc/ingest  — Bearer mcp_*  — payload {session, messages}
// Veio de Modules/Jana em 2026-07-31 com o cluster de ingest ([W] "MCP vai
// para Forja"). URL e name (jana.cc.ingest) INALTERADOS — cada watcher local
// dos devs aponta pra essa URL; mover o endereco exigiria reconfigurar todos.
Route::group(
    [
        'middleware' => ['api', 'mcp.auth'],
        'prefix'     => 'api/cc',
        'namespace'  => 'Modules\Forja\Http\Controllers\Mcp',
    ],
    function () {
        Route::post('/ingest', 'CcIngestController@ingest')
            ->name('jana.cc.ingest');
    }
);

// ===========================================================================
// Hub Equipe — prefixo /team-mcp (veio de Modules/TeamMcp em 2026-07-31,
// [W] "MCP vai para Forja"). URLs e names team-mcp.* INALTERADOS: o time usa
// esses enderecos todo dia, e as paginas React seguem em Pages/team-mcp/*.
// Renomear URL e decisao separada, com 301 — ADR 0087 (drift SEM mover URL).
// ===========================================================================
Route::group(
    [
        'middleware' => ['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'],
        'prefix'     => 'team-mcp',
        'namespace'  => 'Modules\Forja\Http\Controllers',
    ],
    function () {
        // ---- Team admin — equivalente self-host Anthropic Team plan (ADR 0055) ----
        Route::get('/team',                          'TeamController@index')
            ->name('team-mcp.team.index');
        Route::post('/team/{user}/token',            'TeamController@gerarToken')
            ->name('team-mcp.team.token.gerar');
        Route::post('/team/{user}/dxt',              'TeamController@gerarDxt')
            ->name('team-mcp.team.dxt.gerar');
        // G-DESIGN-01: drill-down lista tokens individuais por dev (FICHA CAPTERRA 2026-05-25)
        Route::get('/team/{user}/tokens',            'TeamController@listTokens')
            ->name('team-mcp.team.tokens.index');
        // G-DESIGN-02: revoke individual scopa user (FICHA CAPTERRA 2026-05-25)
        Route::delete('/team/{user}/token/{tokenId}', 'TeamController@revokeToken')
            ->name('team-mcp.team.token.revoke');
        // A rota legacy DELETE /team/token/{token} (revogava por tokenId sem conferir dono
        // nem negócio) saiu em 2026-10-08 — decisão [W] D14. Revogar é só a de cima.
        Route::post('/team/{user}/quota',            'TeamController@atualizarQuota')
            ->name('team-mcp.team.quota.update');
        Route::get('/team/export.csv',               'TeamController@exportCsv')
            ->name('team-mcp.team.export.csv');

        // ---- TaskRegistry F2 (US-TR-007) — Kanban /team-mcp/tasks ----
        Route::get('/tasks',                         'TasksAdminController@index')
            ->name('team-mcp.tasks.index');
        Route::patch('/tasks/{taskId}/status',       'TasksAdminController@updateStatus')
            ->where('taskId', '[A-Z0-9\-]+')
            ->name('team-mcp.tasks.update-status');
        // Forja PR-1 — drawer de issue (read-only): situação + atividade + vínculos + subtasks
        Route::get('/tasks/{taskId}/detail',         'TasksAdminController@show')
            ->where('taskId', '[A-Za-z0-9_\-]+')
            ->name('team-mcp.tasks.detail');

        // ---- MEM-CC-UI-1 (SPEC-cc-sessions) — KB sessões Claude Code do time ----
        Route::get('/cc-sessions',                   'CcSessionsController@index')
            ->name('team-mcp.cc.index');
        Route::get('/cc-sessions/search',            'CcSessionsController@search')
            ->name('team-mcp.cc.search');
        Route::get('/cc-sessions/{sessionUuid}',     'CcSessionsController@show')
            ->where('sessionUuid', '[A-Za-z0-9\-]+')
            ->name('team-mcp.cc.show');

        // ---- G1 FICHA W22 (Wave 25 polish) — Scorecard Facts+Checks ----
        Route::get('/scorecard',                     'ScorecardController@index')
            ->name('team-mcp.scorecard.index');
    }
);


// ===========================================================================
// 1b) Forja — cockpit do cowork loop (Onda Forja). Prefixo /forja (segmento
//     PRÓPRIO: useAutoModuleNav casa o topnav por 1º segmento, e /team-mcp já é
//     do hub Equipe — colidiria). Controller mora aqui no TeamMcp (absorção, não
//     módulo novo). Permissão jana.mcp.usage.all (superadmin), igual Scorecard.
// ===========================================================================
Route::group(
    [
        'middleware' => ['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'],
        'prefix'     => 'forja',
        'namespace'  => 'Modules\Forja\Http\Controllers',
    ],
    function () {
        // `/forja` é só a porta: leva a Chamados (ADR 0507). A Triagem, que morava aqui, tem endereço
        // próprio. FQCN em rota nova (.claude/rules/routes.md).
        Route::get('/', [\Modules\Forja\Http\Controllers\ForjaController::class, 'entrada'])->name('forja.entrada');
        Route::get('/triagem', [\Modules\Forja\Http\Controllers\ForjaController::class, 'triagem'])->name('forja.triagem');
        Route::get('/backlog',   'ForjaController@backlog')->name('forja.backlog');
        Route::get('/quadro',    'ForjaController@quadro')->name('forja.quadro');
        Route::get('/changelog', 'ForjaController@changelog')->name('forja.changelog');
        Route::get('/mcp',       'ForjaController@mcp')->name('forja.mcp');
        // Integrador — 6º destino do topnav do protótipo (PARIDADE §11 Onda 2). FQCN (.claude/rules/routes.md).
        Route::get('/integrador', [\Modules\Forja\Http\Controllers\ForjaController::class, 'integrador'])->name('forja.integrador');
        // Saúde — view `saude` do protótipo (PARIDADE §11 Onda 7). Até aqui a pílula
        // "Saúde" do topnav apontava pro /team-mcp/scorecard como desvio provisório;
        // agora tem tela própria. O Scorecard CONTINUA vivo e é o destino do drill
        // "ver →" dos cards — esta view é o semáforo do loop, não um substituto dele.
        // FQCN obrigatório em rota nova (.claude/rules/routes.md).
        Route::get('/saude', [\Modules\Forja\Http\Controllers\ForjaController::class, 'saude'])->name('forja.saude');

        // Mesa de Aprovações — superfície do funil de admissão (ADR 0368).
        // A ADR fechou a política em 2026-08-04 e deixou o código pra "PR próprio";
        // o estado `pending_approval` + FSM + trava de recusa-sem-motivo já vieram
        // em #5283/#5288. Isto aqui é a TELA que faltava — sem ela a fila existe no
        // banco e o [W] não tem onde olhar (o brief anuncia a contagem sem destino).
        //
        // 1 e 3 segmentos → não colidem com /{taskId}/* (2 segmentos), e `aprovacoes`
        // é literal, então casa antes de qualquer wildcard.
        // FQCN obrigatório em rota nova (.claude/rules/routes.md) — as strings acima
        // são grandfather, não modelo a copiar.
        // Trabalho — a lista ÚNICA (US-FORJA-006). Funde os três backlogs que
        // respondiam a mesma pergunta com escopos diferentes: Pages/Forja/Backlog
        // (project=FORJA, rica), _components/ForjaBacklog (project=FORJA, enxuta) e
        // team-mcp/Tasks (todas as tasks).
        //
        // ⚠️ CONVIVE com as três por enquanto — nada foi deletado nem redirecionado.
        // Remover implementação em uso é irreversível na prática, e a US-FORJA-006
        // exige que [W] veja qual sobrevive. Os 301 vêm na onda seguinte, com smoke.
        Route::get('/trabalho', [\Modules\Forja\Http\Controllers\TrabalhoController::class, 'index'])
            ->name('forja.trabalho');

        // Empresa de software (US-FORJA-030): a tarefa na tela e as abas ao lado da Lista. Tudo responde
        // 404 com a chave desligada; quem liga é o dono, em Ajustes. Nenhum caminho casa com
        // /{taskId}/{dossier,aprovar,rejeitar,fundir}: `desenvolvimento` e `tarefas` vêm antes, literais.
        Route::controller(\Modules\Forja\Http\Controllers\Desenvolvimento\TarefasController::class)->prefix('tarefas')->name('forja.tarefas.')->group(function (): void {
            Route::get('/fila', 'fila')->name('fila');
            Route::get('/planilha', 'baixar')->name('baixar');
            Route::post('/planilha', 'trazer')->name('trazer');
            Route::post('/parecidos', 'parecidos')->name('parecidos');
            Route::post('/parecidos-ia', 'parecidosPelaIa')->name('parecidos-ia');
            Route::post('/sugerir', 'sugerir')->name('sugerir');
            Route::post('/rascunho', 'rascunho')->name('rascunho');
            Route::post('/varias', 'mudarVarias')->name('varias');
            Route::post('/', 'criar')->name('criar');
            Route::get('/{id}', 'mostrar')->where('id', '[A-Za-z0-9_\-]+')->name('mostrar');
            Route::post('/{id}', 'mudar')->where('id', '[A-Za-z0-9_\-]+')->name('mudar');
            foreach (['comentar', 'conferir', 'devolver', 'aprovar', 'depender'] as $acao) {
                Route::post("/{id}/{$acao}", $acao)->where('id', '[A-Za-z0-9_\-]+')->name($acao);
            }
        });
        Route::controller(\Modules\Forja\Http\Controllers\Desenvolvimento\PainelController::class)->prefix('desenvolvimento')->name('forja.desenvolvimento.')->group(function (): void {
            Route::get('/horas/planilha', 'horasBaixar')->name('horas.baixar');
            Route::get('/clientes/{empresa}/relatorio', 'relatorioDoCliente')->whereNumber('empresa')->name('cliente.relatorio');
            Route::get('/{aba?}', 'index')->where('aba', '[a-z]+')->name('index');

            Route::post('/defeitos/{assinatura}/tarefa', 'defeitoVirarTarefa')->where('assinatura', '[0-9a-f]{40}')->name('defeitos.tarefa');
            Route::post('/defeitos/{assinatura}', 'defeitoAnotar')->where('assinatura', '[0-9a-f]{40}')->name('defeitos.anotar');
            Route::post('/ciclos', 'cicloAbrir')->name('ciclos.abrir');
            Route::post('/ciclos/{id}/tarefas', 'cicloEscolher')->whereNumber('id')->name('ciclos.escolher');
            Route::post('/ciclos/{id}/fechar', 'cicloFechar')->whereNumber('id')->name('ciclos.fechar');
            Route::post('/metas/ligar', 'metaLigar')->name('metas.ligar');
            Route::post('/metas/{id}', 'metaMarcar')->whereNumber('id')->name('metas.marcar');
            Route::post('/versoes', 'versaoPlanejar')->name('versoes.planejar');
            Route::post('/versoes/{id}/{acao}', 'versaoAcao')->whereNumber('id')
                ->whereIn('acao', ['incluir', 'tirar', 'conferir', 'publicar', 'liberar', 'desfazer', 'normalizou'])->name('versoes.acao');
            Route::post('/dias', 'diasFechar')->name('dias.fechar');
            Route::delete('/dias/{id}', 'diasAbrir')->whereNumber('id')->name('dias.abrir');
            Route::post('/novidades', 'novidadeSalvar')->name('novidades.salvar');
            Route::post('/novidades/reescrever', 'novidadeReescrever')->name('novidades.reescrever');
            Route::post('/novidades/da-versao/{versao}', 'novidadeDaVersao')->whereNumber('versao')->name('novidades.versao');
            Route::post('/novidades/{id}/{acao}', 'novidadeAcao')->whereNumber('id')->whereIn('acao', ['publicar', 'retirar', 'dispensar', 'atualizar'])->name('novidades.acao');
            Route::post('/horas/decidir', 'horaDecidir')->name('horas.decidir');
            Route::post('/horas/mes/{mes}', 'mesMudar')->where('mes', '20\d\d-(0[1-9]|1[0-2])')->name('horas.mes');
            Route::post('/horas/{id?}', 'horaSalvar')->whereNumber('id')->name('horas.salvar');
            Route::delete('/horas/{id}', 'horaApagar')->whereNumber('id')->name('horas.apagar');
            Route::post('/contratos/{empresa}', 'contratoSalvar')->whereNumber('empresa')->name('contratos.salvar');

            Route::post('/ajustes/recursos/{recurso}', 'recursoMudar')->where('recurso', '[a-z_]+')->name('ajustes.recurso');
            Route::post('/ajustes/numeros', 'numerosMudar')->name('ajustes.numeros');
            Route::post('/ajustes/pessoas/{id}', 'pessoaMudar')->whereNumber('id')->name('ajustes.pessoa');
            Route::post('/ajustes/pessoas/{id}/folga', 'folgaCriar')->whereNumber('id')->name('ajustes.folga');
            Route::delete('/ajustes/folgas/{id}', 'folgaApagar')->whereNumber('id')->name('ajustes.folga.apagar');
            Route::post('/ajustes/equipes/{id?}', 'equipeSalvar')->whereNumber('id')->name('ajustes.equipe');
            Route::post('/ajustes/regras/{id?}', 'regraSalvar')->whereNumber('id')->name('ajustes.regra');
            Route::delete('/ajustes/regras/{id}', 'regraApagar')->whereNumber('id')->name('ajustes.regra.apagar');
        });

        // Handoffs — o loop de design Cowork→Code (F1→F3) como TELA, não mais como
        // seção enterrada dentro da aba MCP (2026-08-08). Handoff é dado VIVO (com
        // `stale` e conflito de gate); a aba MCP é vitrine MOCKADA do contrato.
        // A projeção é a MESMA (ForjaMcpService) — nada de comportamento mudou.
        Route::get('/handoffs', [\Modules\Forja\Http\Controllers\ForjaController::class, 'handoffs'])
            ->name('forja.handoffs');

        Route::get('/aprovacoes', [\Modules\Forja\Http\Controllers\AprovacoesController::class, 'index'])
            ->name('forja.aprovacoes.index');
        Route::post('/aprovacoes/{taskId}/decidir', [\Modules\Forja\Http\Controllers\AprovacoesController::class, 'decidir'])
            ->where('taskId', '[A-Za-z0-9_\-]+')->name('forja.aprovacoes.decidir');

        // Roadmap Gantt — recebido do Modules/Jana em 2026-08-05.
        // ADR 0366 §D-B: "usa TaskCrudService/McpTask — é tasks, e tasks é Forja;
        // mandar pro Governance criaria a 3ª tela de roadmap". ADR 0367 D4 crava
        // "o Gantt vira aba da Forja".
        //
        // CONVIVE com /project-mgmt/roadmap (visão por quarter), NÃO o substitui:
        // a 0367 D7 diz que o quarter view "só sai quando o Gantt provar que
        // substitui (filtro por cycle efetivo + volume domado)" — e este porte é
        // 1:1, não domou volume nenhum. Por isso a rota é `roadmap-gantt`.
        //
        // 1 e 4 segmentos → não colidem com /{taskId}/* (2 segmentos).
        // Permissions `jana.mcp.tasks.read|write` PRESERVADAS (no construtor do
        // controller): renomear pra `forja.*` revogaria acesso em silêncio (ADR 0087).
        // FQCN obrigatório em rota nova (.claude/rules/routes.md) — as strings
        // legacy acima são grandfather, não modelo a copiar.
        Route::get('/roadmap-gantt', [\Modules\Forja\Http\Controllers\RoadmapGanttController::class, 'index'])
            ->name('forja.roadmap-gantt.index');
        Route::patch('/roadmap-gantt/tasks/{taskId}/schedule', [\Modules\Forja\Http\Controllers\RoadmapGanttController::class, 'updateSchedule'])
            ->name('forja.roadmap-gantt.schedule');

        // PR-7b (ADR 0283 · Fase 2) — levers do loop de handoff (re-disparar/devolver/
        // supersede) dos botões da aba MCP. Mesma mutação governada do tool MCP
        // handoff-lever (HandoffLeverService é a fonte única). 3 segmentos → não
        // colide com /{taskId}/* (2 segmentos).
        Route::post('/handoff/{slug}/lever', 'ForjaController@handoffLever')
            ->where('slug', '[A-Za-z0-9_\-]+')->name('forja.handoff.lever');

        // Triagem (aba 1) — dossiê do Analista (read-only) + ações [W] aprova.
        // Espelha /project-mgmt/triage/{id}/{dossier,aprovar,rejeitar,fundir} (PR-5a).
        // taskId aceita FORJA-150/identifier ou US-XXX legacy.
        Route::get('/{taskId}/dossier',   'ForjaController@dossier')
            ->where('taskId', '[A-Za-z0-9_\-]+')->name('forja.dossier');
        Route::post('/{taskId}/aprovar',  'ForjaController@aprovar')
            ->where('taskId', '[A-Za-z0-9_\-]+')->name('forja.aprovar');
        Route::post('/{taskId}/rejeitar', 'ForjaController@rejeitar')
            ->where('taskId', '[A-Za-z0-9_\-]+')->name('forja.rejeitar');
        Route::post('/{taskId}/fundir',   'ForjaController@fundir')
            ->where('taskId', '[A-Za-z0-9_\-]+')->name('forja.fundir');
    }
);

// O lado de quem usa o sistema: novidades, avisos, plano e nota. Todo usuário logado, só com a chave
// ligada para a empresa dele (LadoDoClienteController).
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'])
    ->prefix('novidades')->name('novidades.')->controller(\Modules\Forja\Http\Controllers\Desenvolvimento\LadoDoClienteController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/lidas', 'lidas')->name('lidas');
        Route::post('/plano/{item}', 'apoiar')->whereNumber('item')->name('apoiar');
        Route::post('/nota/{tarefa}', 'avaliar')->where('tarefa', '[A-Z0-9-]+')->name('avaliar');
    });

// ===========================================================================
// Admin do MCP — prefixo /ads (veio de Modules/ADS/Routes/web.php em 2026-07-31,
// incorporação do ADS pelo Governance, parte 5/7). Os 3 controllers JÁ moravam
// aqui desde a Fase 3.7 PR-1; o que faltava era a ROTA, que seguia hospedada no
// ADS — este arquivo passa a ser o único host, fechando o drift.
//
// URLs e names `/ads/admin/*` / `ads.admin.*` INALTERADOS — ADR 0087 (drift
// resolution SEM mover URL), reafirmado em governance/ghost-rename-map.json.
// Renomear quebraria em SILÊNCIO: as pages em Pages/ads/Admin/* chamam por string
// literal (`/ads/admin/...`, ZERO `route('ads.`), medido), há 6 permissions Spatie
// `ads.admin.skills.*` gravadas no banco e a chave `ads_module` em
// `package_details`. Rename de URL, se um dia acontecer, é decisão separada com 301.
//
// Prefixo `ads` (não `forja`) é deliberado e NÃO colide: o grupo que sobrou no ADS
// não registra mais nenhum `/admin/{tools,team-scopes,projects}`, e não há wildcard
// `/admin/{any}` de nenhum dos dois lados que pudesse capturar estes paths.
// ===========================================================================
Route::group(
    [
        'middleware' => ['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'],
        'prefix'     => 'ads',
    ],
    function () {
        // ---- Tool Registry — tools MCP internos ----------------------------
        Route::get('/admin/tools', [ToolsController::class, 'index'])
            ->name('ads.admin.tools.index');
        Route::post('/admin/tools/{name}/execute', [ToolsController::class, 'execute'])
            ->where('name', '[a-z0-9_\-\.]+')
            ->name('ads.admin.tools.execute');

        // ---- Team Scopes (caso Maiara: governance per-user × module) --------
        Route::get('/admin/team-scopes',         [TeamScopesController::class, 'index'])
            ->name('ads.admin.teamscopes.index');
        Route::post('/admin/team-scopes/grant',  [TeamScopesController::class, 'grant'])
            ->name('ads.admin.teamscopes.grant');
        Route::post('/admin/team-scopes/revoke', [TeamScopesController::class, 'revoke'])
            ->name('ads.admin.teamscopes.revoke');

        // ---- Projects (modelo [W]: Project → Parts → ADRs) -----------------
        // `whereNumber('id')` é aceite de US-ADS-004 — id não-numérico tem que
        // cair em 404 de ROTA, antes do controller (AdsProjectsRoutesContratoTest).
        Route::get('/admin/projects',                 [ProjectsController::class, 'index'])
            ->name('ads.admin.projects.index');
        Route::post('/admin/projects',                [ProjectsController::class, 'store'])
            ->name('ads.admin.projects.store');
        Route::get('/admin/projects/{id}',            [ProjectsController::class, 'show'])
            ->whereNumber('id')
            ->name('ads.admin.projects.show');
        Route::post('/admin/projects/{id}/decompose', [ProjectsController::class, 'decompose'])
            ->whereNumber('id')
            ->name('ads.admin.projects.decompose');

        // ---- Graph do KB + redirects legados -------------------------------
        // Recebidos na parte 6 (ADR 0363), quando `Modules/ADS/Routes/web.php`
        // foi deletado junto com o módulo. NÃO são do ADS, e por isso não podiam
        // morrer com ele:
        //   • `/ads/admin/graph` serve `Modules\KB\…\GraphController` e a page
        //     `Pages/ads/Admin/Graph.tsx` — módulo KB, vivo. A parte 5 levou
        //     tools/team-scopes/projects e deixou esta pra trás; deletar o ADS
        //     sem movê-la daria 404 numa tela viva de módulo sobrevivente.
        //     ERRATA (mesmo dia): o #5134 justificou isto dizendo que
        //     `/kb/graph` NÃO EXISTIA — falso, existe em Modules/KB/Http/
        //     routes.php (glob errado na medição: `Routes/` maiúsculo × o KB
        //     usa `Http/routes.php`). A conclusão não muda porque as telas são
        //     DIFERENTES: a do KB é fachada (closure sem props, /kb/graph/data
        //     devolve vazio — ver KbGraphContratoTest), esta tem 5 fontes reais.
        //   • os dois 301 pra /kb são compatibilidade de URL antiga (o KB
        //     duplicado saiu do ADS num PR anterior).
        // URL e name preservados — ADR 0087. Middlewares do grupo de origem
        // conferidos idênticos aos deste antes de mover.
        Route::get('/admin/graph', [GraphController::class, 'index'])
            ->name('ads.admin.graph.index');

        Route::redirect('/admin/kb', '/kb', 301);
        Route::redirect('/admin/kb/{slug}', '/kb', 301)
            ->where('slug', '[A-Za-z0-9\-_\.]+');
    }
);

// ===========================================================================
// Motor de decisão (ADR 0496) — /forja/motor, a tela do DONO da empresa
// ===========================================================================
// Fora do grupo do time de propósito: quem entra aqui é o dono de qualquer
// empresa (papel Admin#<empresa>), não só quem tem `jana.mcp.usage.all`. A
// checagem de dono fica no controller. Dado por empresa, filtrado pela sessão.
Route::group(
    [
        'middleware' => ['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'],
        'prefix'     => 'forja/motor',
    ],
    function () {
        Route::get('/', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'index'])
            ->name('forja.motor.index');
        Route::post('/{tarefa}/decidir', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'decidir'])
            ->whereNumber('tarefa')->name('forja.motor.decidir');
        // "Decidir eu mesmo" (UC-JUNICA-86): o dono tira a tarefa de quem responde pela área.
        Route::post('/{tarefa}/pegar', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'pegar'])
            ->whereNumber('tarefa')->name('forja.motor.pegar');
        // Quem responde por cada área (ADR 0506): só o dono escolhe; a pessoa passa a decidir as tarefas da área.
        Route::post('/responsaveis', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'responsaveis'])
            ->name('forja.motor.responsaveis');
        // Cartão do motor dentro do título a receber da Visão Unificada do financeiro (só leitura).
        Route::get('/titulo/{titulo}/cartao', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'cartaoDoTitulo'])
            ->whereNumber('titulo')->name('forja.motor.titulo.cartao');
        // Onda D: os cartões completos que a tela do trabalho (venda, orçamento, OS) mostra para o dono
        // decidir ali mesmo; a decisão vai pelo /{tarefa}/decidir de sempre.
        Route::get('/cartoes-do-trabalho', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'cartoesDoTrabalho'])
            ->name('forja.motor.cartoes-do-trabalho');
        // Pergunte ao motor: responde por regra, nunca decide nem muda configuração (ADR 0496 item 3).
        Route::post('/conversa', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'conversar'])
            ->name('forja.motor.conversa');
        // Aprovar várias de uma vez: cada item conferido sozinho pelo hash do que o dono viu.
        Route::post('/lote', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'lote'])
            ->name('forja.motor.lote');
        // Pausa geral do motor na empresa: em pausa nada sai, nem o que já foi aprovado.
        Route::post('/pausa', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'pausa'])
            ->name('forja.motor.pausa');
        // Liga/desliga o envio de mensagens ao cliente da empresa (ADR 0497).
        Route::post('/envio', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'envio'])
            ->name('forja.motor.envio');
        // Liga/desliga o envio de recados a fornecedores, funcionários ou parceiros (uma chave por tipo, onda B).
        Route::post('/envio-pessoas', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'envioPessoas'])
            ->name('forja.motor.envio-pessoas');
        // Recado com mais de uma pessoa possível: o dono escolhe no cartão para quem vai, antes de aprovar.
        Route::post('/{tarefa}/destinatario', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'escolherDestinatario'])
            ->whereNumber('tarefa')->name('forja.motor.destinatario');
        // Recado aprovado que não saiu: volta à fila para outra pessoa das opções (UC-JUNICA-79).
        Route::post('/{tarefa}/outro-contato', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'outroContato'])
            ->whereNumber('tarefa')->name('forja.motor.outro-contato');
        // Liga/desliga o aviso diário ao dono no celular, com o link da tela do celular (fase 4).
        Route::post('/aviso-celular', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'avisoCelular'])
            ->name('forja.motor.aviso-celular');
        // O dono confirma o celular que a tela já trouxe (sem formulário).
        Route::post('/aviso-celular/celular', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'confirmarCelular'])
            ->name('forja.motor.aviso-celular.celular');
        // Regras do dono por cliente: não cobrar, tom da mensagem.
        Route::post('/regras-cliente', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'salvarRegraCliente'])
            ->name('forja.motor.regras-cliente.salvar');
        Route::delete('/regras-cliente/{regra}', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'removerRegraCliente'])
            ->whereNumber('regra')->name('forja.motor.regras-cliente.remover');
        // Regra de envio sem perguntar, dentro dos limites do dono (ADR 0498).
        Route::post('/regras-envio', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'salvarRegraEnvio'])
            ->name('forja.motor.regras-envio.salvar');
        // Onda B: desfazer a aprovação nos primeiros minutos (um cartão ou o lote inteiro).
        Route::post('/{tarefa}/desfazer', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'desfazer'])
            ->whereNumber('tarefa')->name('forja.motor.desfazer');
        Route::post('/lote/{lote}/desfazer', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'desfazerLote'])
            ->whereUuid('lote')->name('forja.motor.lote.desfazer');
        // Artefatos (tela única da Jana, UC-JUNICA-54): abrir o artefato tira o "Novo".
        Route::post('/artefatos/{trabalho}/aberto', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'artefatoAberto'])
            ->whereNumber('trabalho')->name('forja.motor.artefato.aberto');
        // Corrigir (UC-JUNICA-60): a correção vira uma versão nova; a anterior fica.
        Route::post('/artefatos/{trabalho}/corrigir', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'artefatoCorrigir'])
            ->whereNumber('trabalho')->name('forja.motor.artefato.corrigir');
        // Pedir uma mudança (UC-JUNICA-61): vira tarefa da Jana, que volta como versão nova.
        Route::post('/artefatos/{trabalho}/mudanca', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'artefatoMudanca'])
            ->whereNumber('trabalho')->name('forja.motor.artefato.mudanca');
        // "Você deixou para depois" (tela única da Jana, UC-JUNICA-43): o cartão parqueado volta agora.
        Route::post('/{tarefa}/trazer', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'trazerDeVolta'])
            ->whereNumber('tarefa')->name('forja.motor.trazer');
        // "Agora não" numa sugestão da Jana (tela única, UC-JUNICA-72): some por uma semana.
        Route::post('/sugestoes/{chave}/agora-nao', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'agoraNaoSugestao'])
            ->where('chave', '[a-z_]{1,40}')->name('forja.motor.sugestao.agora-nao');
        // Onda B: degrau de confiança por tipo de tarefa. Só o dono muda; o motor só sugere.
        Route::post('/degraus', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'salvarDegrau'])
            ->name('forja.motor.degraus.salvar');
        Route::post('/degraus/sugestao', [\Modules\Forja\Http\Controllers\Motor\MotorController::class, 'dispensarSugestaoDegrau'])
            ->name('forja.motor.degraus.sugestao');
        // Gerente (onda B): tarefas do gerente e lembretes, rotinas e vigias do dono (criar é só pela conversa).
        // Página "Tarefas" do gerente: lista em seções (precisa de você, trabalhando, parado, feito) e o detalhe.
        Route::get('/tarefas', [\Modules\Forja\Http\Controllers\Motor\GerenteController::class, 'tarefas'])
            ->name('forja.motor.gerente.tarefas');
        Route::post('/gerente/trabalhos/{trabalho}/feito', [\Modules\Forja\Http\Controllers\Motor\GerenteController::class, 'trabalhoFeito'])
            ->whereNumber('trabalho')->name('forja.motor.gerente.trabalho.feito');
        Route::post('/gerente/trabalhos/{trabalho}/parar', [\Modules\Forja\Http\Controllers\Motor\GerenteController::class, 'trabalhoParar'])
            ->whereNumber('trabalho')->name('forja.motor.gerente.trabalho.parar');
        Route::post('/gerente/trabalhos/{trabalho}/retomar', [\Modules\Forja\Http\Controllers\Motor\GerenteController::class, 'trabalhoRetomar'])
            ->whereNumber('trabalho')->name('forja.motor.gerente.trabalho.retomar');
        Route::post('/gerente/trabalhos/{trabalho}/orientar', [\Modules\Forja\Http\Controllers\Motor\GerenteController::class, 'trabalhoOrientar'])
            ->whereNumber('trabalho')->name('forja.motor.gerente.trabalho.orientar');
        Route::post('/gerente/trabalhos/{trabalho}/assumir', [\Modules\Forja\Http\Controllers\Motor\GerenteController::class, 'trabalhoAssumir'])
            ->whereNumber('trabalho')->name('forja.motor.gerente.trabalho.assumir');
        Route::post('/gerente/trabalhos/{trabalho}/devolver', [\Modules\Forja\Http\Controllers\Motor\GerenteController::class, 'trabalhoDevolver'])
            ->whereNumber('trabalho')->name('forja.motor.gerente.trabalho.devolver');
        Route::post('/gerente/rotinas/{rotina}/pausar', [\Modules\Forja\Http\Controllers\Motor\GerenteController::class, 'rotinaPausar'])
            ->whereNumber('rotina')->name('forja.motor.gerente.rotina.pausar');
        Route::post('/gerente/rotinas/{rotina}/retomar', [\Modules\Forja\Http\Controllers\Motor\GerenteController::class, 'rotinaRetomar'])
            ->whereNumber('rotina')->name('forja.motor.gerente.rotina.retomar');
        Route::post('/gerente/rotinas/{rotina}/confirmar', [\Modules\Forja\Http\Controllers\Motor\GerenteController::class, 'rotinaConfirmar'])
            ->whereNumber('rotina')->name('forja.motor.gerente.rotina.confirmar');
        Route::delete('/gerente/rotinas/{rotina}', [\Modules\Forja\Http\Controllers\Motor\GerenteController::class, 'rotinaApagar'])
            ->whereNumber('rotina')->name('forja.motor.gerente.rotina.apagar');
        // Conferência das cobranças: títulos a receber suspeitos, que o motor não cobra até o dono conferir.
        // É das contas da empresa inteira: todas as rotas do ConferenciaController levam SoComTodasAsContas (US-FIN-102).
        Route::get('/conferencia', [\Modules\Forja\Http\Controllers\Motor\ConferenciaController::class, 'index'])
            ->middleware(SoComTodasAsContas::class)->name('forja.motor.conferencia');
        Route::post('/conferencia/{titulo}', [\Modules\Forja\Http\Controllers\Motor\ConferenciaController::class, 'marcar'])
            ->whereNumber('titulo')->middleware(SoComTodasAsContas::class)->name('forja.motor.conferencia.marcar');
        // O financeiro digita o celular do cliente na linha "Cliente sem celular" (contacts.mobile).
        Route::post('/conferencia/{titulo}/celular', [\Modules\Forja\Http\Controllers\Motor\ConferenciaController::class, 'celular'])
            ->whereNumber('titulo')->middleware(SoComTodasAsContas::class)->name('forja.motor.conferencia.celular');
        // Decisão [W] 2026-12-14: valor de título mudado pelo financeiro espera o dono confirmar.
        Route::post('/valor-pendente/{pendencia}/confirmar', [\Modules\Forja\Http\Controllers\Motor\ConferenciaController::class, 'confirmarValor'])
            ->whereNumber('pendencia')->middleware(SoComTodasAsContas::class)->name('forja.motor.valor-pendente.confirmar');
        Route::post('/valor-pendente/{pendencia}/recusar', [\Modules\Forja\Http\Controllers\Motor\ConferenciaController::class, 'recusarValor'])
            ->whereNumber('pendencia')->middleware(SoComTodasAsContas::class)->name('forja.motor.valor-pendente.recusar');
        // Onda C: memória do dono e motivo do não. "O que o gerente sabe de você": só o dono anota,
        // muda, apaga e confirma ou descarta palpite. Item: m<id> (memória) ou rc<id> (regra do cliente).
        Route::post('/memoria', [\Modules\Forja\Http\Controllers\Motor\MemoriaController::class, 'lembrar'])
            ->name('forja.motor.memoria.lembrar');
        Route::post('/memoria/ja-falei-dias', [\Modules\Forja\Http\Controllers\Motor\MemoriaController::class, 'diasJaFalei'])
            ->name('forja.motor.memoria.ja-falei-dias');
        Route::patch('/memoria/{item}', [\Modules\Forja\Http\Controllers\Motor\MemoriaController::class, 'editar'])
            ->where('item', '(m|rc)[0-9]+')->name('forja.motor.memoria.editar');
        Route::delete('/memoria/{item}', [\Modules\Forja\Http\Controllers\Motor\MemoriaController::class, 'apagar'])
            ->where('item', '(m|rc)[0-9]+')->name('forja.motor.memoria.apagar');
        Route::post('/memoria/{item}/confirmar', [\Modules\Forja\Http\Controllers\Motor\MemoriaController::class, 'confirmar'])
            ->where('item', 'm[0-9]+')->name('forja.motor.memoria.confirmar');
        Route::post('/memoria/{item}/descartar', [\Modules\Forja\Http\Controllers\Motor\MemoriaController::class, 'descartar'])
            ->where('item', 'm[0-9]+')->name('forja.motor.memoria.descartar');
        // Onda C: o gerente escreve do jeito do dono (US-FORJA-016). Aprender é sozinho, pelas edições nos
        // cartões; aqui o dono esquece um traço ou recomeça tudo. Só o dono da empresa.
        Route::post('/jeito/{traco}/esquecer', [\Modules\Forja\Http\Controllers\Motor\JeitoDeEscreverController::class, 'esquecer'])
            ->whereNumber('traco')->name('forja.motor.jeito.esquecer');
        Route::post('/jeito/recomecar', [\Modules\Forja\Http\Controllers\Motor\JeitoDeEscreverController::class, 'recomecar'])
            ->name('forja.motor.jeito.recomecar');
        // Onda C: trabalho longo em segundo plano (US-FORJA-017). Pedir é pela conversa; parar e
        // retomar são os da tarefa do gerente (acima). Aqui: cancelar de vez (só o dono).
        Route::post('/gerente/trabalhos/{trabalho}/cancelar', [\Modules\Forja\Http\Controllers\Motor\TrabalhoLongoController::class, 'cancelar'])
            ->whereNumber('trabalho')->name('forja.motor.gerente.trabalho.cancelar');
        // Onda C: e-mail e agenda do dono (US-FORJA-018). O gerente só LÊ (OAuth de leitura); só o dono conecta.
        // O retorno é a URL que o administrador cadastra no Google Cloud e no Azure.
        Route::post('/email-agenda/aviso', [\Modules\Forja\Http\Controllers\Motor\EmailEAgendaController::class, 'aviso'])
            ->name('forja.motor.email-agenda.aviso');
        Route::post('/email-agenda/{provedor}/conectar', [\Modules\Forja\Http\Controllers\Motor\EmailEAgendaController::class, 'conectar'])
            ->whereIn('provedor', ['google', 'microsoft'])->name('forja.motor.email-agenda.conectar');
        Route::get('/email-agenda/{provedor}/retorno', [\Modules\Forja\Http\Controllers\Motor\EmailEAgendaController::class, 'retorno'])
            ->whereIn('provedor', ['google', 'microsoft'])->name('forja.motor.email-agenda.retorno');
        Route::delete('/email-agenda/{provedor}', [\Modules\Forja\Http\Controllers\Motor\EmailEAgendaController::class, 'desconectar'])
            ->whereIn('provedor', ['google', 'microsoft'])->name('forja.motor.email-agenda.desconectar');
    }
);

// ===========================================================================
// Motor de decisão — tela do CELULAR do dono (/forja/motor/celular, fase 4)
// ===========================================================================
// Fora do grupo `auth` de propósito: o dono chega pelo link do aviso, sem login longo.
// `entrar` é a rota ASSINADA (empresa + usuário na URL, 12 h; trocar qualquer um = 403) e não
// faz login no sistema: grava na sessão uma permissão que SÓ estas rotas leem
// (Services/Motor/Celular/LinkDoCelular). As outras telas continuam pedindo login.
// O controller confere a permissão (ou o dono logado) e o dono em todo pedido.
Route::group(
    [
        'middleware' => ['web', 'throttle:60,1'],
        'prefix'     => 'forja/motor/celular',
    ],
    function () {
        Route::get('/entrar/{business}/{user}', [\Modules\Forja\Http\Controllers\Motor\CelularController::class, 'entrar'])
            ->whereNumber(['business', 'user'])->middleware('signed')->name('forja.motor.celular.entrar');
        Route::get('/', [\Modules\Forja\Http\Controllers\Motor\CelularController::class, 'tela'])
            ->name('forja.motor.celular');
        Route::post('/{tarefa}/decidir', [\Modules\Forja\Http\Controllers\Motor\CelularController::class, 'decidirNoCelular'])
            ->whereNumber('tarefa')->name('forja.motor.celular.decidir');
        // "Aprovar todos": o mesmo lote da tela do computador, item por item pelo hash visto.
        Route::post('/lote', [\Modules\Forja\Http\Controllers\Motor\CelularController::class, 'aprovarTodos'])
            ->name('forja.motor.celular.lote');
        // Onda B: desfazer pelo celular nos primeiros minutos (um cartão ou o lote inteiro).
        Route::post('/{tarefa}/desfazer', [\Modules\Forja\Http\Controllers\Motor\CelularController::class, 'desfazerNoCelular'])
            ->whereNumber('tarefa')->name('forja.motor.celular.desfazer');
        Route::post('/lote/{lote}/desfazer', [\Modules\Forja\Http\Controllers\Motor\CelularController::class, 'desfazerLoteNoCelular'])
            ->whereUuid('lote')->name('forja.motor.celular.lote.desfazer');
    }
);
