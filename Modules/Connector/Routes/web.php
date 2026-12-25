<?php

// D8.a Security Wave 10 — throttle:30,1 em rotas Install (sensitivas: instalar/desinstalar
// modulo). 30 req/min/IP suficiente pra fluxo humano superadmin.
Route::middleware('throttle:30,1', 'web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin')->prefix('connector')->group(function () {
    // CONN-O2: o GET so mostra confirmacao (sem efeito); a acao roda no POST com CSRF.
    // Instalar/atualizar regeram as chaves OAuth (passport:install --force).
    Route::get('install', [Modules\Connector\Http\Controllers\InstallController::class, 'index']);
    Route::post('install', [Modules\Connector\Http\Controllers\InstallController::class, 'install']);
    Route::match(['get', 'post'], 'install/uninstall', [Modules\Connector\Http\Controllers\InstallController::class, 'uninstall']);
    Route::match(['get', 'post'], 'install/update', [Modules\Connector\Http\Controllers\InstallController::class, 'update']);
});

// D8.a Security Wave 10 — throttle:60,1 em UI Client management (OAuth clients).
Route::middleware('throttle:60,1', 'web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu')->prefix('connector')->group(function () {
    // CONN-O5 (thread 06, 2026-10-05): GET /connector/api saiu junto com o ConnectorController,
    // que devolvia view('connector::index') inexistente (500). O painel mora em /connector/client.
    // 'as'=>'connector' prefixa route names → connector.client.{index,create,...}
    // Evita colisão com Route::resource('client', Officeimpresso\ClientController) — ambos OAuth clients management
    // (route:cache falhava com "Another route has already been assigned name [client.index]").
    Route::post('/client/{client}/trocar', [Modules\Connector\Http\Controllers\ClientController::class, 'trocar'])->whereNumber('client')->name('connector.client.trocar');
    Route::resource('/client', 'Modules\Connector\Http\Controllers\ClientController', ['as' => 'connector']);
    // US-CONN-021 · aba Webhooks do painel: cadastrar e desativar destino (a lista vem no index).
    Route::get('/avisos', [Modules\Connector\Http\Controllers\WebhookDestinoController::class, 'index'])->name('connector.webhooks.index');
    Route::post('/webhooks', [Modules\Connector\Http\Controllers\WebhookDestinoController::class, 'store'])->name('connector.webhooks.store');
    Route::post('/webhooks/avisos/{id}/enviar', [Modules\Connector\Http\Controllers\WebhookDestinoController::class, 'reenviar'])->whereNumber('id')->name('connector.webhooks.reenviar');
    Route::delete('/webhooks/{id}', [Modules\Connector\Http\Controllers\WebhookDestinoController::class, 'destroy'])->whereNumber('id')->name('connector.webhooks.destroy');
    // UC-CONN-51 · documentação da API para o administrador da empresa e para quem integra o sistema dela.
    Route::get('/documentacao', [Modules\Connector\Http\Controllers\DocumentacaoController::class, 'index'])->name('connector.documentacao');
    Route::get('/documentacao/openapi.json', [Modules\Connector\Http\Controllers\DocumentacaoController::class, 'openApi'])->name('connector.documentacao.openapi');
    // CONN-O4 · [W] D4 (2026-08-19): a rota GET de regenerar chaves saiu (rodava
    // passport:install --force e derrubava a integracao de todos os negocios). Regenerar
    // chave e operacao de servidor, nao de tela.
});