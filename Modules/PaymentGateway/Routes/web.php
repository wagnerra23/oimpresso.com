<?php

use Illuminate\Support\Facades\Route;
use Modules\PaymentGateway\Http\Controllers\InstallController;
use Modules\PaymentGateway\Http\Controllers\Settings\CobrancaCnabArquivosController;
use Modules\PaymentGateway\Http\Controllers\Settings\InterRemessaController;
use Modules\PaymentGateway\Http\Controllers\Settings\PaymentGatewaysCnabRetornoController;
use Modules\PaymentGateway\Http\Controllers\Settings\PaymentGatewaysController;
use Modules\PaymentGateway\Http\Controllers\TefController;
use Modules\PaymentGateway\Http\Controllers\Webhooks\AsaasWebhookController;
use Modules\PaymentGateway\Http\Controllers\Webhooks\BcbPixWebhookController;
use Modules\PaymentGateway\Http\Controllers\Webhooks\C6WebhookController;
use Modules\PaymentGateway\Http\Controllers\Webhooks\CoraWebhookController;
use Modules\PaymentGateway\Http\Controllers\Webhooks\SicrediApiWebhookController;
use Modules\PaymentGateway\Http\Controllers\Webhooks\InterPixWebhookController;
use Modules\PaymentGateway\Http\Controllers\Webhooks\InterWebhookController;
use Modules\PaymentGateway\Http\Controllers\Webhooks\PagarmeWebhookController;
use Modules\PaymentGateway\Http\Controllers\Webhooks\SicoobApiWebhookController;

/*
|--------------------------------------------------------------------------
| Web Routes — PaymentGateway
|--------------------------------------------------------------------------
|
| ADR 0170:
|   Onda 1 — Install routes (autenticadas, prefix paymentgateway/)
|   Onda 3 — Webhooks endpoints SEM auth (chamados externamente)
|            Rotas novas em /paymentgateway/webhooks/* paralelas às de RB.
|            Cutover real (DNS/proxy) fica pra Onda 3.5.
|
*/

// ─── Install (Onda 1) ────────────────────────────────────────────────────
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('paymentgateway')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

