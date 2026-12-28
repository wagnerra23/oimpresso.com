<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rotas do módulo Copiloto
|--------------------------------------------------------------------------
|
| Padrão UltimatePOS (ref.: Modules/PontoWr2/Http/routes.php).
| Chat é o entry-point do módulo (ver adr/arq/0002). Rota raiz abre o chat.
|
*/

// ===========================================================================
// 1) Rotas web — prefixo /ia (canon ADR 0180 sidebar v3 — label "IA" no topo)
// ===========================================================================
// D8.a (Wave 14 governance v3) — throttle:120,1 por user (auth) reforça defesa
// abuse contra rotas Jana mesmo já sendo Tailscale-only no CT 100. 120 req/min
// é folgado pra UX chat real (mensagens + sugestões + sidebar polling) e ainda
// bloqueia bot scraping. Rotas SSE/stream pesadas têm throttle agressivo extra
// inline abaixo (60,1). Referência: ADR 0093 + segurança fail-secure.
//
// Rename /jana → /ia (Wagner 2026-05-22, ADR 0180 vertical-slice IA piloto):
// label do sidebar v3 é "IA" → URL casa. Route names `jana.*` preservados
// (route('jana.x') resolve automático pro novo prefix). Redirect 301
// /jana/* → /ia/* no fim deste arquivo cobre bookmarks externos.
// ── `can:jana.access` — a permissão que EXISTIA e não valia nada (2026-07-27) ──
// Medido antes de ligar: as 5 permissões da Jana estavam DECLARADAS em 3 lugares
// (Resources/permissions.php · DataController::user_permissions · topnav.php) e
// aplicadas em ZERO. O grupo `/ia` não tinha `can:` nenhum; `'can' => 'jana.chat'`
// no topnav só ESCONDE o item do menu. Quem soubesse a URL entrava.
//
// O que já protegia (e segue protegendo — isto não substitui nada):
//   · `business_id` scope (Tier 0, ADR 0093) — nada cruza empresa;
//   · dono-da-conversa: `abort_unless($conversa->user_id === auth()->id(), 403)`
//     em 4 pontos do ChatController — ninguém lê a conversa de outro, nem admin.
// O que faltava é o que [W] pediu: o NÍVEL do usuário controlar o acesso.
//
// ⚠️ ALCANCE HONESTO — isto NÃO afeta o dono do negócio. `Gate::before` em
// app/Providers/AuthServiceProvider.php:34-47 devolve `true` em qualquer ability
// pra quem tem `Admin#{business_id}`. Larissa é admin da biz=4 → passa aqui e em
// qualquer permissão futura. Permissão de IA só morde FUNCIONÁRIO.
//
// ⚠️ ROLLOUT — `jana.access` nasce `default => false` no registry. Marcar nos papéis
// (UI /roles/{id}/edit) vem ANTES do merge deste PR, senão funcionária sem o
// checkbox perde a Jana no instante do deploy.
Route::group(
    [
        'middleware' => ['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', 'throttle:120,1', 'can:jana.access'],
        'prefix'     => 'ia',
        'namespace'  => 'Modules\Jana\Http\Controllers',
    ],
    function () {
        // ---- Painel — a RAIZ do módulo (onda 3 da fusão, US-COPI-148) -------
        // Era `/ia/dashboard`. Mudou pra cá porque o Painel JÁ ERA o destino
        // pós-login: `routes/web.php` fazia `/home → redirect('/ia/dashboard')`.
        // Alinhar a URL com o que já acontecia custa 1 hop a menos por login e
        // não inverte produto. `/ia/dashboard` vira 301 (bloco 1.b).
        //
        // FQCN obrigatório em rota nova (.claude/rules/routes.md): string
        // 'Controller@method' quebra `route:cache` com ReflectionException.
        Route::get('/', [\Modules\Jana\Http\Controllers\IndexController::class, 'index'])
            ->name('jana.index');

        // ---- Conversa (o chat) ---------------------------------------------
        // Era a raiz `/ia`. O comentário antigo dizia "entry-point do módulo,
        // adr/arq/0002" — isso deixou de valer em 2026-05-25, quando [W] promoveu
        // o Dashboard a destino pós-login; só a URL não tinha acompanhado.
        //
        // ⚠️ E isso DEIXOU DE VALER em 2026-09-08: [W] mandou o pós-login pra
        // Visão geral (`/dashboard-legacy`) pra TODO MUNDO, então `/home` não
        // aponta mais pra cá. `/ia` segue de pé, com o gate abaixo intacto, e
        // é o primeiro item do sidebar — só não é mais a porta de entrada.
        // O parágrafo acima fica como está: era verdade entre 05-25 e 09-08.
        // `jana.chat.index` PRESERVADO como nome: é o que DataController:192 usa,
        // e renomear route name quebra `route()` de terceiros em silêncio.
        Route::get('/conversa', [\Modules\Jana\Http\Controllers\ChatController::class, 'index'])
            ->name('jana.chat.index');

        // ---- Conectar meu Claude (US-COPI-155) — só o dono, só as conexões dele ----
        Route::get('/conectar-claude', [\Modules\Jana\Http\Controllers\ConectarClaudeController::class, 'index'])
            ->name('jana.conectar-claude.index');
        Route::post('/conectar-claude', [\Modules\Jana\Http\Controllers\ConectarClaudeController::class, 'conectar'])
            ->middleware('throttle:10,1')->name('jana.conectar-claude.conectar');
        Route::delete('/conectar-claude/{id}', [\Modules\Jana\Http\Controllers\ConectarClaudeController::class, 'desligar'])
            ->whereNumber('id')->name('jana.conectar-claude.desligar');

        // ---- Configurações dos módulos conectados (ADR 0501) ----------------
        // A permissão é a do módulo dono, conferida em ModulosConectados.
        Route::post('/modulos/{modulo}/ajustes/{ajuste}', [\Modules\Jana\Http\Controllers\ModulosController::class, 'salvar'])
            ->where(['modulo' => '[A-Za-z]+', 'ajuste' => '[a-z0-9_]+'])
            ->name('jana.modulos.ajustes.salvar');

        // ---- Tela única (RUNBOOK-tela-unica, etapa 2) ------------------------
        // Conversa no centro; Tarefas, Metas e Ajustes ao lado. Com a chave da empresa
        // desligada (padrão) volta para o Painel. Só troca a raiz `/ia` na etapa 8.
        //
        // As ESCRITAS daqui (ler foto de nota com a IA, criar/apagar assunto, esquecer
        // combinado, descartar rascunho, linha do "mudou ao lado" e o desfazer) exigem
        // `can:jana.chat`, a mesma permissão de conversar: escrevem na conversa ou mandam
        // conteúdo ao modelo. Leituras seguem com `jana.access`. Auditoria Jana
        // 2026-12-22, lote L2, P4.3.
        Route::get('/unica', [\Modules\Jana\Http\Controllers\TelaUnicaController::class, 'index'])
            ->name('jana.unica');
        Route::get('/unica/trabalhos', [\Modules\Jana\Http\Controllers\TelaUnicaController::class, 'trabalhos'])
            ->name('jana.unica.trabalhos');
        // Registro de um módulo ao lado da conversa (ADR 0501). A permissão é a do módulo dono.
        Route::get('/unica/ficha/{tipo}/{id}', [\Modules\Jana\Http\Controllers\TelaUnicaController::class, 'ficha'])
            ->where(['tipo' => '[a-z_]+', 'id' => '[0-9]{1,18}'])
            ->name('jana.unica.ficha');
        // Foto de nota (UC-JUNICA-65): a Jana lê e a conta a pagar abre preenchida ao lado. Nada é gravado aqui.
        Route::post('/unica/nota', [\Modules\Jana\Http\Controllers\TelaUnicaController::class, 'lerNota'])
            ->middleware(['can:jana.chat', 'throttle:10,1'])->name('jana.unica.nota');
        // Descartar o rascunho que a Jana preencheu numa tela ao lado (UC-JUNICA-34). Só o da própria
        // pessoa, na própria empresa; não muda o registro.
        Route::post('/unica/rascunhos/{id}/descartar', [\Modules\Jana\Http\Controllers\TelaUnicaController::class, 'descartarRascunho'])
            ->where(['id' => '[0-9]{1,18}'])
            ->middleware('can:jana.chat')
            ->name('jana.unica.rascunho.descartar');
        // Assuntos (UC-JUNICA-55): cada pessoa cria e apaga os dela; os de partida vêm dos módulos.
        Route::post('/unica/assuntos', [\Modules\Jana\Http\Controllers\TelaUnicaController::class, 'criarAssunto'])
            ->middleware(['can:jana.chat', 'throttle:30,1'])->name('jana.unica.assuntos.criar');
        Route::delete('/unica/assuntos/{id}', [\Modules\Jana\Http\Controllers\TelaUnicaController::class, 'apagarAssunto'])
            ->whereNumber('id')->middleware('can:jana.chat')->name('jana.unica.assuntos.apagar');
        // "O que combinamos aqui" (UC-JUNICA-56): esquecer um combinado do assunto.
        Route::delete('/unica/assuntos/{id}/combinados/{indice}', [\Modules\Jana\Http\Controllers\TelaUnicaController::class, 'esquecerCombinado'])
            ->whereNumber(['id', 'indice'])->middleware('can:jana.chat')->name('jana.unica.assuntos.combinado.esquecer');
        // UC-JUNICA-34: dos registros abertos ao lado, os que têm rascunho da Jana sem salvar (pergunta antes de sair).
        Route::post('/unica/rascunhos/abertos', [\Modules\Jana\Http\Controllers\TelaUnicaController::class, 'rascunhosAbertos'])
            ->middleware('throttle:60,1')
            ->name('jana.unica.rascunhos.abertos');
        // Procurar conversas: título e mensagens, só as da própria pessoa (UC-JUNICA-21).
        Route::get('/unica/conversas/busca', [\Modules\Jana\Http\Controllers\TelaUnicaController::class, 'buscarConversas'])
            ->middleware('throttle:60,1')
            ->name('jana.unica.conversas.busca');
        // UC-JUNICA-33: salvou na tela ao lado, a conversa recebe a linha do que mudou.
        Route::post('/unica/conversas/{id}/mudou-ao-lado', [\Modules\Jana\Http\Controllers\TelaUnicaController::class, 'mudouAoLado'])
            ->whereNumber('id')->middleware('can:jana.chat')->name('jana.unica.mudou-ao-lado');
        // UC-JUNICA-38: "Desfazer" na conversa, até o tempo que o módulo dá depois do Salvar.
        Route::post('/unica/conversas/{id}/desfazer-ao-lado', [\Modules\Jana\Http\Controllers\TelaUnicaController::class, 'desfazerAoLado'])
            ->whereNumber('id')->middleware(['can:jana.chat', 'throttle:30,1'])->name('jana.unica.desfazer-ao-lado');

        // ---- Cockpit — DESATIVADO na onda 3, arquivo removido na onda 4 ------
        // O `ChatController@cockpit` renderizava `Jana/Cockpit`, que responde MOCK
        // em rota live (`startMockStream`, Cockpit.tsx:707/780 — é a US-COPI-123,
        // p0 aberta). A onda 4 apaga a Page e o método; aqui só paramos de servir
        // o mock. 301 pro Painel no bloco 1.b — o Painel entrega a mesma
        // capacidade (brief · KPIs · análises · ações) com dado real.

        // ---- Painel Analista IA — REMOVIDO 2026-08-06 [W] (onda 1 da fusão
        //      das telas da Jana). Era um hub de 3 links + `buildMockPayload()`;
        //      a capacidade real (brief · KPIs · análises · ações) já vive em
        //      /ia/dashboard, alimentada por SellsCockpitAggregator com dado de
        //      verdade — o Painel era a versão mock dela. Redirect 301 no bloco
        //      do fim deste arquivo. Medido antes de apagar: 0 hits no ledger
        //      governance/route-hits.json (janela 30d) e o link `/ia/chat` do
        //      próprio hub apontava pra rota inexistente.
        // ── `can:jana.chat` — CONVERSAR é permissão própria (UC-JPERM-02, [W] 2026-09-23) ──
        // `jana.access` abre a área (e a tela da conversa, pra LER o histórico próprio);
        // escrever — criar conversa, mandar mensagem, renomear, aceitar sugestão — exige
        // `jana.chat`. Declarada no registry desde sempre e aplicada em ZERO rotas até aqui
        // (medido 2026-09-23). Rollout medido em prod no mesmo dia: o único papel com
        // `jana.access` já tinha `jana.chat` → ninguém perde acesso no deploy.
        // Dono de negócio passa pelo `Gate::before` (Admin#{biz}), como no `jana.access`.
        Route::post('/conversas',                          'ChatController@criarConversa')
            ->middleware('can:jana.chat')
            ->name('jana.conversas.store');
        // Atalho GET — link "Nova conversa" da sidebar (UX Wagner 2026-05-08).
        // Cria conversa e redireciona pro /conversas/{id}. Antes era 404.
        Route::get('/conversas/nova',                      'ChatController@novaConversa')
            ->middleware('can:jana.chat')
            ->name('jana.conversas.nova');
        Route::get('/conversas/{id}',                      'ChatController@show')->name('jana.conversas.show');
        Route::post('/conversas/{id}/mensagens',           'ChatController@send')
            ->middleware(['can:jana.chat', 'throttle:60,1'])
            ->name('jana.conversas.mensagens.store');
        // Streaming SSE — UX token-por-token (versão preferencial pelo frontend)
        // D8.a — throttle 60,1 extra (mais agressivo que group 120,1) porque
        // cada mensagem chama LLM (custo R$ + latência). 1 msg/seg sustained
        // é mais que suficiente pra UX humana e bloqueia abuso de tokens.
        Route::post('/conversas/{id}/mensagens/stream',    'ChatController@sendStream')
            ->middleware(['can:jana.chat', 'throttle:60,1'])
            ->name('jana.conversas.mensagens.stream');
        Route::patch('/conversas/{id}',                    'ChatController@updateConversa')
            ->middleware('can:jana.chat')
            ->name('jana.conversas.update');
        Route::post('/sugestoes/{id}/escolher',            'ChatController@escolher')
            ->middleware('can:jana.chat')
            ->name('jana.sugestoes.escolher');
        Route::post('/sugestoes/{id}/rejeitar',            'ChatController@rejeitar')
            ->middleware('can:jana.chat')
            ->name('jana.sugestoes.rejeitar');

        // ---- Dashboard — virou a raiz `/ia` na onda 3; 301 no bloco 1.b -----
        // O route name `jana.dashboard.index` some junto. Consumidor de código
        // era UM só (`DataController.php:204`, medido) e foi atualizado no mesmo
        // PR; `governance/route-hits.json` registrava 4 hits (último 2026-07-25),
        // que o 301 preserva.

        // ---- JANA Pro — paywall/upgrade cliente-facing (ADR 0140) ----------
        // Tela de ativação do plano Pro. Qualquer usuário auth do business (o
        // grupo /ia já exige auth). Distinta de Admin\JanaProController (preview
        // JSON superadmin). Tradução F3 do design aprovado `Jana Pro - Paywall CC`.
        // Billing real (Asaas) = Sprint JANA-B; a tela registra o pedido e a plataforma liga.
        Route::get('/pro',                                 'ProController@index')->name('jana.pro.index');
        Route::post('/pro/pedido',                         'ProController@pedir')->name('jana.pro.pedir');
        Route::delete('/pro/pedido',                       'ProController@desistir')->name('jana.pro.desistir');

        // ---- Metas CRUD ----------------------------------------------------
        Route::resource('/metas',                          'MetasController', ['names' => [
            'index'   => 'jana.metas.index',
            'create'  => 'jana.metas.create',
            'store'   => 'jana.metas.store',
            'show'    => 'jana.metas.show',
            'edit'    => 'jana.metas.edit',
            'update'  => 'jana.metas.update',
            'destroy' => 'jana.metas.destroy',
        ]])
            // ── `can:jana.metas.manage` — meta é LEITURA sem ela (UC-JPERM-03, [W] 2026-09-23)
            // Ler (index/show) segue com `jana.access`; o que escreve — e os forms que só
            // servem pra escrever — exige a permissão `medium`. Mesmo rollout medido do
            // `jana.chat` acima: ninguém perde acesso no deploy.
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'can:jana.metas.manage');
        Route::post('/metas/{id}/reapurar',                'MetasController@reapurar')
            ->middleware('can:jana.metas.manage')
            ->name('jana.metas.reapurar');

        // ---- Períodos (aninhado em meta) -----------------------------------
        Route::resource('/metas.periodos',                 'PeriodosController', ['only' => ['store', 'update', 'destroy']])
            ->middleware('can:jana.metas.manage');

        // ---- Fontes (aninhado em meta, permissão restrita) -----------------
        // FontesController migrado pra Modules/KB em Fase 3.7 (drift resolution).
        // URL mantém /copiloto/metas/{id}/fonte.
        Route::get('/metas/{id}/fonte',                    [\Modules\KB\Http\Controllers\FontesController::class, 'show'])->name('jana.fontes.show');
        Route::patch('/metas/{id}/fonte',                  [\Modules\KB\Http\Controllers\FontesController::class, 'update'])
            ->middleware('can:jana.metas.manage')
            ->name('jana.fontes.update');

        // ---- Ações sugeridas do Painel (HITL) -------------------------------
        // Ordem 1 do `Index-visual-comparison.md`: até 2026-08-18 todo CTA da
        // seção "Ações que … sugere" era decorativo. Estas 2 rotas são o backend
        // que aquela linha declarava como trava.
        //
        // ESCOPO: prévia + registro da aprovação. O DISPARO (WhatsApp/e-mail) e a
        // fila `/ia/acoes` são PR próprio — por isso o CTA diz "Revisar".
        //
        // FQCN obrigatório em rota nova (.claude/rules/routes.md): string
        // 'Controller@method' quebra `route:cache` com ReflectionException.
        // Fila `/ia/acoes` (2026-09-02) — a 4ª aba da paridade com o protótipo
        // (`jana-merge.jsx` §JmTabs · `jana-telas-novas.jsx` §JmAcoesFila). Lista as 5
        // ações de `AcaoHitlService::ACOES` com prévia do SERVIDOR + recibo da aprovação.
        // O DISPARO continua PR próprio — o CTA segue "Revisar".
        Route::get('/acoes',                               [\Modules\Jana\Http\Controllers\AcaoHitlController::class, 'index'])->name('jana.acoes.index');
        Route::get('/acoes/{acao}/previa',                 [\Modules\Jana\Http\Controllers\AcaoHitlController::class, 'previa'])->name('jana.acoes.previa');
        // Aprovar tem permissão PRÓPRIA (`jana.acoes.aprovar`, auditoria Jana 2026-12-22,
        // P4.2): hoje só registra o recibo, mas quando o disparo for ligado esta aprovação
        // vira o gate do envio ao cliente. Ver e prever seguem com `jana.access`.
        Route::post('/acoes/{acao}/aprovar',               [\Modules\Jana\Http\Controllers\AcaoHitlController::class, 'aprovar'])
            ->middleware('can:jana.acoes.aprovar')
            ->name('jana.acoes.aprovar');

        // ---- Alertas -------------------------------------------------------
        Route::get('/alertas',                             'AlertasController@index')->name('jana.alertas.index');
        Route::get('/alertas/config',                      'AlertasController@config')->name('jana.alertas.config');
        // Os alertas são de desvio de META: configurar é gerir metas (auditoria P4.4).
        // Hoje a rota não grava nada; a permissão nasce antes da US-COPI-061 ligar a gravação.
        Route::patch('/alertas/config',                    'AlertasController@updateConfig')
            ->middleware('can:jana.metas.manage')
            ->name('jana.alertas.config.update');

        // ---- Memória (tela "O Copiloto lembra de você", LGPD US-COPI-MEM-012) -
        // MemoriaController migrado pra Modules/KB em Fase 3.7 (drift resolution).
        // URL mantém /copiloto/memoria.
        Route::get('/memoria',                             [\Modules\KB\Http\Controllers\MemoriaController::class, 'index'])->name('jana.memoria.index');
        Route::patch('/memoria/{id}',                      [\Modules\KB\Http\Controllers\MemoriaController::class, 'update'])->name('jana.memoria.update');
        Route::delete('/memoria/{id}',                     [\Modules\KB\Http\Controllers\MemoriaController::class, 'destroy'])->name('jana.memoria.destroy');

        // ---- Ghosts canon ADR 0182 + GUIA-SIDEBAR-V3 (Wagner 2026-05-21) -----
        // Destinos canon do hub IA: Copiloto / Memórias / KB.
        // Memórias e KB redirecionam pras rotas existentes preservando o ghost
        // clicável no header canon.
        // /brief removido 2026-06-15 (Wagner): stub redundante com o brief já
        // entregue via chat + brief-fetch (MCP) + seção "Brief diário" do dashboard.
        // /regras removido 2026-08-04 [W]: o stub cobria "policies do PolicyEngine ADS
        // + governance MCP cross-team" — DOIS domínios que não são da Jana (o núcleo do
        // ADS foi pra Modules/Forja em jul/2026; o SCOPE da Jana declara só tabelas
        // jana_*). O controller lia ZERO tabela e só apontava pra /ia/admin/governanca.
        // Rota + RegrasController + Page + charter + scorecard apagados.

        // ---- Superadmin (metas da plataforma, ver adr/arq/0001) ------------
        Route::get('/superadmin/metas',                    'SuperadminController@metas')->name('jana.superadmin.metas');

        // ---- Custos de IA MOVIDO pra Modules/Governance (ADR 0366 §D-B) ------
        // US-COPI-070 saiu daqui em 2026-08-05: o `Chat.charter.md` já mandava
        // "custo vai pra /governance — Wagner-only", e a 0366 §D-B ratificou.
        // Agora é `governance.custos.index` (/governance/custos). Permission
        // `jana.admin.custos.view` PRESERVADA — rename de permission é ADR +
        // migration própria, não vem de carona numa mudança de dono.
        // Redirect 301 da URL antiga no rodapé deste arquivo.

        // ---- Administração — Governança MCP (MEM-MCP-1.e, ADR 0053) --------
        // Visão cross-team do consumo do MCP server.
        // Permission: jana.mcp.usage.all (Wagner/superadmin).
        // FUNDIDA no /governance/dashboard em 2026-08-05 (ADR 0366 §D-C item 1:
        // "é a mesma tela que governance/Dashboard — sobreposição #4, funde").
        // Fecha o drift que o próprio memory/requisitos/Governance/SCOPE.md declarava desde
        // 2026-05-17. O GovernancaService FICA no Jana — mudou o dono da tela,
        // não o do dado. Redirect 301 no rodapé deste arquivo.

        // ---- Team admin / Tasks / CC sessions MOVIDOS pra Modules/TeamMcp/ ----
        // URLs antigas redirecionam via Route::redirect 301 (ver fim deste arquivo).
        // Permissions jana.mcp.usage.all / jana.cc.read.team mantidas
        // (rename pra team-mcp.* vira ADR + migration de permissões em etapa
        // futura — não nesta separação). Sub-rotas POST/PATCH/DELETE não
        // têm redirect (UI Inertia foi atualizada pra apontar pras novas URLs).

        // ---- MEM-KB-1 (ADR 0053) — KB MOVIDO PRO MÓDULO Modules/KB (Etapa 2 modularização, 2026-05-03)
        // Rotas /copiloto/admin/memoria* foram migradas pra /kb*. Redirects 301
        // GET ficam no fim deste arquivo (DELETE/POST não redirecionam — clients
        // novos chamam /kb diretamente).

        // ---- Qualidade IA MOVIDA pra Modules/Governance (ADR 0366 §D-B) ------
        // MEM-MET-4 (ADR 0050) saiu daqui em 2026-08-05. Decisão [W] 2026-08-03
        // registrada na 0366: eval é **gate de conformidade**, medido contra
        // piso/baseline igual `module-grades` e `drift` — logo, Governança.
        // Agora é `governance.qualidade-ia.index` (/governance/qualidade-ia).
        // Permission `jana.mcp.usage.all` PRESERVADA (rename = ADR próprio).
        // Redirect 301 da URL antiga no rodapé deste arquivo.

        // ---- Onda 5 V1 — Roadmap timeline (SVAR React Gantt MIT) -----------
        // Visualiza mcp_cycles + mcp_tasks como Gantt. Filtros cycle/owner/
        // priority/module via query params. Permission: jana.mcp.tasks.read.
        // Ver memory/requisitos/Jana/ONDA-5-DOSSIER-2026-05-13.md §V1.
        // MOVIDO pra Modules/Forja em 2026-08-05 → GET /forja/roadmap-gantt
        // (forja.roadmap-gantt.index). ADR 0366 §D-B + ADR 0367 D4: é tasks, e
        // tasks é Forja. Redirect 301 no rodapé deste arquivo.

        // US-COPI-111 B2 (Wagner 2026-07-12) — reschedule do prazo via drag-drop no
        // Gantt. PATCH gated por jana.mcp.tasks.write (controller ->only). {taskId} =
        // task_id string (ex US-COPI-110), mapeado no frontend via $payload.
        // MOVIDO junto → PATCH /forja/roadmap-gantt/tasks/{taskId}/schedule.
        // Este NÃO ganha redirect 301: redirecionar PATCH não é seguro (o
        // browser pode rebaixar pra GET e o corpo se perde). O frontend novo já
        // aponta pro endereço novo e não havia consumidor server-to-server.

        // ---- JANA Pro Sprint A (US-COPI-201, ADR 0140) — preview brief diário
        // Endpoint admin pra rodar BriefDiarioService manualmente e ver JSON
        // antes de configurar Job 8h. Permission: jana.superadmin
        // (Wagner inicial — depois jana_pro.preview quando US-COPI-212 entrar).
        Route::get('/admin/jana-pro/preview',              'Admin\JanaProController@preview')
            ->middleware('can:jana.superadmin')
            ->name('jana.admin.jana_pro.preview');

        // (TaskRegistry F2 e MEM-CC-UI-1 movidos pra Modules/TeamMcp/ — ver
        //  Modules/TeamMcp/Http/routes.php; redirects 301 no rodapé deste arquivo)
    }
);

