<?php

// D8.a Security Wave 14 — throttle:60,1 (60 req/min/IP) em rotas Blade legacy
// Manufacturing. Auth web ja garante user logado; throttle limita abuso (brute
// force destroy, scraping de DataTables ajax /get-ingredient-row, etc).
// Stack canonica UltimatePOS preservada (web/CSRF/SetSessionData/auth/AdminSidebarMenu).
// NUNCA desligar CSRF do grupo `web` — token enforced pelo VerifyCsrfToken middleware.
// `CheckUserLogin` (lote 2.1 da auditoria, UC-MCFG-06): barra contato com login de portal
// (`user_type != 'user'`) e usuário sem `allow_login`. É a pilha canônica (`.claude/rules/modules.md`).
Route::middleware(['throttle:60,1', 'web', 'authh', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'])->prefix('manufacturing')->group(function () {
    Route::get('/install', [Modules\Manufacturing\Http\Controllers\InstallController::class, 'index']);
    Route::post('/install', [Modules\Manufacturing\Http\Controllers\InstallController::class, 'install']);
    Route::match(['get', 'post'], '/install/update', [Modules\Manufacturing\Http\Controllers\InstallController::class, 'update']);
    Route::match(['get', 'post'], '/install/uninstall', [Modules\Manufacturing\Http\Controllers\InstallController::class, 'uninstall']);

    Route::get('/is-recipe-exist/{variation_id}', [Modules\Manufacturing\Http\Controllers\RecipeController::class, 'isRecipeExist']);
    Route::get('/get-recipe-details', [Modules\Manufacturing\Http\Controllers\RecipeController::class, 'getRecipeDetails']);
    Route::get('/add-ingredient', [Modules\Manufacturing\Http\Controllers\RecipeController::class, 'addIngredients']);
    // Janela "Nova receita" da tela React (US-MANU-006) — busca de produto, só leitura.
    Route::get('/nova-receita/produtos', [Modules\Manufacturing\Http\Controllers\RecipeController::class, 'produtosNovaReceita'])
        ->name('manufacturing.nova-receita.produtos');
    // Editor de ingredientes da tela React (US-MANU-006) — busca de insumo, só leitura.
    Route::get('/editor-receita/insumos', [Modules\Manufacturing\Http\Controllers\RecipeController::class, 'insumosParaReceita'])
        ->name('manufacturing.editor-receita.insumos');
    Route::resource('/recipe', 'Modules\Manufacturing\Http\Controllers\RecipeController')->except('create', 'show', 'edit', 'update');
    Route::resource('/production', 'Modules\Manufacturing\Http\Controllers\ProductionController')->middlewareFor('store', ['envio.unico', 'periodo.fechado'])->middlewareFor(['update', 'destroy'], ['um.por.vez', 'periodo.fechado']);
    Route::post('/production/{id}/reabrir', [Modules\Manufacturing\Http\Controllers\ProductionController::class, 'reabrir'])->whereNumber('id')->middleware(['um.por.vez', 'periodo.fechado'])
        ->name('manufacturing.production.reabrir');
    Route::post('/production/{id}/terminar-parte', [Modules\Manufacturing\Http\Controllers\AndamentoDaOrdemController::class, 'terminarParte'])->whereNumber('id')
        ->middleware(['envio.unico', 'um.por.vez'])->name('manufacturing.production.terminar-parte');
    Route::post('/production/{id}/trocar-insumo', [Modules\Manufacturing\Http\Controllers\AndamentoDaOrdemController::class, 'trocarInsumo'])->whereNumber('id')
        ->name('manufacturing.production.trocar-insumo');

    Route::resource('/settings', 'Modules\Manufacturing\Http\Controllers\SettingsController')->only('index', 'store');

    // US-MANU-005 — Insumos (impacto reverso + simulador). 100% leitura.
    // Nasceu em `/v2/insumos` e passou ao endereço canônico no cutover de 2026-09-04.
    Route::get('/insumos', [Modules\Manufacturing\Http\Controllers\RecipeController::class, 'insumos'])
        ->name('manufacturing.insumos.index');

    /*
     * CUTOVER 2026-09-04 — pedido [F]: "módulo inteiro em produção, com os links e vínculos
     * reais, sem rotas alternativas".
     *
     * As telas React passaram a ser servidas nos ENDEREÇOS CANÔNICOS (`/production`,
     * `/report`, `/settings`, `/insumos`, e `/recipe` desde a US-MANU-001). Os `/v2/*` eram
     * o andaime da migração: viram REDIRECT permanente pro canônico em vez de sumir, porque
     * link salvo, favorito e histórico do time apontam pra eles — 301 preserva isso sem
     * manter dois destinos vivos.
     *
     * Os métodos `indexV2`/`reportV2`/`indexV2` (Settings) continuam sendo a implementação
     * única: o método canônico DELEGA pra eles. O que sumiu foi o segundo ENDEREÇO, não o
     * segundo código.
     */
    Route::permanentRedirect('/v2/production', '/manufacturing/production');
    Route::permanentRedirect('/v2/report', '/manufacturing/report');
    Route::permanentRedirect('/v2/settings', '/manufacturing/settings');
    Route::permanentRedirect('/v2/insumos', '/manufacturing/insumos');

    // Nome adicionado no cutover 2026-09-04: a rota existia SEM nome (nada a referenciava
    // por nome), e o charter da tela precisa apontar pra um `rota_nome` que exista.
    Route::get('/report', [Modules\Manufacturing\Http\Controllers\ProductionController::class, 'getManufacturingReport'])
        ->name('manufacturing.report.index');

    Route::post('/update-product-prices', [Modules\Manufacturing\Http\Controllers\RecipeController::class, 'updateRecipeProductPrices']);
});