// ─── Settings UI (Onda 4d.3 F3 Tela 2) ───────────────────────────────────
// Persona Wagner / superadmin / owner. Stack canon UPOS auth.
// Charter: Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/Index.charter.md
//
// `can:business_settings.access` no GRUPO (auditoria PaymentGateway L0, 2026-11-19): até aqui
// qualquer usuário logado da empresa trocava api_key/webhook_secret, apagava credencial e subia
// retorno CNAB que dá baixa em cobrança. É a permissão das Configurações da empresa no UltimatePOS
// (PermissionsTableSeeder, tela de papéis); o papel `Admin#{biz}` passa pelo Gate::before. Os
// docblocks antigos citavam `system_settings.access`, que não existe no repo — nenhum papel
// conseguiria recebê-la. Permissões granulares `paymentgateway.*` são decisão B1 do [W].
// Contrato: Modules/PaymentGateway/Tests/Feature/Settings/PaymentGatewaysPermissaoContratoTest.php
Route::middleware(['web', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'can:business_settings.access'])
    ->prefix('settings')
    ->name('settings.')
    ->group(function () {
        Route::get('payment-gateways', [PaymentGatewaysController::class, 'index'])
            ->name('payment-gateways.index');

        // Onda 5 (2026-05-19) — completa wizard SheetNovoGateway (UI F3 PR #1135).
        Route::post('payment-gateways', [PaymentGatewaysController::class, 'store'])
            ->name('payment-gateways.store');

        Route::put('payment-gateways/{credentialId}', [PaymentGatewaysController::class, 'update'])
            ->whereNumber('credentialId')
            ->name('payment-gateways.update');

        Route::delete('payment-gateways/{credentialId}', [PaymentGatewaysController::class, 'destroy'])
            ->whereNumber('credentialId')
            ->name('payment-gateways.destroy');

        Route::post('payment-gateways/health-check', [PaymentGatewaysController::class, 'healthCheck'])
            ->name('payment-gateways.health-check.all');

        Route::post('payment-gateways/{credentialId}/health-check', [PaymentGatewaysController::class, 'healthCheck'])
            ->whereNumber('credentialId')
            ->name('payment-gateways.health-check');

        Route::post('payment-gateways/{credentialId}/toggle', [PaymentGatewaysController::class, 'toggle'])
            ->whereNumber('credentialId')
            ->name('payment-gateways.toggle');

        // Onda 4e.UI (gap P0 estado-da-arte 2026-05-23): audit trail per credential.
        Route::get('payment-gateways/{credentialId}/history', [PaymentGatewaysController::class, 'history'])
            ->whereNumber('credentialId')
            ->name('payment-gateways.history');

        // Onda 4e.UI #2 (gap P0 estado-da-arte 2026-05-23): webhook events per credential.
        Route::get('payment-gateways/{credentialId}/webhook-events', [PaymentGatewaysController::class, 'webhookEvents'])
            ->whereNumber('credentialId')
            ->name('payment-gateways.webhook-events');

        // Onda 4e gap #3 (audit 2026-05-23): quota tracking MVP — count
        // cobrancas/mês per credencial agrupado por tipo. Sem contador persistido.
        Route::get('payment-gateways/{credentialId}/quota', [PaymentGatewaysController::class, 'quota'])
            ->whereNumber('credentialId')
            ->name('payment-gateways.quota');

        // P-157 — arquivos de um boleto emitido por CNAB: remessa (.rem pro banco) e PDF pro cliente.
        Route::get('payment-gateways/cobrancas/{cobrancaId}/remessa', [CobrancaCnabArquivosController::class, 'remessa'])
            ->whereNumber('cobrancaId')
            ->name('payment-gateways.cobrancas.remessa');

        Route::get('payment-gateways/cobrancas/{cobrancaId}/boleto', [CobrancaCnabArquivosController::class, 'boleto'])
            ->whereNumber('cobrancaId')
            ->name('payment-gateways.cobrancas.boleto');
    });

// ─── Arquivos trocados com o banco ───────────────────────────────────────
// Fora do grupo das configurações desde 2026-12-24 ([W]: a troca de arquivos ganha uma permissão só dela, que ninguém
// recebe até ele dar). A regra `trocar-arquivos-com-o-banco` (PaymentGatewayServiceProvider) aceita
// `paymentgateway.arquivos.trocar` ou `business_settings.access`; cadastro e chaves da conta seguem só com a segunda.
Route::middleware(['web', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'can:trocar-arquivos-com-o-banco'])
    ->prefix('settings')
    ->name('settings.')
    ->group(function () {
        // Onda 4f.0 — Fundação CNAB compartilhada (ADR 0170-drivers-separados).
        // Upload manual de arquivo retorno CNAB (240/400) → prévia → confirmação → Job CnabRetornoProcessor.
        // Tela: histórico de uploads + form upload.
        Route::get('payment-gateways/{credentialId}/cnab-retorno', [PaymentGatewaysCnabRetornoController::class, 'index'])
            ->whereNumber('credentialId')
            ->name('payment-gateways.cnab-retorno.index');

        Route::post('payment-gateways/{credentialId}/cnab-retorno', [PaymentGatewaysCnabRetornoController::class, 'store'])
            ->whereNumber('credentialId')
            ->name('payment-gateways.cnab-retorno.store');

        // Auditoria PG 4.3 — o arquivo só é aplicado depois da prévia e desta confirmação.
        Route::post('payment-gateways/{credentialId}/cnab-retorno/{uploadId}/confirmar', [PaymentGatewaysCnabRetornoController::class, 'confirmar'])
            ->whereNumber('credentialId')
            ->whereNumber('uploadId')
            ->name('payment-gateways.cnab-retorno.confirmar');

        // Inter por arquivo ([W] 2026-12-24): um arquivo de envio com o lote. Gerar não envia ao banco.
        Route::post('payment-gateways/{credentialId}/remessa', [InterRemessaController::class, 'gerar'])
            ->whereNumber('credentialId')
            ->name('payment-gateways.remessa.gerar');
        Route::get('payment-gateways/{credentialId}/remessa/{nome}', [InterRemessaController::class, 'baixar'])
            ->whereNumber('credentialId')
            ->where('nome', 'CI400_001_[0-9]{7}\.REM')
            ->name('payment-gateways.remessa.baixar');
    });