// Conexões de IA (US-COPI-156): aba de Plataforma › Manutenção. Fora do grupo /ia de propósito: vê
// todas as empresas, então o portão é o middleware `superadmin`, não a permissão da Jana.
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', 'superadmin', 'throttle:superadmin'])
    ->prefix('superadmin/conexoes-ia')->name('jana.conexoes-ia.')->group(function () {
        Route::get('/', [\Modules\Jana\Http\Controllers\ConexoesIaController::class, 'index'])->name('index');
        Route::delete('/{id}', [\Modules\Jana\Http\Controllers\ConexoesIaController::class, 'cortar'])
            ->whereNumber('id')->name('cortar');
        Route::delete('/empresa/{empresa}', [\Modules\Jana\Http\Controllers\ConexoesIaController::class, 'cortarEmpresa'])
            ->whereNumber('empresa')->name('cortar-empresa');
    });

// ===========================================================================
// 1.b) Redirects 301 — URLs antigas após modularização (TeamMcp + KB)
// ===========================================================================
// Mantém bookmarks/links externos vivos. POST/PATCH/DELETE NÃO redirecionam
// (UI Inertia foi atualizada pras novas rotas; chamadas server-to-server não
//  existiam fora da própria UI).
//
// Split TeamMcp (2026-05-03):
Route::redirect('/copiloto/admin/team',         '/team-mcp/team',         301);
Route::redirect('/copiloto/admin/tasks',        '/team-mcp/tasks',        301);
Route::redirect('/copiloto/admin/cc-sessions',  '/team-mcp/cc-sessions',  301);

