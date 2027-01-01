<?php

use Illuminate\Support\Facades\Route;
use Modules\Ponto\Http\Controllers\Api\MobileMarcacaoController;

/*
|--------------------------------------------------------------------------
| Rotas do módulo PontoWr2
|--------------------------------------------------------------------------
|
| Padrão UltimatePOS (ref.: Modules/Jana/Http/routes.php).
| Um único arquivo agrupa rotas web e API via Route::group com middleware
| stack do UltimatePOS: web, SetSessionData, auth, language, timezone,
| AdminSidebarMenu, CheckUserLogin.
|
| API usa Passport (`auth:api`), não Sanctum, para casar com o core.
|
*/

// ===========================================================================
// 1) Rotas web (admin / UI) — prefixo /ponto
// ===========================================================================
Route::group(
    [
        'middleware' => ['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', 'ponto.access'],
        'prefix'     => 'ponto',
        'namespace'  => 'Modules\Ponto\Http\Controllers',
    ],
    function () {
        // 1. Dashboard
        Route::get('/', 'DashboardController@index')->name('ponto.dashboard');

        // A rota piloto `/ponto/react` (Ponto/Welcome) saiu em 2026-12-22 ([W], decisão W8:
        // "Tirar a rota"). A home do módulo é `/ponto`. `WelcomeContratoTest` prova o 404.

        // 2. Espelho de Ponto
        Route::get('/espelho', 'EspelhoController@index')->name('ponto.espelho.index');
        Route::get('/espelho/{colaborador}', 'EspelhoController@show')->whereNumber('colaborador')->name('ponto.espelho.show');
        Route::get('/espelho/{colaborador}/imprimir', 'EspelhoController@imprimir')->whereNumber('colaborador')->name('ponto.espelho.imprimir');

        // 3. Aprovações
        // Toda DECISÃO exige `ponto.aprovacoes.manage` ([W] 2026-12-22, "Sim, exigir"). Antes só
        // o `recusarMobile` exigia; aprovar, rejeitar, lote e validar passavam com `ponto.access`
        // e a permissão só escondia a aba. A lista segue com `ponto.access`.
        Route::get('/aprovacoes', 'AprovacaoController@index')->name('ponto.aprovacoes.index');
        Route::post('/aprovacoes/{id}/aprovar', 'AprovacaoController@aprovar')
            ->middleware('can:ponto.aprovacoes.manage')->name('ponto.aprovacoes.aprovar');
        Route::post('/aprovacoes/{id}/rejeitar', 'AprovacaoController@rejeitar')
            ->middleware('can:ponto.aprovacoes.manage')->name('ponto.aprovacoes.rejeitar');
        Route::post('/aprovacoes/lote', 'AprovacaoController@aprovarEmLote')
            ->middleware('can:ponto.aprovacoes.manage')->name('ponto.aprovacoes.lote');
        // Fila do gestor do REP-P (thread 06): validar = trilha · recusar = anulação (D3).
        Route::post('/aprovacoes/mobile/{id}/validar', [\Modules\Ponto\Http\Controllers\AprovacaoController::class, 'validarMobile'])
            ->middleware('can:ponto.aprovacoes.manage')
            ->name('ponto.aprovacoes.mobile.validar');
        Route::post('/aprovacoes/mobile/{id}/recusar', [\Modules\Ponto\Http\Controllers\AprovacaoController::class, 'recusarMobile'])
            ->middleware('can:ponto.aprovacoes.manage')
            ->name('ponto.aprovacoes.mobile.recusar');

        // 4. Intercorrências
        // Sem `destroy`: o IntercorrenciaController nunca teve o método, e o DELETE dava 500.
        // Intercorrência sai por "cancelar" (rota abaixo), que preserva o histórico.
        Route::resource('/intercorrencias', 'IntercorrenciaController')->except('destroy')->names([
            'index'   => 'ponto.intercorrencias.index',
            'create'  => 'ponto.intercorrencias.create',
            'store'   => 'ponto.intercorrencias.store',
            'show'    => 'ponto.intercorrencias.show',
            'edit'    => 'ponto.intercorrencias.edit',
            'update'  => 'ponto.intercorrencias.update',
        ])->whereUuid('intercorrencia');
        Route::post('/intercorrencias/{id}/submeter', 'IntercorrenciaController@submeter')->name('ponto.intercorrencias.submeter');
        Route::post('/intercorrencias/{id}/cancelar', 'IntercorrenciaController@cancelar')->name('ponto.intercorrencias.cancelar');
        // Comprovante (atestado) — só quem aprova baixa; o controller decide (UC-INTCRE-04).
        Route::get('/intercorrencias/{id}/anexo', 'IntercorrenciaController@anexo')->whereUuid('id')->name('ponto.intercorrencias.anexo');

        // IA — classifica descrição livre em campos estruturados
        Route::post('/intercorrencias-ai/classify', 'IntercorrenciaController@aiClassify')
            ->middleware('throttle:10,1')
            ->name('ponto.intercorrencias.ai-classify');

        // 5. Banco de Horas
        Route::get('/banco-horas', 'BancoHorasController@index')->name('ponto.banco-horas.index');
        Route::get('/banco-horas/{colaborador}', 'BancoHorasController@show')->whereNumber('colaborador')->name('ponto.banco-horas.show');
        // Creditar ou debitar horas muda o que a empresa deve ao colaborador: exige a permissão de quem
        // gerencia colaboradores. Ver os saldos segue com `ponto.access` (UC-BHSHOW-06).
        Route::post('/banco-horas/{colaborador}/ajuste', 'BancoHorasController@ajustarManual')
            ->middleware('can:ponto.colaboradores.manage')->name('ponto.banco-horas.ajuste');

        // 6. Escalas
        // Sem `show`: o EscalaController nunca teve o método e não existe tela de detalhe
        // (a lista leva a create/edit). Registrada, a rota dava 500 em todo GET /escalas/{id}
        // (UC-ESCIDX-07). Agora é 405: a URI segue viva para PUT/DELETE. Não prometer no
        // router o que o controller não entrega.
        Route::resource('/escalas', 'EscalaController')->except('show')->names([
            'index'   => 'ponto.escalas.index',
            'create'  => 'ponto.escalas.create',
            'store'   => 'ponto.escalas.store',
            'edit'    => 'ponto.escalas.edit',
            'update'  => 'ponto.escalas.update',
            'destroy' => 'ponto.escalas.destroy',
        ])->whereNumber('escala')
            // Criar, editar e remover escala exige `ponto.configuracoes.manage` ([W] 2026-12-22),
            // a mesma permissão da aba no topnav. A lista segue com `ponto.access`.
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'can:ponto.configuracoes.manage');
        // D-ESC-TURNOS ([W] 2026-09-14, escopo liberado em 2026-12-15): os turnos da escala
        // são editados na própria tela de edição; o PUT troca o conjunto inteiro de uma vez.
        Route::put('/escalas/{id}/turnos', 'EscalaController@turnos')->whereNumber('id')
            ->middleware('can:ponto.configuracoes.manage')->name('ponto.escalas.turnos');

        // 7. Importações
        // `{id}` é numérico no router: sem isso `/importacoes/create` (a rota de criação é
        // `/novo`) casava o show com id="create", e o `int $id` estourava TypeError → 500.
        // Toda rota GET de id deste arquivo tem o formato restrito no router: `whereNumber` nas
        // 8 de chave inteira, `whereUuid` nas 3 de intercorrência (a chave é UUID —
        // `Intercorrencia::$incrementing = false`). `relatorios/{chave}` é string e fica de fora.
        Route::get('/importacoes', 'ImportacaoController@index')->name('ponto.importacoes.index');
        Route::get('/importacoes/novo', 'ImportacaoController@create')->name('ponto.importacoes.create');
        Route::post('/importacoes', 'ImportacaoController@store')->name('ponto.importacoes.store');
        Route::get('/importacoes/{id}', 'ImportacaoController@show')->whereNumber('id')->name('ponto.importacoes.show');
        // O AFD original traz PIS e marcações de todos os colaboradores: baixar exige a mesma
        // permissão de importar (auditoria 2026-12-22). Quem tem só `ponto.access` vê a tela.
        Route::get('/importacoes/{id}/original', 'ImportacaoController@baixarOriginal')
            ->whereNumber('id')
            ->middleware('can:ponto.importacoes.manage')
            ->name('ponto.importacoes.original');

        // Fechamento da competência (ADR 0413): permissão própria `ponto.fechar` (D1).
        Route::get('/fechamento', [\Modules\Ponto\Http\Controllers\FechamentoController::class, 'index'])
            ->name('ponto.fechamento');
        Route::post('/fechamento', [\Modules\Ponto\Http\Controllers\FechamentoController::class, 'store'])
            ->middleware('can:ponto.fechar')
            ->name('ponto.fechamento.store');

        // 8. Relatórios
        Route::get('/relatorios', 'RelatorioController@index')->name('ponto.relatorios.index');
        // Gerar/baixar relatório exige `ponto.relatorios.view` ([W] 2026-12-22). O catálogo segue aberto.
        Route::get('/relatorios/{chave}', 'RelatorioController@gerar')
            ->middleware('can:ponto.relatorios.view')->name('ponto.relatorios.gerar');

        // 8b. Conformidade CLT — somente leitura (ADR 0413 D0). FQCN: rule routes.md.
        Route::get('/conformidade', [\Modules\Ponto\Http\Controllers\ConformidadeController::class, 'index'])
            ->name('ponto.conformidade.index');

        // 9. Colaboradores
        Route::get('/colaboradores', 'ColaboradorController@index')->name('ponto.colaboradores.index');
        Route::get('/colaboradores/{id}/editar', 'ColaboradorController@edit')->whereNumber('id')->name('ponto.colaboradores.edit');
        // Gravar a configuração do colaborador exige `ponto.colaboradores.manage` ([W] 2026-12-22).
        Route::put('/colaboradores/{id}', 'ColaboradorController@update')
            ->middleware('can:ponto.colaboradores.manage')->name('ponto.colaboradores.update');

        // 10. Configurações
        Route::get('/configuracoes', 'ConfiguracaoController@index')->name('ponto.configuracoes.index');
        // Parâmetros CLT e de banco de horas por empresa ([W] 2026-12-15 "Ponto pode editar sim").
        Route::put('/configuracoes', 'ConfiguracaoController@update')
            ->middleware('can:ponto.configuracoes.manage')
            ->name('ponto.configuracoes.update');
        Route::get('/configuracoes/reps', 'ConfiguracaoController@reps')->name('ponto.configuracoes.reps');
        Route::post('/configuracoes/reps', 'ConfiguracaoController@storeRep')
            ->middleware('can:ponto.configuracoes.manage')
            ->name('ponto.configuracoes.reps.store');
    }
);

