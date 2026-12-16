<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Webhook\WebhookEventId;

/**
 * Recebe os avisos do C6 (Bolepix v2).
 *
 * Rota: POST /paymentgateway/webhooks/c6/{businessId}?token=<webhook_token>
 * Sem auth middleware (chamado pelo C6). A URL com o token é cadastrada no C6 pelo
 * `php artisan paymentgateway:c6:register-webhook`.
 *
 * O aviso do C6 não é assinado (webhook-api v1.0.12): serve só de gatilho. O valor e a
 * situação vêm da consulta ao banco no ConferirCobrancaDoAvisoJob, nunca do corpo do aviso.
 * Formato: {external_id, date_time, status, client_id, partner_id, service, information}, com
 * `information` = JSON do boleto (de onde sai o `external_reference_id` da cobrança).
 *
 * A empresa pode ter credencial de sandbox e de produção ativas ao mesmo tempo, cada uma com o
 * seu client_id. Vale a credencial cujo client_id (e token) o aviso confere.
 */
class C6WebhookController extends Controller
{
    public function __construct(private WebhookProcessor $processor)
    {
    }

    public function handle(Request $request, int $businessId): JsonResponse
    {
        // SUPERADMIN: webhook externo (C6) sem sessão autenticada; as credenciais são lidas pelo businessId da rota e conferidas antes de qualquer write.
        $credenciais = PaymentGatewayCredential::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->where('gateway_key', 'c6')
            ->where('ativo', true)
            ->orderByDesc('id')
            ->get();

        if ($credenciais->isEmpty()) {
            Log::warning('paymentgateway.c6.webhook.credential_not_found', [
                'business_id' => $businessId,
            ]);

            return response()->json([
                'ok'    => false,
                'error' => 'credential_not_found',
            ], 404);
        }

        $credential = $credenciais->first(
            fn (PaymentGatewayCredential $c) => $this->processor->validateSignature('c6', $request, $c)
        );

        if (! $credential) {
            Log::warning('paymentgateway.c6.webhook.signature_invalid', [
                'business_id' => $businessId,
            ]);

            return response()->json([
                'ok'    => false,
                'error' => 'signature_invalid',
            ], 401);
        }

        $eventName = (string) $request->input('status', 'unknown');
        // `external_id` é o id do OBJETO (o boleto), não do aviso: compõe com a situação para o
        // aviso de pago não ser descartado como duplicata do de criado (auditoria PG 2.3).
        $objeto = (string) $request->input('external_id', '');
        $eventId = $objeto !== ''
            ? WebhookEventId::daCobranca($objeto, '', $request->all())
            : md5($eventName . json_encode($request->all()));

        return $this->processor->handle(
            gatewayKey: 'c6',
            request: $request,
            businessId: $businessId,
            eventName: $eventName,
            eventId: $eventId,
            signatureValid: true,
            credential: $credential,
        );
    }
}