// Split KB (2026-05-03) — clients novos devem chamar /kb diretamente:
Route::middleware(['web'])->group(function () {
    Route::redirect('/copiloto/admin/memoria', '/kb', 301);
    Route::redirect('/copiloto/admin/memoria/{slug}/show', '/kb', 301)
        ->where('slug', '[A-Za-z0-9\-_]+');
    Route::redirect('/copiloto/admin/memoria/{slug}/history', '/kb', 301)
        ->where('slug', '[A-Za-z0-9\-_]+');
});

// Ghosts canon ADR 0182 — aliases pros destinos reais (Wagner 2026-05-22):
//   /ia/memorias → /ia/memoria  (KB MemoriaController; já existe)
//   /ia/kb       → /kb          (Modules/KB canon ADR 0180 Wave C; 660+ docs sync via webhook GitHub)
// Mantém ghost clicável + nome curto no header sem duplicar tela.
//
// 2026-05-22: /ia/kb mudou de `/essentials/knowledge-base` (Essentials legacy,
// renderizava branco fora do pacote essentials_module) para `/kb` (canon Wave C).
// Mesma decisão arquitetural do PR #1387 que escondeu a entrada Essentials no
// sidebar quando KB canon está instalado.
Route::redirect('/ia/memorias', '/ia/memoria', 302);

