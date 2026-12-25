<?php

use App\Http\Middleware\ModuloDoPlano;
use App\Http\Middleware\SomenteLeituraSemAssinatura;
use Illuminate\Support\Facades\Route;
use Modules\Connector\Http\Middleware\LimitaChamadaSemLogin;
use Modules\Connector\Http\Middleware\RepeticaoSegura;
use Modules\Connector\Http\Middleware\SemPrecoDeCusto;

// log.delphi aplica a TODO /connector/api/* pra capturar payload + formato
// de qualquer endpoint que o Delphi bate — facilita mapear novos fluxos
// e descobrir endpoints que o Delphi usa mas nao estao documentados.
// D8.a Security — limite de requisições (medido em produção em 2026-12-22):
//  - o Laravel põe `auth` antes de `throttle` seja qual for a ordem escrita aqui, então o
//    limitador já enxerga o usuário do token e quem não se autentica nem chega nele;
//  - `throttle:connector` conta por usuário + IP, com teto por usuário (ConnectorServiceProvider);
//  - LimitaChamadaSemLogin conta por IP as chamadas recusadas sem login;
//  - o `throttle:api` do grupo (60/min por usuário) sai: o desktop usa UM usuário para todas
//    as empresas, e elas dividiriam os 60;
//  - `auth:api` aplica também as regras da credencial (leitura, área, rede, ritmo, validade); credencial
//    sem regra, como a do desktop, segue igual.
// `SomenteLeituraSemAssinatura`: plano vencido, com a regra ligada pela plataforma, lê e não grava, como nas telas.
// `ModuloDoPlano`: sem o módulo no plano, com a regra ligada pela plataforma, a API não abre; o programa de mesa segue.
// `RepeticaoSegura`: com o cabeçalho Idempotency-Key, repetir a mesma gravação não duplica.
$pilha = [LimitaChamadaSemLogin::class, 'throttle:connector', 'log.delphi', 'auth:api', 'timezone', SomenteLeituraSemAssinatura::class.':plano', ModuloDoPlano::class, RepeticaoSegura::class, SemPrecoDeCusto::class, \App\Http\Middleware\EscondeCampos::class];

