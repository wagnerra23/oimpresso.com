<?php

use App\Http\Middleware\SoComTodasAsContas;
use Illuminate\Support\Facades\Route;
use Modules\RecurringBilling\Http\Controllers\ConfiguracoesController;
use Modules\RecurringBilling\Http\Controllers\ContratosController;
use Modules\RecurringBilling\Http\Controllers\InstallController;
use Modules\RecurringBilling\Http\Controllers\InterWebhookController;
use Modules\RecurringBilling\Http\Controllers\InvoiceController;
use Modules\RecurringBilling\Http\Controllers\PlanController;
use Modules\RecurringBilling\Http\Controllers\RecurringBillingController;
use Modules\RecurringBilling\Http\Controllers\SubscriptionEventController;
use Modules\RecurringBilling\Http\Controllers\SubscriptionFavoriteController;
use Modules\RecurringBilling\Http\Controllers\SubscriptionNoteController;
use Modules\RecurringBilling\Http\Middleware\RecurringBillingLiberado;

/*
|--------------------------------------------------------------------------
| Web Routes — RecurringBilling
|--------------------------------------------------------------------------
*/

// Install routes (acessadas via /manage-modules link "Install").
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('recurringbilling')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

// Rota canônica nova (v9,75 Ondas 3+4+5 — Inertia Page Cobrança Recorrente).
// Onda 7 v9,75 — Page Inertia Faturas (reusa InvoiceController existente).
// Skill `sidebar-menu-arch`: DataController.modifyAdminMenu aponta pra esta rota nomeada.
// RecurringBillingLiberado: pacote `recurringbilling_module` em TODA rota do grupo. Até
// 2026-11-19 só o menu conferia, e a URL abria para empresa sem o pacote.
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', RecurringBillingLiberado::class])
    ->prefix('recurring-billing')
    ->group(function () {
        Route::get('/', [RecurringBillingController::class, 'index'])
            ->name('recurring-billing.index');

        // Onda 21 v9,75 — autocomplete cliente do drawer (busca debounced).
        Route::get('/contacts/search', [RecurringBillingController::class, 'searchContacts'])
            ->name('recurring-billing.contacts.search');

        // Onda 3 v9,75 — store/cancelar/pausar/reativar Subscription.
        Route::post('/', [RecurringBillingController::class, 'store'])
            ->name('recurring-billing.store');
        // Onda 23 v9,75 — editar cobrança (valor/ciclo/forma) via serviço existente.
        Route::put('/{id}', [RecurringBillingController::class, 'update'])
            ->whereNumber('id')
            ->name('recurring-billing.update');
        Route::post('/{id}/cancelar', [RecurringBillingController::class, 'cancelar'])
            ->whereNumber('id')
            ->name('recurring-billing.cancelar');
        Route::post('/{id}/pausar', [RecurringBillingController::class, 'pausar'])
            ->whereNumber('id')
            ->name('recurring-billing.pausar');
        Route::post('/{id}/reativar', [RecurringBillingController::class, 'reativar'])
            ->whereNumber('id')
            ->name('recurring-billing.reativar');
        // US-RB-020 — pede a recorrência do Pix Automático (BCB) e devolve o QR para o cliente aprovar.
        Route::post('/{id}/pix-automatico', [RecurringBillingController::class, 'solicitarPixAutomatico'])
            ->whereNumber('id')
            ->name('recurring-billing.pix-automatico');

        // Onda 9 v9,75 — Notes + Favorites por usuário (substitui localStorage Cowork).
        Route::post('/{subscriptionId}/notes', [SubscriptionNoteController::class, 'store'])
            ->whereNumber('subscriptionId')
            ->name('recurring-billing.notes.store');
        Route::delete('/{subscriptionId}/notes/{noteId}', [SubscriptionNoteController::class, 'destroy'])
            ->whereNumber('subscriptionId')->whereNumber('noteId')
            ->name('recurring-billing.notes.destroy');
        Route::post('/{subscriptionId}/notes/{noteId}/pin', [SubscriptionNoteController::class, 'togglePin'])
            ->whereNumber('subscriptionId')->whereNumber('noteId')
            ->name('recurring-billing.notes.pin');
        Route::post('/{subscriptionId}/favorite', [SubscriptionFavoriteController::class, 'toggle'])
            ->whereNumber('subscriptionId')
            ->name('recurring-billing.favorite');

        // Onda 16 v9,75 — Timeline append-only (events + notes humanas no mesmo stream).
        Route::get('/{subscriptionId}/events', [SubscriptionEventController::class, 'index'])
            ->whereNumber('subscriptionId')
            ->name('recurring-billing.events.index');
        Route::post('/{subscriptionId}/events', [SubscriptionEventController::class, 'store'])
            ->whereNumber('subscriptionId')
            ->name('recurring-billing.events.store');

        // Onda 20 v9,75 — Reenviar NFe wire (delega pra NfeBrasil canon endpoint).
        Route::post('/{subscriptionId}/reenviar-nfe', [RecurringBillingController::class, 'reenviarNfe'])
            ->whereNumber('subscriptionId')
            ->name('recurring-billing.reenviar-nfe');

        Route::get('/faturas', [InvoiceController::class, 'index'])->middleware(SoComTodasAsContas::class)
            ->name('recurring-billing.faturas.index');

        // Onda 8 v9,75 — Page Configurações (gateways · régua dunning · NFe auto · webhooks).
        // US-RB-072 — o contrato da mensalidade. Cada ação confere a função ligada na empresa.
        Route::prefix('contratos')->middleware(SoComTodasAsContas::class)->group(function () {
            Route::get('/', [ContratosController::class, 'index'])->name('recurring-billing.contratos.index');
            Route::post('/funcoes', [ContratosController::class, 'funcoes'])->name('recurring-billing.contratos.funcoes');
            Route::get('/exportar/{o}', [ContratosController::class, 'exportar'])->whereIn('o', ['contratos', 'faturas'])->name('recurring-billing.contratos.exportar');
            Route::post('/importar', [ContratosController::class, 'importar'])->name('recurring-billing.contratos.importar');
            Route::post('/acordo', [ContratosController::class, 'acordo'])->name('recurring-billing.contratos.acordo');
            Route::post('/confiar/{contato}', [ContratosController::class, 'confiar'])->whereNumber('contato')->name('recurring-billing.contratos.confiar');
            Route::post('/desbloquear/{contato}', [ContratosController::class, 'desbloquear'])->whereNumber('contato')->name('recurring-billing.contratos.desbloquear');
            Route::post('/indices', [ContratosController::class, 'indices'])->middleware('throttle:6,1')->name('recurring-billing.contratos.indices');
            Route::post('/faturas/{fatura}/vencimento', [ContratosController::class, 'vencimento'])->whereNumber('fatura')->name('recurring-billing.contratos.vencimento');
            Route::post('/faturas/{fatura}/perda', [ContratosController::class, 'perda'])->whereNumber('fatura')->name('recurring-billing.contratos.perda');
            Route::post('/faturas/{fatura}/devolver', [ContratosController::class, 'devolver'])->whereNumber('fatura')->name('recurring-billing.contratos.devolver');
            Route::post('/custo', [ContratosController::class, 'custo'])->name('recurring-billing.contratos.custo');
            Route::post('/risco/ia', [ContratosController::class, 'explicarRisco'])->middleware('throttle:10,1')->name('recurring-billing.contratos.risco.ia');
            Route::post('/reajuste', [ContratosController::class, 'reajuste'])->name('recurring-billing.contratos.reajuste');
            Route::post('/reajuste/{lote}/{acao}', [ContratosController::class, 'loteDoReajuste'])->whereUuid('lote')->whereIn('acao', ['aprovar', 'recusar', 'desfazer'])
                ->name('recurring-billing.contratos.reajuste.lote');
            Route::post('/cupons', [ContratosController::class, 'cupom'])->name('recurring-billing.contratos.cupom');
            Route::post('/cupons/{id}/encerrar', [ContratosController::class, 'encerrarCupom'])->whereNumber('id')->name('recurring-billing.contratos.cupom.encerrar');
        });
        Route::get('/{id}/contrato', [ContratosController::class, 'show'])->whereNumber('id')->name('recurring-billing.contrato.show');
        Route::post('/{id}/contrato/arquivo', [ContratosController::class, 'anexar'])->whereNumber('id')->name('recurring-billing.contrato.anexar');
        Route::get('/{id}/contrato/arquivo', [ContratosController::class, 'arquivo'])->whereNumber('id')->name('recurring-billing.contrato.arquivo');
        Route::get('/{id}/contrato/mensagem/{tipo}', [ContratosController::class, 'mensagem'])->whereNumber('id')
            ->whereIn('tipo', ['cobranca', 'renovacao', 'reajuste', 'teste', 'ficar'])->name('recurring-billing.contrato.mensagem');
        Route::post('/{id}/contrato/mensagem/{tipo}/ia', [ContratosController::class, 'reescrever'])->whereNumber('id')->middleware('throttle:10,1')
            ->whereIn('tipo', ['cobranca', 'renovacao', 'reajuste', 'teste', 'ficar'])->name('recurring-billing.contrato.mensagem.ia');
        Route::post('/{id}/contrato/{acao}', [ContratosController::class, 'agir'])->whereNumber('id')->where('acao', '[a-z_]+')->name('recurring-billing.contrato.agir');

        Route::get('/configuracoes', [ConfiguracoesController::class, 'index'])
            ->name('recurring-billing.configuracoes.index');

        // Onda 6 — CRUD Planos (FQCN obrigatório, regra .claude/rules/routes.md).
        Route::prefix('planos')->group(function () {
            Route::get('/', [PlanController::class, 'index'])
                ->name('recurring-billing.planos.index');
            Route::get('/novo', [PlanController::class, 'create'])
                ->name('recurring-billing.planos.create');
            Route::post('/', [PlanController::class, 'store'])
                ->name('recurring-billing.planos.store');
            Route::get('/{id}/editar', [PlanController::class, 'edit'])
                ->whereNumber('id')
                ->name('recurring-billing.planos.edit');
            Route::put('/{id}', [PlanController::class, 'update'])
                ->whereNumber('id')
                ->name('recurring-billing.planos.update');
            Route::delete('/{id}', [PlanController::class, 'destroy'])
                ->whereNumber('id')
                ->name('recurring-billing.planos.destroy');
        });
    });