// ===========================================================================
// 1b) REP-P (celular) — a tela do COLABORADOR, fora do `ponto.access` ([W] 2026-09-29:
//     "colaborador sem ponto.access também acessa /ponto/mobile"). Mesma pilha web do grupo 1,
//     MENOS o `ponto.access`: quem decide é o controller — sem cadastro de ponto
//     (business_id + user_id + controla_ponto) a tela fica vazia e as ações dão 403.
//     As ações são os MESMOS métodos JSON de /ponto/api, sob sessão web: não há
//     CreateFreshApiToken no app, então uma tela Inertia não alcança auth:api.
// ===========================================================================
Route::group(
    [
        // throttle: 60 requisições por minuto por usuário (auditoria 2026-12-22). A tela faz
        // poucas chamadas; o limite segura script e loop de retry, não o uso normal.
        'middleware' => ['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', 'throttle:60,1'],
        'prefix'     => 'ponto',
    ],
    function () {
        Route::get('/mobile', [MobileMarcacaoController::class, 'tela'])->name('ponto.mobile');
        Route::post('/mobile/marcar', [MobileMarcacaoController::class, 'registrar'])->name('ponto.mobile.marcar');
        Route::get('/mobile/marcacoes/hoje', [MobileMarcacaoController::class, 'marcacoesHoje'])->name('ponto.mobile.marcacoes.hoje');
        Route::post('/mobile/intercorrencias', [MobileMarcacaoController::class, 'criarIntercorrencia'])->name('ponto.mobile.intercorrencias.store');
        Route::post('/mobile/espelho/ciencia', [MobileMarcacaoController::class, 'darCienciaEspelho'])->name('ponto.mobile.espelho.ciencia');
        // Lembrete de bater ponto (ADR 0423): o app Capacitor registra o token do aparelho.
        Route::post('/mobile/push/dispositivo', [\Modules\Ponto\Http\Controllers\Api\PushDispositivoController::class, 'registrar'])->name('ponto.mobile.push.registrar');
        Route::delete('/mobile/push/dispositivo', [\Modules\Ponto\Http\Controllers\Api\PushDispositivoController::class, 'desativar'])->name('ponto.mobile.push.desativar');
    }
);