// Painel Analista IA removido em 2026-08-06 [W] (onda 1 da fusão das telas da
// Jana) — ver comentário no grupo acima. 301 porque a remoção é permanente e o
// destino serve a MESMA capacidade com dado real. Sem query string a preservar
// (o hub não tinha filtro), então `Route::redirect` basta aqui.
// ⚠️ Este alvo mudou na onda 3: era `/ia/dashboard`, que agora é ele próprio um
// 301 pra `/ia`. Apontar direto evita a cadeia 301→301 num link já legado.
Route::redirect('/ia/painel', '/ia', 301);

// ---- Onda 3 da fusão (US-COPI-148, 2026-08-07) --------------------------------
// O Painel mudou de `/ia/dashboard` pra `/ia`, e o Cockpit deixou de ser servido.
// 301 (não 302) porque as duas mudanças são permanentes e o destino entrega a
// MESMA capacidade — o Painel é o dono de brief · KPIs · análises · ações.
//
// `Route::redirect` basta aqui: nenhuma das duas telas carrega filtro em query
// string (diferente do Custos/Qualidade/Gantt no rodapé, que precisaram de
// closure pra não perder `?preset=` e cia).
Route::redirect('/ia/dashboard', '/ia', 301);
Route::redirect('/ia/cockpit',   '/ia', 301);