// Onda 10 v9,75 — CUTOVER: rotas legacy /recurringbilling REMOVIDAS, agora
// redireciona 301 (permanent) pra rota canônica /recurring-billing.
// Pré-canary G1 Martinho: pattern reusa "design literal copy" (ADR 0104 §5
// CUTOVER + canary 7d). Resource legacy fica como redirect-only.
Route::redirect('/recurringbilling', '/recurring-billing', 301);
Route::middleware(['web'])->group(function () {
    Route::get('/recurringbilling/{any}', function ($any) {
        return redirect('/recurring-billing/' . ltrim($any, '/'), 301);
    })->where('any', '.*');
});

// US-RB-042 — cancelamento de invoice via gateway + audit log + permissão
Route::middleware(['web', 'auth', 'SetSessionData', RecurringBillingLiberado::class])
    ->prefix('financeiro')
    ->group(function () {
        Route::post('rb-invoices/{invoice}/cancelar', [InvoiceController::class, 'cancel'])
            ->name('rb-invoices.cancel');
        // US-RECURRINGBILLING-003 — gera (ou devolve) o boleto da fatura pelo PaymentGateway
        Route::post('rb-invoices/{invoice}/boleto', [InvoiceController::class, 'boleto'])
            ->name('rb-invoices.boleto');
    });