// ===========================================================================
// 1c) Páginas PÚBLICAS do app de ponto — sem login. As lojas (Google Play / App Store)
//     exigem política de privacidade numa URL estável. Só texto: não lê banco nem sessão.
//     Ver memory/requisitos/Ponto/RUNBOOK-publico.md.
// ===========================================================================
Route::group(['middleware' => ['web', 'throttle:60,1']], function () {
    Route::get('/privacidade/ponto', [\Modules\Ponto\Http\Controllers\PublicoController::class, 'privacidade'])
        ->name('ponto.publico.privacidade');
    Route::get('/privacidade/ponto/exclusao', [\Modules\Ponto\Http\Controllers\PublicoController::class, 'exclusao'])
        ->name('ponto.publico.exclusao');
});

// ===========================================================================
// 1d) Associação do app de ponto (Capacitor) com o domínio — App Links / Universal Links.
//     Sem `web`: não abre sessão nem cookie. Valores em pontowr2.app_links (env); vazio = 404.
// ===========================================================================
Route::get('/.well-known/assetlinks.json', [\Modules\Ponto\Http\Controllers\AppLinksController::class, 'assetlinks'])
    ->middleware('throttle:60,1')->name('ponto.app_links.android');
Route::get('/.well-known/apple-app-site-association', [\Modules\Ponto\Http\Controllers\AppLinksController::class, 'appleAppSiteAssociation'])
    ->middleware('throttle:60,1')->name('ponto.app_links.ios');

