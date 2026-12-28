<?php

// use App\Http\Controllers\BusinessController;
// use App\Http\Controllers\Modules;
// use Illuminate\Support\Facades\Route;

Route::get('/pricing', [Modules\Superadmin\Http\Controllers\PricingController::class, 'index'])->name('pricing');
// Fallback Blade legado (template UltimatePOS roxo) — remover após validar a Inertia
Route::get('/pricing/old', [Modules\Superadmin\Http\Controllers\PricingController::class, 'indexLegacy'])->name('pricing.legacy');

// D8.b Wave 13 — throttle:superadmin (60 req/min por user/IP) protege actions sensíveis admin
// (criar business, resetar senha, destruir tenant). RateLimiter registrado em RouteServiceProvider.
Route::middleware(['web', 'auth', 'language', 'AdminSidebarMenu', 'superadmin', 'throttle:superadmin'])->prefix('superadmin')->group(function () {
    // Usuário 360° — vista única (roles, permissions, tokens, scopes, sessions, lockouts)
    Route::get('/usuarios',                 [Modules\Superadmin\Http\Controllers\Usuario360Controller::class, 'index'])->name('superadmin.usuarios.index');
    Route::get('/usuarios/{id}/360',        [Modules\Superadmin\Http\Controllers\Usuario360Controller::class, 'show'])->name('superadmin.usuarios.show');
    Route::post('/usuarios/{id}/lock',      [Modules\Superadmin\Http\Controllers\Usuario360Controller::class, 'lock'])->name('superadmin.usuarios.lock');
    Route::post('/usuarios/{id}/unlock',    [Modules\Superadmin\Http\Controllers\Usuario360Controller::class, 'unlock'])->name('superadmin.usuarios.unlock');
    Route::get('/usuarios/{id}/history',    [Modules\Superadmin\Http\Controllers\Usuario360Controller::class, 'history'])->name('superadmin.usuarios.history');

    Route::post('/install', [Modules\Superadmin\Http\Controllers\InstallController::class, 'index']);
    Route::get('/install', [Modules\Superadmin\Http\Controllers\InstallController::class, 'index']);
    Route::match(['get', 'post'], '/install/update', [Modules\Superadmin\Http\Controllers\InstallController::class, 'update']);
    Route::match(['get', 'post'], '/install/uninstall', [Modules\Superadmin\Http\Controllers\InstallController::class, 'uninstall']);

    Route::get('/', [Modules\Superadmin\Http\Controllers\SuperadminController::class, 'index']);
    Route::get('/stats', [Modules\Superadmin\Http\Controllers\SuperadminController::class, 'stats']);

    // POST com CSRF (era GET: um link visto por superadmin logado desativava empresa). `is_active`
    // só 0 ou 1 — antes ia direto da URL para o UPDATE.
    Route::post('/{business_id}/toggle-active/{is_active}', [Modules\Superadmin\Http\Controllers\BusinessController::class, 'toggleActive'])
        ->whereNumber('business_id')->whereIn('is_active', ['0', '1']);

    Route::get('/users/{business_id}', [Modules\Superadmin\Http\Controllers\BusinessController::class, 'usersList']);
    Route::post('/update-password', [Modules\Superadmin\Http\Controllers\BusinessController::class, 'updatePassword']);

    // `edit`/`update` FORA de proposito. Nao e escolha de produto — e conserto: as duas
    // rotas existiam e estavam QUEBRADAS (medido 2026-08-20, pre-flight da SA-O3 no #6011):
    //   GET  /superadmin/business/{id}/edit -> 500, `view('superadmin::edit')` nunca existiu
    //   PUT  /superadmin/business/{id}      -> 200 vazio, `update()` tinha corpo vazio
    // Andaime do gerador do UltimatePOS, exposto atras do middleware `superadmin`. Zero
    // chamadores no repo (contado, com controle positivo). Editar negocio, se um dia entrar,
    // nasce com charter e contrato — nao herdando estas.
    Route::put('/business/{business}/regras', [Modules\Superadmin\Http\Controllers\RegrasDaEmpresaController::class, 'update'])->whereNumber('business')->name('superadmin.negocios.regras');
    Route::resource('/business', Modules\Superadmin\Http\Controllers\BusinessController::class)
        ->except(['edit', 'update']);
    // Excluir empresa e pacote: só o DELETE do resource (com CSRF). Os aliases
    // `GET /business/{id}/destroy` e `GET /packages/{id}/destroy` saíram (auditoria 2026-11-05):
    // apagavam por um link, sem tela nenhuma que os chamasse.

    // `show` renderizava `superadmin::show`, view que não existe (500).
    Route::resource('/packages', Modules\Superadmin\Http\Controllers\PackagesController::class)->except(['show']);

    Route::get('/settings', [Modules\Superadmin\Http\Controllers\SuperadminSettingsController::class, 'edit']);
    Route::put('/settings', [Modules\Superadmin\Http\Controllers\SuperadminSettingsController::class, 'update']);
    Route::get('/edit-subscription/{id}', [Modules\Superadmin\Http\Controllers\SuperadminSubscriptionsController::class, 'editSubscription']);
    Route::post('/update-subscription', [Modules\Superadmin\Http\Controllers\SuperadminSubscriptionsController::class, 'updateSubscription']);
    Route::post('/encerradas/{id}', [Modules\Superadmin\Http\Controllers\SuperadminSubscriptionsController::class, 'marcarExclusao'])->whereNumber('id');
    Route::delete('/encerradas/{id}', [Modules\Superadmin\Http\Controllers\SuperadminSubscriptionsController::class, 'desmarcarExclusao'])->whereNumber('id');
    Route::post('/adicionais/{id}', [Modules\Superadmin\Http\Controllers\SuperadminSubscriptionsController::class, 'adicional'])->whereNumber('id');
    // `show` renderizava `superadmin::show` (inexistente, 500); `destroy` tem corpo vazio.
    Route::resource('/superadmin-subscription', Modules\Superadmin\Http\Controllers\SuperadminSubscriptionsController::class)
        ->except(['show', 'destroy']);

    Route::get('/communicator', [Modules\Superadmin\Http\Controllers\CommunicatorController::class, 'index']);
    Route::post('/communicator/send', [Modules\Superadmin\Http\Controllers\CommunicatorController::class, 'send']);
    Route::get('/communicator/get-history', [Modules\Superadmin\Http\Controllers\CommunicatorController::class, 'getHistory']);

    // `create`/`edit` saíram no cutover de Páginas (2026-10-27): o drawer da tela React cria e
    // edita. `show` nunca teve método no controller (GET /frontend-pages/{id} dava 500).
    Route::resource('/frontend-pages', Modules\Superadmin\Http\Controllers\PageController::class)
        ->except(['create', 'edit', 'show']);
});

