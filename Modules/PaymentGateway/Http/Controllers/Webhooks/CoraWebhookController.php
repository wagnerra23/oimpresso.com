<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;

/**
 * Recebe os avisos da Cora (Integração Direta).
 *
 * Rota: POST /paymentgateway/webhooks/cora/{businessId}?token=<webhook_token>
 * Sem auth middleware (chamado pela Cora). A URL com o token é cadastrada na Cora pelo
 * `php artisan paymentgateway:cora:register-webhook`.
 *
 * O aviso da Cora vem SEM corpo: só os headers `webhook-event-id` (evt_...), `webhook-event-type`
 * (ex. `invoice.PAID`) e `webhook-resource-id` (inv_...). Não é assinado: serve só de gatilho. O
 * valor e a situação vêm da consulta ao banco no ConferirCobrancaDoAvisoJob, nunca do aviso.
 *
 * A empresa pode ter credencial de stage e de produção ativas: vale a credencial cujo token a URL
 * traz. O token sai do payload gravado (ele é segredo da credencial).
 */
class CoraWebhookController extends Controller
{
    public function __construct(private WebhookProcessor $processor)
    {
    }

    public function handle(Request $request, int $businessId): JsonResponse
    {
        // SUPERADMIN: webhook externo (Cora) sem sessão autenticada; as credenciais são lidas pelo businessId da rota e conferidas antes de qualquer write.
        $credenciais = PaymentGatewayCredential::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->where('gateway_key', 'cora')
            ->where('ativo', true)
            ->orderByDesc('id')
            ->get();

        if ($credenciais->isEmpty()) {
            Log::warning('paymentgateway.cora.webhook.credential_not_found', ['business_id' => $businessId]);

            return response()->json(['ok' => false, 'error' => 'credential_not_found'], 404);
        }

        $credential = $credenciais->first(
            fn (PaymentGatewayCredential $c) => $this->processor->validateSignature('cora', $request, $c)
        );

        if (! $credential) {
            Log::warning('paymentgateway.cora.webhook.signature_invalid', ['business_id' => $businessId]);

            return response()->json(['ok' => false, 'error' => 'signature_invalid'], 401);
        }

        $eventId = (string) $request->header('webhook-event-id', '');
        $eventName = (string) $request->header('webhook-event-type', 'unknown');

        // O aviso não tem corpo: os headers viram o payload que o driver lê e que fica gravado.
        $request->query->remove('token');
        $request->merge([
            'webhook-event-id'    => $eventId,
            'webhook-event-type'  => $eventName,
            'webhook-resource-id' => (string) $request->header('webhook-resource-id', ''),
        ]);

        return $this->processor->handle(
            gatewayKey: 'cora',
            request: $request,
            businessId: $businessId,
            eventName: $eventName,
            // evt_... é único por aviso: a Cora reenvia o mesmo id quando repete a entrega.
            eventId: $eventId !== '' ? $eventId : md5($eventName . json_encode($request->all())),
            signatureValid: true,
            credential: $credential,
        );
    }
}