// ===========================================================================
// 2) Rotas API (REP-P mobile e integrações) — prefixo /ponto/api
// ===========================================================================
// Usa Passport (auth:api) para casar com o padrão UltimatePOS (ver Jana).
Route::group(
    [
        // throttle: mesmo limite das rotas /ponto/mobile (auditoria 2026-12-22).
        'middleware' => ['auth:api', 'timezone', 'throttle:60,1', \App\Http\Middleware\SomenteLeituraSemAssinatura::class.':plano', \App\Http\Middleware\ModuloDoPlano::class],
        'prefix'     => 'ponto/api',
        'namespace'  => 'Modules\Ponto\Http\Controllers\Api',
    ],
    function () {
        // REP-P sem selfie (ADR 0383). Tudo é do colaborador do usuário autenticado —
        // o controller resolve e filtra business_id explícito (sem sessão, o
        // ScopeByBusiness não filtra). Anti-fraude no MobileMarcacaoService.
        Route::post('/marcar', [MobileMarcacaoController::class, 'registrar'])->name('ponto.api.marcar');
        Route::get('/marcacoes/hoje', [MobileMarcacaoController::class, 'marcacoesHoje'])->name('ponto.api.marcacoes.hoje');
        Route::get('/saldo', [MobileMarcacaoController::class, 'saldo'])->name('ponto.api.saldo');
        Route::get('/me', [MobileMarcacaoController::class, 'me'])->name('ponto.api.me');
        Route::get('/espelho', [MobileMarcacaoController::class, 'espelho'])->name('ponto.api.espelho');
        // US-PONTO-020: ciência do colaborador no espelho de competência fechada (append-only).
        Route::post('/espelho/ciencia', [MobileMarcacaoController::class, 'darCienciaEspelho'])->name('ponto.api.espelho.ciencia');
        Route::get('/intercorrencias/tipos', [MobileMarcacaoController::class, 'tiposIntercorrencia'])->name('ponto.api.intercorrencias.tipos');

        // Intercorrências (justificar = cria e submete)
        Route::get('/intercorrencias', [MobileMarcacaoController::class, 'intercorrencias'])->name('ponto.api.intercorrencias.index');
        Route::post('/intercorrencias', [MobileMarcacaoController::class, 'criarIntercorrencia'])->name('ponto.api.intercorrencias.store');

        // Escala e KPIs do próprio colaborador
        Route::get('/escala/hoje', [MobileMarcacaoController::class, 'escalaHoje'])->name('ponto.api.escala.hoje');
        Route::get('/dashboard/kpis', [MobileMarcacaoController::class, 'dashboardKpis'])->name('ponto.api.dashboard.kpis');

        // Lembrete de bater ponto (ADR 0423): o app das lojas registra o token do aparelho com o
        // token Passport. Mesmo controller e mesmo contrato das rotas web /ponto/mobile/push/*.
        Route::post('/push/dispositivo', [\Modules\Ponto\Http\Controllers\Api\PushDispositivoController::class, 'registrar'])->name('ponto.api.push.registrar');
        Route::delete('/push/dispositivo', [\Modules\Ponto\Http\Controllers\Api\PushDispositivoController::class, 'desativar'])->name('ponto.api.push.desativar');
    }
);

// ===========================================================================
// 3) Rotas de instalação/manutenção — acessíveis só por superadmin
// ===========================================================================
Route::group(
    [
        'middleware' => ['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'],
        'namespace'  => 'Modules\Ponto\Http\Controllers',
        'prefix'     => 'ponto/install',
    ],
    function () {
        Route::get('/', 'InstallController@index')->name('ponto.install.index');
        Route::post('/', 'InstallController@install')->name('ponto.install.run');
        Route::match(['get', 'post'], '/uninstall', 'InstallController@uninstall')->name('ponto.install.uninstall');
        Route::match(['get', 'post'], '/update', 'InstallController@update')->name('ponto.install.update');
    }
);