// Custos + Qualidade IA → Modules/Governance (ADR 0366 §D-B, [W] 2026-08-03;
// movidas em 2026-08-05). Closure em vez de `Route::redirect` de propósito: as
// duas telas carregam filtro na query (`?preset=` no Custos, `?dias=` +
// `?business_id=` na Qualidade) e o `Route::redirect` DESCARTA a query string —
// bookmark com filtro cairia no default sem avisar ninguém.
// `getQueryString()` devolve null quando não há query, daí o ternário.
//
// Bookmark antigo de /copiloto ou /jana chega aqui pela cadeia genérica do
// bloco 1.c (/copiloto → /jana → /ia) e então faz o último hop pro destino.
Route::get('/ia/admin/custos', function () {
    $qs = request()->getQueryString();

    return redirect()->to('/governance/custos'.($qs ? '?'.$qs : ''), 301);
});

Route::get('/ia/admin/qualidade', function () {
    $qs = request()->getQueryString();

    return redirect()->to('/governance/qualidade-ia'.($qs ? '?'.$qs : ''), 301);
});

// Governança MCP → fundida no painel da Governança (ADR 0366 §D-C item 1).
// `Route::redirect` simples serve aqui: os filtros da tela antiga (`preset`,
// `de`, `ate`, `secao`) NÃO sobrevivem à fusão — na tela nova eles têm prefixo
// (`mcp_preset`/`mcp_de`/`mcp_ate`) pra não colidir com outras seções do painel.
// Repassar a query crua levaria parâmetro que o destino ignora, o que é pior
// que perdê-la: dá a impressão de que o filtro foi aplicado.
Route::redirect('/ia/admin/governanca', '/governance/dashboard', 301);
// Roadmap Gantt → Modules/Forja (ADR 0366 §D-B + ADR 0367 D4, 2026-08-05).
// Closure em vez de `Route::redirect` porque a tela carrega 4 filtros na query
// (`?cycle=`, `?owner=`, `?priority=`, `?module=`) e o `Route::redirect`
// DESCARTA a query string — link compartilhado com filtro cairia no cycle
// ativo sem avisar. `getQueryString()` devolve null quando não há query.
//
// Só o GET redireciona. O PATCH de reschedule não: redirect de PATCH não é
// seguro (o browser pode rebaixar pra GET e perder o corpo).
Route::get('/ia/admin/roadmap', function () {
    $qs = request()->getQueryString();

    return redirect()->to('/forja/roadmap-gantt'.($qs ? '?'.$qs : ''), 301);
});
Route::redirect('/ia/kb',       '/kb',         302);

