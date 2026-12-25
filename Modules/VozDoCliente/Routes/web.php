<?php

use Modules\VozDoCliente\Http\Controllers\DecisaoController;
use Modules\VozDoCliente\Http\Controllers\InstallController;
use Modules\VozDoCliente\Http\Controllers\MeusChamadosController;
use Modules\VozDoCliente\Http\Controllers\SinalController;

/*
 * Voz do Cliente — canal DENTRO do login (decisão [W] 2026-07-28).
 *
 * A US-INFRA-002 escrita previa portal público com token por business; [W]
 * decidiu autenticado. Por isso a stack de middleware é a canônica do
 * UltimatePOS (mesma de TeamMcp/Repair) — `business_id` vem da sessão, não de
 * token, e o global scope da entidade protege a leitura.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'])
    ->prefix('voz-do-cliente')
    ->name('voz-do-cliente.')
    ->group(function () {

        // Caixa de triagem — só quem tem `vozdocliente.triar` (checado no controller).
        Route::get('/', [SinalController::class, 'index'])->name('index');

        // Gravação do sinal. Disponível de qualquer tela do ERP: quem relata manda
        // junto a URL onde a dor aconteceu, então o contexto não se perde.
        Route::post('/sinal', [SinalController::class, 'store'])->name('sinal.store');

        // O que se faz com o chamado — mesma permissão da caixa, checada no controller.
        Route::post('/{id}/aceitar', [SinalController::class, 'aceitar'])->whereNumber('id')->name('aceitar');
        Route::post('/{id}/perguntar', [SinalController::class, 'perguntar'])->whereNumber('id')->name('perguntar');
        Route::post('/{id}/fechar', [SinalController::class, 'fechar'])->whereNumber('id')->name('fechar');
        Route::post('/{id}/reabrir', [SinalController::class, 'reabrir'])->whereNumber('id')->name('reabrir');

        Route::post('/{id}/esquecer', [SinalController::class, 'esquecer'])->whereNumber('id')->name('esquecer');

        // O relato lido pela Equipe, da tarefa: mesma permissão da caixa. A tarefa não o copia.
        Route::get('/tarefa/{tarefa}', [SinalController::class, 'daTarefa'])->where('tarefa', '[A-Z0-9-]+')->name('tarefa');

        // Quem relatou acompanha os próprios chamados: todo usuário logado (ADR 0495), só os dele.
        Route::get('/meus', [MeusChamadosController::class, 'index'])->name('meus');
        Route::post('/meus/lidos', [MeusChamadosController::class, 'lidos'])->name('meus.lidos');
        Route::post('/{id}/responder', [MeusChamadosController::class, 'responder'])->whereNumber('id')->name('responder');
        Route::post('/{id}/voltou', [MeusChamadosController::class, 'voltou'])->whereNumber('id')->name('voltou');
        Route::get('/{id}/foto/{foto}', [MeusChamadosController::class, 'foto'])->whereNumber('id')->whereNumber('foto')->name('foto');

        // O canal Chamados da Jana: o que espera a decisão do dono da plataforma (só superadmin).
        Route::get('/decisoes', [DecisaoController::class, 'index'])->name('decisoes');
        Route::post('/{id}/decidir', [DecisaoController::class, 'decidir'])->whereNumber('id')->name('decidir');
    });

/*
 * Rotas Install 1-clique (ADR 0024 / BaseModuleInstallController). Sem elas o
 * helper action() em Install/ModulesController vira '#' e o botão "Install" da
 * tela /manage-modules aparece mas não faz nada.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('voz-do-cliente')
    ->group(function () {
        Route::post('install',           [InstallController::class, 'install']);
        Route::get('install',           [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update',    [InstallController::class, 'update']);
    });