// US-RB-047 — webhook PIX Inter (público, validação shared secret no header).
// Wagner configura URL no Inter via PUT /webhooks/pix-recebidos. CSRF excluído
// no VerifyCsrfToken via /webhook/* (já existente pra Asaas).
// D8.a Security — throttle:60,1 (60 req/min). Defesa burst/replay storm.
Route::post('/webhooks/inter/pix/{businessId}', [InterWebhookController::class, 'handle'])
    ->where('businessId', '[0-9]+')
    ->middleware('throttle:60,1')
    ->name('webhooks.inter.pix');

// US-RB-074 — a página do cliente: contrato, faturas e troca da forma de pagamento, por link assinado e com validade.
// Sem login: a assinatura do link carrega a empresa e o cliente, e a função `portal` precisa estar ligada na empresa.
Route::middleware(['web', 'throttle:30,1'])->group(function () {
    Route::get('/mensalidade/{empresa}/{cliente}', [\Modules\RecurringBilling\Http\Controllers\Publico\PortalDaMensalidadeController::class, 'show'])
        ->whereNumber(['empresa', 'cliente'])->name('mensalidade.portal.show');
    Route::post('/mensalidade/{empresa}/{cliente}/forma', [\Modules\RecurringBilling\Http\Controllers\Publico\PortalDaMensalidadeController::class, 'forma'])
        ->whereNumber(['empresa', 'cliente'])->name('mensalidade.portal.forma');
});