Route::middleware($pilha)->withoutMiddleware('throttle:api')->prefix('connector/api')->name('connector.')->group(function () {
    // === DELPHI OImpresso endpoints (restaurado do 3.7 — ADR 0021) ===
    // Fluxo primario: Delphi manda JSON com EMPRESA + LICENCIAMENTO;
    // backend cria/atualiza Business + Licenca_Computador; responde
    // 'S;Cliente e equipamento liberados' ou 'N;<motivo>' (string simples).
    // Legacy (3.7): body JSON array com NOME_TABELA=EMPRESA/LICENCIAMENTO, response string S;/N;
    Route::post('processa-dados-cliente', [
        \Modules\Connector\Http\Controllers\Api\LicencaComputadorController::class, 'ProcessaDadosCliente'
    ])->name('delphi.processa-dados-cliente');
    Route::post('salvar-cliente', [
        \Modules\Connector\Http\Controllers\Api\BusinessController::class, 'saveBusiness'
    ])->name('delphi.salvar-cliente');
    Route::post('salvar-equipamento/{business_id}', [
        \Modules\Connector\Http\Controllers\Api\LicencaComputadorController::class, 'saveEquipamentoRota'
    ])->name('delphi.salvar-equipamento');

    // WR Comercial (atual): body JSON flat (cnpj, serial_hd, ...), response JSON estruturado.
    // Services.OImpresso.Registro.pas chama este endpoint apos autenticar em /oauth/token.
    Route::post('oimpresso/registrar', [
        \Modules\Connector\Http\Controllers\Api\OImpressoRegistroController::class, 'registrar'
    ])->name('delphi.oimpresso.registrar');

    // Verificacao de atualizacao — Services.RegistroSistema.pas (VerificarAtualizacao).
    // Body: text/plain "CNPJ;VersaoAtual"
    // Response: text/plain "VersaoNova;VersaoMinObrigatoria" ou "N;VersaoMinObrigatoria"
    // Gerenciado por: business.versao_disponivel + business.versao_obrigatoria (superadmin).
    Route::post('check-update', [
        \Modules\Connector\Http\Controllers\Api\CheckUpdateController::class, 'check'
    ])->name('delphi.check-update');
    // === fim endpoints Delphi ===

    Route::resource('business-location', Modules\Connector\Http\Controllers\Api\BusinessLocationController::class)->only('index', 'show');

    // Contador de pessoas da loja (UC-VLOJ-571, chave `entradas_na_loja`; desligada: 404).
    Route::post('entradas-na-loja', [Modules\Connector\Http\Controllers\Api\EntradasNaLojaController::class, 'store'])->name('entradas-na-loja');

    Route::resource('contactapi', Modules\Connector\Http\Controllers\Api\ContactController::class)->only('index', 'show', 'store', 'update')->middlewareFor('show', 'confere.leitura:contatos');

    Route::post('contactapi-payment', [Modules\Connector\Http\Controllers\Api\ContactController::class, 'contactPay']);

    Route::resource('unit', Modules\Connector\Http\Controllers\Api\UnitController::class)->only('index', 'show');

    Route::resource('taxonomy', 'Modules\Connector\Http\Controllers\Api\CategoryController')->only('index', 'show');

    Route::resource('brand', Modules\Connector\Http\Controllers\Api\BrandController::class)->only('index', 'show');

    Route::resource('product', Modules\Connector\Http\Controllers\Api\ProductController::class)->only('index', 'show')->middleware('confere.leitura:produtos');

    Route::get('selling-price-group', [Modules\Connector\Http\Controllers\Api\ProductController::class, 'getSellingPriceGroup']);

    Route::get('variation/{id?}', [Modules\Connector\Http\Controllers\Api\ProductController::class, 'listVariations'])->middleware('confere.leitura:produtos');

    Route::resource('tax', 'Modules\Connector\Http\Controllers\Api\TaxController')->only('index', 'show');

    Route::resource('table', Modules\Connector\Http\Controllers\Api\TableController::class)->only('index', 'show');

    Route::get('user/loggedin', [Modules\Connector\Http\Controllers\Api\UserController::class, 'loggedin']);
    Route::post('user-registration', [Modules\Connector\Http\Controllers\Api\UserController::class, 'registerUser']);
    Route::resource('user', Modules\Connector\Http\Controllers\Api\UserController::class)->only('index', 'show');

    Route::resource('types-of-service', Modules\Connector\Http\Controllers\Api\TypesOfServiceController::class)->only('index', 'show');

    Route::get('payment-accounts', [Modules\Connector\Http\Controllers\Api\CommonResourceController::class, 'getPaymentAccounts'])->middleware('confere.leitura:contas');

    Route::get('payment-methods', [Modules\Connector\Http\Controllers\Api\CommonResourceController::class, 'getPaymentMethods']);

    Route::resource('sell', Modules\Connector\Http\Controllers\Api\SellController::class)->only('index', 'store', 'show', 'update', 'destroy')->middleware('loja.permitida:transactions')->middlewareFor(['update', 'destroy'], 'um.por.vez');

    Route::post('sell-return', [Modules\Connector\Http\Controllers\Api\SellController::class, 'addSellReturn'])->middleware('loja.permitida:transactions');

    Route::get('list-sell-return', [Modules\Connector\Http\Controllers\Api\SellController::class, 'listSellReturn']);

    Route::post('update-shipping-status', [Modules\Connector\Http\Controllers\Api\SellController::class, 'updateSellShippingStatus'])->middleware('loja.permitida:transactions,id');

    Route::resource('expense', Modules\Connector\Http\Controllers\Api\ExpenseController::class)->only('index', 'show')->middleware(['confere.leitura:despesas', 'loja.permitida:transactions']);
    Route::resource('expense', Modules\Connector\Http\Controllers\Api\ExpenseController::class)->only('store', 'update')->middleware('loja.permitida:transactions');
    Route::get('expense-refund', [Modules\Connector\Http\Controllers\Api\ExpenseController::class, 'listExpenseRefund'])->middleware('confere.leitura:despesas');

    Route::get('expense-categories', [Modules\Connector\Http\Controllers\Api\ExpenseController::class, 'listExpenseCategories']);

    Route::resource('cash-register', Modules\Connector\Http\Controllers\Api\CashRegisterController::class)->only('index', 'show')->middleware('confere.leitura:caixa');
    Route::resource('cash-register', Modules\Connector\Http\Controllers\Api\CashRegisterController::class)->only('store');

    Route::get('business-details', [Modules\Connector\Http\Controllers\Api\CommonResourceController::class, 'getBusinessDetails']);

    Route::get('profit-loss-report', [Modules\Connector\Http\Controllers\Api\CommonResourceController::class, 'getProfitLoss'])->middleware('confere.leitura:lucro');

    Route::get('product-stock-report', [Modules\Connector\Http\Controllers\Api\CommonResourceController::class, 'getProductStock'])->middleware('confere.leitura:estoque');
    Route::get('notifications', [Modules\Connector\Http\Controllers\Api\CommonResourceController::class, 'getNotifications']);

    // US-RB-079 — contratos e faturas da mensalidade, só leitura.
    Route::get('mensalidade/contratos', [Modules\Connector\Http\Controllers\Api\MensalidadeController::class, 'contratos']);
    Route::get('mensalidade/contratos/{id}', [Modules\Connector\Http\Controllers\Api\MensalidadeController::class, 'contratoUnico'])->whereNumber('id');
    Route::get('mensalidade/faturas', [Modules\Connector\Http\Controllers\Api\MensalidadeController::class, 'faturas']);
    Route::get('mensalidade/faturas/{id}', [Modules\Connector\Http\Controllers\Api\MensalidadeController::class, 'faturaUnica'])->whereNumber('id');

    Route::get('active-subscription', [Modules\Connector\Http\Controllers\Api\SuperadminController::class, 'getActiveSubscription']);
    Route::get('packages', [Modules\Connector\Http\Controllers\Api\SuperadminController::class, 'getPackages']);

    // Presença do Essentials CEDE ao Ponto (D1 [W] 2026-09-05; ADR 0014 emenda): os 3 endpoints
    // respondem 410 apontando pro Ponto. Os métodos antigos do controller ficam (o dado de
    // essentials_attendances migra em PR próprio).
    Route::get('get-attendance/{user_id}', [Modules\Connector\Http\Controllers\Api\AttendanceController::class, 'cedidoAoPonto']);
    Route::post('clock-in', [Modules\Connector\Http\Controllers\Api\AttendanceController::class, 'cedidoAoPonto']);
    Route::post('clock-out', [Modules\Connector\Http\Controllers\Api\AttendanceController::class, 'cedidoAoPonto']);
    Route::get('holidays', [Modules\Connector\Http\Controllers\Api\AttendanceController::class, 'getHolidays']);
    Route::post('update-password', [Modules\Connector\Http\Controllers\Api\UserController::class, 'updatePassword']);
    Route::post('forget-password', [Modules\Connector\Http\Controllers\Api\UserController::class, 'forgetPassword']);
    Route::get('get-location', [Modules\Connector\Http\Controllers\Api\CommonResourceController::class, 'getLocation']);

    Route::get('new_product', [Modules\Connector\Http\Controllers\Api\ProductSellController::class, 'newProduct'])->name('new_product')->middleware('confere.leitura:produtos');
    Route::get('new_sell', [Modules\Connector\Http\Controllers\Api\ProductSellController::class, 'newSell'])->name('new_sell');
    Route::get('new_contactapi', [Modules\Connector\Http\Controllers\Api\ProductSellController::class, 'newContactApi'])->name('new_contactapi')->middleware('confere.leitura:contatos');
});

// CRM: grupo separado, mesma política de limite
Route::middleware($pilha)->withoutMiddleware('throttle:api')->prefix('connector/api/crm')->name('connector.crm.')->group(function () {
    Route::resource('follow-ups', 'Modules\Connector\Http\Controllers\Api\Crm\FollowUpController')->only('index', 'store', 'show', 'update');

    Route::get('follow-up-resources', [Modules\Connector\Http\Controllers\Api\Crm\FollowUpController::class, 'getFollowUpResources']);

    Route::get('leads', [Modules\Connector\Http\Controllers\Api\Crm\FollowUpController::class, 'getLeads'])->middleware('confere.leitura:leads');

    Route::post('call-logs', [Modules\Connector\Http\Controllers\Api\Crm\CallLogsController::class, 'saveCallLogs']);
});