// ===========================================================================
// 2) Rotas de instalação 1-clique — prefixo /ia/install (canônico após rename)
// ===========================================================================
// Padrão BaseModuleInstallController + ADR memory/decisions/0023.
// Disparado pelo /manage-modules (superadmin); roda migrations + seta version.
//
// Fix da regressão do PR #97 (Fase 3.7 PR-2): botão Install em /manage-modules
// usa action(\Modules\Jana\...\InstallController), que precisa pegar o nome
// novo /ia/install pra ficar consistente com o sidebar v3 label "IA". URLs
// antigas /copiloto/install/* e /jana/install/* mantidas via 301 redirect.
Route::group(
    [
        'middleware' => ['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'],
        'namespace'  => 'Modules\Jana\Http\Controllers',
        'prefix'     => 'ia/install',
    ],
    function () {
        Route::get('/',          'InstallController@index')->name('jana.install.index');
        Route::post('/',         'InstallController@install')->name('jana.install.run');
        Route::match(['get', 'post'], '/uninstall', 'InstallController@uninstall')->name('jana.install.uninstall');
        Route::match(['get', 'post'], '/update',    'InstallController@update')->name('jana.install.update');
    }
);

// 301 das URLs antigas /copiloto/install/* → /ia/install/* (compat bookmarks)
Route::redirect('/copiloto/install',           '/ia/install',           301);
Route::redirect('/copiloto/install/uninstall', '/ia/install/uninstall', 301);
Route::redirect('/copiloto/install/update',    '/ia/install/update',    301);
Route::redirect('/jana/install',               '/ia/install',           301);
Route::redirect('/jana/install/uninstall',     '/ia/install/uninstall', 301);
Route::redirect('/jana/install/update',        '/ia/install/update',    301);

