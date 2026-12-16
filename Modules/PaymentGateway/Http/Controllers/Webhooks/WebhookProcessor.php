<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Http\Controllers\Webhooks;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Support\Privacy\PiiRedactor;
use Modules\PaymentGateway\Models\GatewayWebhookEvent;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Webhook\CobrancaWebhookResolver;

/**
 * Service compartilhado entre Webhook Controllers do PaymentGateway.
 *
 * Onda 3 — ADR 0170 / US-PG-002 (audit-senior 2026-05-25 VULN SEC P0-#2).
 *
 * Responsabilidades:
 *   1. Validar HMAC/token/mTLS signature via strategy por driver_key
 *      (asaas/inter/c6/bcb_pix) — método público validateSignature()
 *   2. Persistir o evento em gateway_webhook_events (idempotência via
 *      UNIQUE(business_id, gateway_key, gateway_event_id))
 *   3. Resposta 200 quando signature OK (gateway re-envia se demorar)
 *   4. Logar com PII redacted (LGPD)
 *
 * Strategy signature por driver_key:
 *   - asaas   → header `asaas-access-token` ≡ config_json.webhook_token
 *               (Asaas changelog fev/2026 — token estático, não HMAC)
 *   - inter   → HMAC-SHA256 raw body via header `x-inter-signature`
 *               (espelha InterPixWebhookController canon US-FIN-032)
 *   - c6      → aviso sem assinatura (doc oficial): `client_id` do aviso + `?token=` da URL; só gatilho
 *               formato "sha256=<hex>"
 *   - bcb_pix → mTLS cert fingerprint via SSL_CLIENT_CERT server var
 *               ≡ config_json.psp_cert_fingerprint (Open Finance v2.1.0+)
 *
 * Fail-secure: credencial sem secret/token cadastrado → false (controller 401).
 * Toda comparação binária via `hash_equals` (constant-time, anti timing-attack).
 *
 * Defense-in-depth: controller chama validateSignature() ANTES de
 * qualquer parse/DB-write.
 */
class WebhookProcessor
{
    public function __construct(
        private PiiRedactor $redactor,
        private CobrancaWebhookResolver $resolver,
    ) {
    }