// ─── Webhooks (Onda 3) ───────────────────────────────────────────────────
// SEM 'auth'/'authh' — chamados externamente pelo gateway.
// HMAC validation chega na Onda 4 quando drivers reais existirem.
// Limite por IP só nas rotas de webhook (auditoria 2026-11-19, 3.2): rota pública,
// sem auth, que consulta credencial a cada chamada. 300/min cabe as rajadas de
// reenvio dos gateways; settings e TEF não entram.
Route::middleware(['web', 'throttle:300,1,pg-webhook'])
    ->prefix('paymentgateway/webhooks')
    ->group(function () {
        Route::post('inter/{businessId}', [InterWebhookController::class, 'handle'])
            ->whereNumber('businessId')
            ->name('paymentgateway.webhooks.inter');

        Route::post('c6/{businessId}', [C6WebhookController::class, 'handle'])
            ->whereNumber('businessId')
            ->name('paymentgateway.webhooks.c6');

        Route::post('cora/{businessId}', [CoraWebhookController::class, 'handle'])
            ->whereNumber('businessId')
            ->name('paymentgateway.webhooks.cora');

        Route::post('sicredi-api/{businessId}', [SicrediApiWebhookController::class, 'handle'])
            ->whereNumber('businessId')
            ->name('paymentgateway.webhooks.sicredi-api');

        Route::post('asaas/{businessId}', [AsaasWebhookController::class, 'handle'])
            ->whereNumber('businessId')
            ->name('paymentgateway.webhooks.asaas');

        Route::post('bcb-pix/{businessId}', [BcbPixWebhookController::class, 'handle'])
            ->whereNumber('businessId')
            ->name('paymentgateway.webhooks.bcb-pix');

        // Onda 4e — driver Pagar.me v5 (Stone group)
        // HMAC signature X-Hub-Signature-256 validada no controller.
        Route::post('pagarme/{businessId}', [PagarmeWebhookController::class, 'handle'])
            ->whereNumber('businessId')
            ->name('paymentgateway.webhooks.pagarme');

        // Onda 4f.sicoob_api — US-FIN-044 PR4. HMAC `x-sicoob-signature`
        // raw body. Eventos cobranca.liquidada/vencida/cancelada.
        Route::post('sicoob-api/{businessId}', [SicoobApiWebhookController::class, 'handle'])
            ->whereNumber('businessId')
            ->name('paymentgateway.webhooks.sicoob-api');
    });

// ─── Webhook PIX Inter US-FIN-032 (Onda 26) ──────────────────────────────
// Endpoint dedicado /webhooks/inter/{credentialId} com HMAC signature
// obrigatória (header x-inter-signature) + idempotência por (cred_id, txid)
// + Job worker enfileirado pra resolver cobranca → titulo.
// SEM auth — chamado pelo Inter externamente.
Route::middleware(['web', 'throttle:300,1,pg-webhook'])
    ->group(function () {
        Route::post('webhooks/inter/{credentialId}', [InterPixWebhookController::class, 'handle'])
            ->whereNumber('credentialId')
            ->name('paymentgateway.webhooks.inter.pix');
    });

// ─── Maquininha integrada ao caixa — TEF (US-SELL-075) ─────────────────
// JSON para a linha de pagamento do caixa. Flag SELLS_TEF_ENABLED
// desligada → 404 no controller.
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'CheckUserLogin'])
    ->prefix('paymentgateway/tef')
    ->name('sells.tef.')
    ->group(function () {
        Route::post('cobrancas', [TefController::class, 'store'])->name('store');
        Route::get('cobrancas/{id}', [TefController::class, 'show'])->whereNumber('id')->name('show');
    });
