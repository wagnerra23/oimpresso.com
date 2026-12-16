<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;

/**
 * Recebe os avisos de liquidação da API de Cobrança do Sicredi.
 *
 * Rota: POST /paymentgateway/webhooks/sicredi-api/{businessId}?token=<webhook_token>
 * Sem auth middleware (chamado pelo Sicredi). A URL com o token é cadastrada no contrato de
 * webhook pelo `php artisan paymentgateway:sicredi:register-webhook`.
 *
 * O manual (v4.0, seção 23) diz que o endpoint "não deve possuir qualquer tipo de autenticação" e
 * que o Sicredi espera HTTP 200 em até 10 segundos. O aviso não é assinado: o token aleatório na
 * URL garante que só quem recebeu a URL aciona a conferência, e o valor vem da consulta ao banco
 * no ConferirCobrancaDoAvisoJob, nunca do aviso. O token sai do payload gravado.
 */
class SicrediApiWebhookController extends Controller
{
    public function __construct(private WebhookProcessor $processor)
    {
    }

    public function handle(Request $request, int $businessId): JsonResponse
    {
        // SUPERADMIN: webhook externo (Sicredi) sem sessão autenticada; as credenciais são lidas pelo businessId da rota e conferidas antes de qualquer write.
        $credenciais = PaymentGatewayCredential::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->where('gateway_key', 'sicredi_api')
            ->where('ativo', true)
            ->orderByDesc('id')
            ->get();

        if ($credenciais->isEmpty()) {
            Log::warning('paymentgateway.sicredi.webhook.credential_not_found', ['business_id' => $businessId]);

            return response()->json(['ok' => false, 'error' => 'credential_not_found'], 404);
        }

        $credential = $credenciais->first(
            fn (PaymentGatewayCredential $c) => $this->processor->validateSignature('sicredi_api', $request, $c)
        );

        if (! $credential) {
            Log::warning('paymentgateway.sicredi.webhook.signature_invalid', ['business_id' => $businessId]);

            return response()->json(['ok' => false, 'error' => 'signature_invalid'], 401);
        }

        $request->query->remove('token');
        $eventName = (string) $request->input('movimento', 'unknown');
        $eventId = (string) $request->input('idEventoWebhook', '');

        return $this->processor->handle(
            gatewayKey: 'sicredi_api',
            request: $request,
            businessId: $businessId,
            eventName: $eventName,
            // idEventoWebhook é único por evento: a repetição da entrega traz o mesmo id.
            eventId: $eventId !== '' ? $eventId : md5($eventName . json_encode($request->all())),
            signatureValid: true,
            credential: $credential,
        );
    }
}