    public function handle(
        string $gatewayKey,
        Request $request,
        int $businessId,
        string $eventName,
        string $eventId,
        bool $signatureValid,
        ?PaymentGatewayCredential $credential = null,
    ): JsonResponse {
        $payload = $request->all();

        // Linkage cobranca_id (ADR 0170): tenta resolver a Cobranca já no
        // recebimento. Best-effort — QUALQUER falha aqui NUNCA pode impedir a
        // persistência do webhook (idempotência + auditoria vêm primeiro). Se a
        // Cobranca ainda não existe (race: webhook chegou antes da emissão
        // gravar), fica cobranca_id=NULL e o RetryOrphanWebhookJob re-resolve.
        $cobrancaId = null;
        if ($credential !== null) {
            try {
                $cobrancaId = $this->resolver->resolve($businessId, $gatewayKey, $payload, $credential)?->id;
            } catch (\Throwable $e) {
                Log::warning('paymentgateway.webhook.linkage_failed', [
                    'business_id' => $businessId,
                    'gateway_key' => $gatewayKey,
                    'event_id'    => $eventId,
                    'error'       => substr($e->getMessage(), 0, 200),
                ]);
            }
        }

        // Idempotência at-DB-level: tenta inserir; se UNIQUE viola, ignora.
        try {
            $event = GatewayWebhookEvent::query()->create([
                'business_id'                   => $businessId,
                'payment_gateway_credential_id' => $credential?->id,
                'gateway_key'                   => $gatewayKey,
                'evento'                        => $eventName,
                'gateway_event_id'              => $eventId,
                'cobranca_id'                   => $cobrancaId,
                'payload'                       => $payload,
                'signature_valid'               => $signatureValid,
                'processed_at'                  => null,
            ]);

            Log::info('paymentgateway.webhook.received', [
                'business_id'      => $businessId,
                'gateway_key'      => $gatewayKey,
                'evento'           => $eventName,
                'event_id'         => $eventId,
                'webhook_row_id'   => $event->id,
                'cobranca_id'      => $cobrancaId,
                'signature_valid'  => $signatureValid,
                // LGPD — payload bruto contém PII; redact pra log.
                'payload_redacted' => $this->redactor->redact((string) json_encode($payload)),
            ]);

            // UC-COB-13: aviso novo, assinado e com cobrança → pergunta ao banco e dá baixa com o
            // valor dele. Duplicado (o banco reenviou) não chega aqui: cai no catch abaixo.
            // Falha aqui (fila síncrona, banco fora do ar) nunca derruba o 200: o aviso já está gravado
            // e segue sem processed_at para nova tentativa.
            if ($signatureValid && $cobrancaId !== null) {
                try {
                    \Modules\PaymentGateway\Jobs\ConferirCobrancaDoAvisoJob::dispatch($businessId, (int) $event->id);
                } catch (\Throwable $e) {
                    Log::warning('paymentgateway.webhook.conferencia_falhou', [
                        'business_id'    => $businessId,
                        'webhook_row_id' => $event->id,
                        'error'          => substr($e->getMessage(), 0, 200),
                    ]);
                }
            }

            return response()->json([
                'ok'             => true,
                'webhook_row_id' => $event->id,
                'duplicate'      => false,
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            // UNIQUE violation = duplicate webhook (banco já entregou antes).
            if ($this->isUniqueViolation($e)) {
                Log::info('paymentgateway.webhook.duplicate', [
                    'business_id' => $businessId,
                    'gateway_key' => $gatewayKey,
                    'event_id'    => $eventId,
                ]);

                return response()->json([
                    'ok'        => true,
                    'duplicate' => true,
                ]);
            }
            throw $e;
        }
    }

    /**
     * Strategy de validação de signature por gateway driver_key.
     *
     * Retorna true SOMENTE se header/cert provided bate exato com
     * secret/token cadastrado em config_json. Fail-secure por default.
     * Comparação binária via hash_equals (constant-time, anti timing-attack).
     *
     * US-PG-002 (VULN SEC P0-#2 — audit 2026-05-25).
     */
    public function validateSignature(
        string $gatewayKey,
        Request $request,
        PaymentGatewayCredential $credential,
    ): bool {
        $config = (array) ($credential->config_json ?? []);

        return match ($gatewayKey) {
            'asaas'      => $this->validateAsaas($request, $config),
            'inter'      => $this->validateInterHmac($request, $config),
            'c6'         => $this->validateC6Aviso($request, $config),
            'bcb_pix'    => $this->validateBcbPixMtls($request, $config),
            'sicoob_api' => $this->validateSicoobApiHmac($request, $config),
            'cora'       => $this->validateCoraToken($request, $config),
            // Sicredi também entrega o aviso sem assinatura: vale o mesmo token na URL.
            'sicredi_api' => $this->validateCoraToken($request, $config),
            default      => false, // gateway desconhecido → fail-secure
        };
    }

    /**
     * Cora — o aviso não é assinado nem tem corpo (só headers). A única prova de origem é o token
     * aleatório que vai na URL cadastrada (`?token=`, gravado pelo comando de cadastro). Sem token
     * na credencial, nenhum aviso é aceito.
     */
    private function validateCoraToken(Request $request, array $config): bool
    {
        $esperado = (string) ($config['webhook_token'] ?? '');
        $recebido = (string) $request->query('token', '');
        if ($esperado === '' || $recebido === '') {
            return false;
        }

        return hash_equals($esperado, $recebido);
    }

    /**
     * Asaas — token estático em header `asaas-access-token`
     * (changelog fev/2026 — obrigatório e auto-gerado).
     */
    private function validateAsaas(Request $request, array $config): bool
    {
        $expected = (string) ($config['webhook_token'] ?? '');
        if ($expected === '') {
            return false;
        }
        $provided = (string) $request->header('asaas-access-token', '');
        if ($provided === '') {
            return false;
        }
        return hash_equals($expected, $provided);
    }

    /**
     * Inter legacy — HMAC-SHA256 raw body via header `x-inter-signature`
     * (hex lowercase). Espelha pattern InterPixWebhookController canon
     * (Onda 26 US-FIN-032).
     */
    private function validateInterHmac(Request $request, array $config): bool
    {
        $secret = (string) ($config['webhook_secret'] ?? '');
        if ($secret === '') {
            return false;
        }
        $provided = (string) $request->header('x-inter-signature', '');
        if ($provided === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        return hash_equals($expected, $provided);
    }

    /**
     * C6 — o aviso NÃO é assinado. A doc oficial (webhook-api v1.0.12, "Segurança e autenticação
     * das notificações") diz que ele não traz assinatura, cabeçalho de autenticação nem segredo, e
     * que deve ser tratado só como gatilho. O valor e a situação nunca vêm daqui: o
     * ConferirCobrancaDoAvisoJob pergunta ao banco.
     *
     * O que se confere: (1) o `client_id` do aviso é o da credencial, e o C6 só notifica o
     * client_id que gerou o boleto; (2) quando a credencial tem `webhook_token` (gerado pelo
     * `paymentgateway:c6:register-webhook`), o `?token=` da URL cadastrada no C6 bate.
     */
    private function validateC6Aviso(Request $request, array $config): bool
    {
        $clientId = (string) ($config['client_id'] ?? '');
        $recebido = (string) $request->input('client_id', '');
        if ($clientId === '' || $recebido === '' || ! hash_equals($clientId, $recebido)) {
            return false;
        }

        $token = (string) ($config['webhook_token'] ?? '');
        if ($token === '') {
            return true;
        }

        return hash_equals($token, (string) $request->query('token', ''));
    }

    /**
     * BCB PIX (Open Finance v2.1.0+) — mTLS proof-of-possession.
     * Nginx/reverse-proxy popula `SSL_CLIENT_CERT` com PEM do PSP no handshake.
     * Calcula fingerprint SHA-256 e compara com config_json.psp_cert_fingerprint.
     */
    private function validateBcbPixMtls(Request $request, array $config): bool
    {
        $expectedFp = (string) ($config['psp_cert_fingerprint'] ?? '');
        if ($expectedFp === '') {
            return false;
        }
        $certPem = (string) ($request->server('SSL_CLIENT_CERT', '') ?? '');
        if ($certPem === '') {
            return false;
        }
        $fp = @openssl_x509_fingerprint($certPem, 'sha256');
        if ($fp === false || $fp === '') {
            return false;
        }
        $normalize = fn (string $v): string => strtolower(str_replace([':', ' '], '', $v));
        return hash_equals($normalize($expectedFp), $normalize($fp));
    }

    /**
     * Sicoob API v3 — HMAC-SHA256 raw body via header `x-sicoob-signature`
     * (hex lowercase, sem prefixo). Mesmo pattern Inter legacy.
     *
     * US-FIN-044 PR4 — pattern conservador. Se Lea/gerente Sicoob trouxer
     * doc real divergente (ex `sha256=` prefix ou outro header), ajuste
     * cirúrgico aqui.
     */
    private function validateSicoobApiHmac(Request $request, array $config): bool
    {
        $secret = (string) ($config['webhook_secret'] ?? '');
        if ($secret === '') {
            return false;
        }
        $provided = (string) $request->header('x-sicoob-signature', '');
        if ($provided === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, $provided);
    }

    private function isUniqueViolation(\Illuminate\Database\QueryException $e): bool
    {
        return $e->getCode() === '23000'
            || str_contains($e->getMessage(), 'Duplicate entry')
            || str_contains($e->getMessage(), 'UNIQUE constraint failed');
    }
}
