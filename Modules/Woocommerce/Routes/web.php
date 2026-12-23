<?php

// Wave 10 D8 Security: throttle:200,1 nos webhooks Woocommerce.
// Webhooks recebem rajadas legítimas (vários /order /product events por minuto numa loja ativa)
// mas precisam de teto pra impedir flood/abuse. 200 req/min/IP é alto o suficiente
// pra sincronização normal e baixo o suficiente pra bloquear ataque.
//
// IMPORTANTE: signature HMAC SHA256 (header x-wc-webhook-signature) continua validada
// dentro do Controller (WoocommerceWebhookController::isValidWebhookRequest). Throttle
// é primeira linha — signature é segunda linha (zero confiança em payload).
Route::middleware(['throttle:200,1'])->group(function () {
    Route::post(
        '/webhook/order-created/{business_id}',
        [\Modules\Woocommerce\Http\Controllers\WoocommerceWebhookController::class, 'orderCreated']
    );
    Route::post(
        '/webhook/order-updated/{business_id}',
        [\Modules\Woocommerce\Http\Controllers\WoocommerceWebhookController::class, 'orderUpdated']
    );
    Route::post(
        '/webhook/order-deleted/{business_id}',
        [\Modules\Woocommerce\Http\Controllers\WoocommerceWebhookController::class, 'orderDeleted']
    );
    Route::post(
        '/webhook/order-restored/{business_id}',
        [\Modules\Woocommerce\Http\Controllers\WoocommerceWebhookController::class, 'orderRestored']
    );
});

// Wave 10 D8 Security: throttle:60,1 nas rotas admin Woocommerce.
// Stack middleware UltimatePOS herdado — usuário admin autenticado.
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'throttle:60,1'])->prefix('woocommerce')->group(function () {
    Route::post('/install', [\Modules\Woocommerce\Http\Controllers\InstallController::class, 'index']);
    Route::get('/install', [\Modules\Woocommerce\Http\Controllers\InstallController::class, 'index']);
    Route::match(['get', 'post'], '/install/update', [\Modules\Woocommerce\Http\Controllers\InstallController::class, 'update']);
    Route::match(['get', 'post'], '/install/uninstall', [\Modules\Woocommerce\Http\Controllers\InstallController::class, 'uninstall']);

    // Sincronizar e reiniciar mudam estado: são POST, com o CSRF do grupo `web`. GET responde 405 (lote 1.2, S8).
    Route::get('/', [\Modules\Woocommerce\Http\Controllers\WoocommerceController::class, 'index']);
    Route::get('/api-settings', [\Modules\Woocommerce\Http\Controllers\WoocommerceController::class, 'apiSettings']);
    Route::post('/update-api-settings', [\Modules\Woocommerce\Http\Controllers\WoocommerceController::class, 'updateSettings']);
    Route::post('/sync-categories', [\Modules\Woocommerce\Http\Controllers\WoocommerceController::class, 'syncCategories']);
    Route::post('/sync-products', [\Modules\Woocommerce\Http\Controllers\WoocommerceController::class, 'syncProducts']);
    Route::get('/sync-log', [\Modules\Woocommerce\Http\Controllers\WoocommerceController::class, 'getSyncLog']);
    Route::post('/sync-orders', [\Modules\Woocommerce\Http\Controllers\WoocommerceController::class, 'syncOrders']);
    Route::post('/map-taxrates', [\Modules\Woocommerce\Http\Controllers\WoocommerceController::class, 'mapTaxRates']);
    Route::get('/tax-rates-map', [\Modules\Woocommerce\Http\Controllers\WoocommerceController::class, 'mapaDeImpostos']);
    Route::get('/view-sync-log', [\Modules\Woocommerce\Http\Controllers\WoocommerceController::class, 'viewSyncLog']);
    Route::get('/get-log-details/{id}', [\Modules\Woocommerce\Http\Controllers\WoocommerceController::class, 'getLogDetails']);
    Route::post('/reset-categories', [\Modules\Woocommerce\Http\Controllers\WoocommerceController::class, 'resetCategories']);
    Route::post('/reset-products', [\Modules\Woocommerce\Http\Controllers\WoocommerceController::class, 'resetProducts']);
});