// 3) MCP server endpoints /api/mcp/{sync-memory,health,version,cycle-active}
//    MUDARAM pra Modules/Forja/Http/routes.php em 2026-07-30 (decisão [W]
//    "MCP vai para Forja"). URLs e names (jana.mcp.*) INALTERADOS.
//    O POST /api/mcp (JSON-RPC) e o /api/cc/ingest seguem AQUI — saem na F4.

// MEM-CC-1 — POST /api/cc/ingest MUDOU-SE pra Modules/Forja/Http/routes.php em
// 2026-07-31 (cluster de ingest). URL e name inalterados.

// MEM-MCP-1.c (ADR 0053) — Servidor MCP protocol (JSON-RPC) via laravel/mcp
// Auth via mcp.auth middleware (mesmo Bearer mcp_* do health/auth).
// Endpoint POST /api/mcp protocolo JSON-RPC 2.0 — clientes Claude Code/Desktop
// usam configurando .claude/settings.local.json com URL + Bearer.
//
// US-COPI-094 (2026-05-07): rota condicionada a MCP_TOOLS_EXPOSED env. CT 100
// Proxmox tem true no .env; Hostinger fica sem (default false), retorna 404.
// Wagner regra canônica: "MCP é só CT 100 — Hostinger não funciona e fica lento".
if (config('mcp.tools_exposed')) {
    \Laravel\Mcp\Facades\Mcp::web('/api/mcp', \Modules\Jana\Mcp\OimpressoMcpServer::class)
        ->middleware(['api', 'mcp.auth'])
        ->name('jana.mcp.server');
}

// ===========================================================================
// 1.c) Redirects 301 — /copiloto/* e /jana/* → /ia/* (sidebar v3 ADR 0180)
// ===========================================================================
// Wagner 2026-05-09: rename /copiloto → /jana (Fase 2b Jana naming alignment).
// Wagner 2026-05-22: rename /jana → /ia (vertical-slice IA piloto sidebar v3 —
// label do topo é "IA" → URL canon casa).
//
// Cadeia: /copiloto/X → 301 /jana/X → 301 /ia/X. Browser segue 2 hops apenas
// pra bookmarks antigos do /copiloto; bookmarks /jana fazem 1 hop direto pro
// canon /ia. Sem latency em URLs canon.
//
// IMPORTANTE: estes redirects genéricos vêm APÓS os específicos do bloco 1.b
// (TeamMcp, KB) e dos ghost aliases — Laravel matching é first-wins; manter
// ordem.
//
// `where('any', '.*')` permite path com qualquer profundidade incluindo barras.
Route::redirect('/copiloto/{any?}', '/jana/{any?}', 301)
    ->where('any', '.*');

Route::redirect('/jana/{any?}', '/ia/{any?}', 301)
    ->where('any', '.*');