Route::middleware('web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu')->group(function () {
    //Routes related to paypal checkout
    Route::get('/subscription/{package_id}/paypal-express-checkout', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'paypalExpressCheckout']);

    Route::get('/subscription/post-flutterwave-payment', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'postFlutterwavePaymentCallback']);

    Route::post('/subscription/pay-stack', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'getRedirectToPaystack']);
    Route::get('/subscription/post-payment-pay-stack-callback', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'postPaymentPaystackCallback']);

    //Routes related to pesapal checkout
    Route::get('/subscription/{package_id}/pesapal-callback', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'pesapalCallback'])->name('pesapalCallback');

    Route::get('/subscription/{package_id}/pay', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'pay']);
    // POST com CSRF: o confirm cria a assinatura. Era `Route::any`, e um GET sem CSRF (link clicado
    // por admin logado) assinava pacote pago. PayPal e Pesapal voltam pelo navegador (GET) e por
    // isso têm o retorno próprio, que só aceita esses dois.
    Route::post('/subscription/{package_id}/confirm', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'confirm'])->name('subscription-confirm');
    Route::get('/subscription/{package_id}/confirm/retorno', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'confirmRetorno'])->name('subscription-confirm-retorno');
    Route::get('/all-subscriptions', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'allSubscriptions']);

    Route::get('/subscription/{package_id}/register-pay', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'registerPay'])->name('register-pay');

    // Só `index` e `show` existem no controller; os outros 5 métodos do resource davam 500.
    Route::get('/subscription/{pacote}/troca', [Modules\Superadmin\Http\Controllers\TrocaDePlanoController::class, 'simular'])->whereNumber('pacote')->name('subscription.troca');
    Route::post('/subscription/{pacote}/troca', [Modules\Superadmin\Http\Controllers\TrocaDePlanoController::class, 'pedir'])->whereNumber('pacote')->middleware('throttle:10,1')->name('subscription.troca.pedir');
    Route::resource('/subscription', Modules\Superadmin\Http\Controllers\SubscriptionController::class)->only(['index', 'show']);
});

Route::get('/page/{slug}', [Modules\Superadmin\Http\Controllers\PageController::class, 'showPage'])->name('frontend-pages');
