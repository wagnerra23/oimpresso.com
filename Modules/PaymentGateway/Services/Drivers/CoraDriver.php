<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Drivers;

use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Contracts\PaymentDriverContract;
use Modules\PaymentGateway\Dto\CardToken;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Dto\CobrancaStatus;
use Modules\PaymentGateway\Dto\DriverHealth;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Exceptions\DriverNotSupportedException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\InvalidPayerException;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\HttpClientFactory;

/**
 * Driver Cora — "Integração Direta" (conta PJ Cora, boleto registrado v2 com Pix).
 *
 * Fonte: documentação oficial developers.cora.com.br, lida em 2026-12-15 (Instruções iniciais,
 * Client credentials da Integração Direta, Emissão de boleto registrado v2, Consulta de detalhes,
 * Cancelamento, Criação de endpoints, Exemplo de POST da notificação).
 *
 *   - Hosts: `matls-clients.api.stage.cora.com.br` (stage) e `matls-clients.api.cora.com.br`.
 *   - Autenticação: mTLS com o certificado e a chave que a Cora gera para a integração (um par por
 *     ambiente) em TODAS as chamadas. Token em POST /token (form, client_credentials, só o
 *     client_id — não há client_secret), válido por 24 h.
 *   - Cobrança: POST /v2/invoices (header Idempotency-Key obrigatório) · GET /v2/invoices/{id} ·
 *     DELETE /v2/invoices/{id} (204; boleto pago ou em pagamento devolve 422 PAY-0005).
 *   - Valores em CENTAVOS inteiros (mínimo de 500 centavos, 5 reais, por boleto).
 *   - Aviso (webhook): POST sem corpo, só com os headers `webhook-event-id`, `webhook-event-type`
 *     (ex. `invoice.PAID`) e `webhook-resource-id` (o `inv_...`). Não é assinado: serve de gatilho
 *     para consultar a cobrança, nunca de fonte do valor.
 *
 * Campos em `config_json`: client_id, certificado_crt, certificado_key (a tela grava o upload na
 * pasta da credencial). Opcional: webhook_token (gravado pelo comando de cadastro do aviso).
 *
 * Valor (regra mestre): o centavo da cobrança vai como está, sem conversão. Multa e juros são as
 * taxas da carteira em %. Desconto de pontualidade NÃO é enviado: a doc não define até quando o
 * desconto vale, e emitir com valor diferente do combinado seria pior que recusar com mensagem.
 */
class CoraDriver implements PaymentDriverContract
{
    private const HOST_PRODUCAO = 'https://matls-clients.api.cora.com.br';

    private const HOST_STAGE = 'https://matls-clients.api.stage.cora.com.br';

    /** Menor boleto aceito pela Cora (500 centavos). */
    public const MINIMO_CENTAVOS = 500;

    /** A doc avisa que páginas acima de 500 itens dão 503/504. */
    private const EXTRATO_POR_PAGINA = 200;

    private const EXTRATO_MAX_PAGINAS = 50;

    /** @var array<string, string> */
    private array $tokenCache = [];

    public function key(): string
    {
        return 'cora';
    }

    public function supports(string $tipo): bool
    {
        // O Pix vai no mesmo boleto (QR Code). Pix avulso da Cora não está ligado aqui.
        return $tipo === 'boleto';
    }

    public function emitirBoleto(EmitirCobrancaInput $input, object $cred): CobrancaEmitidaResult
    {
        $this->assertCredential($cred);

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->withHeaders(['Idempotency-Key' => self::idempotencyKey($input->idempotencyKey)])
            ->post('/v2/invoices', $this->buildPayload($input)));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Cora boleto falhou ({$response->status()}): " . substr($response->body(), 0, 300),
                $response->status(),
            );
        }

        $data = $response->json() ?? [];
        $id = (string) ($data['id'] ?? '');
        if ($id === '') {
            throw new InvalidPayerException('Cora retornou a cobrança sem id.');
        }
        $boleto = $data['payment_options']['bank_slip'] ?? [];

        return new CobrancaEmitidaResult(
            cobrancaId: 0,
            gatewayExternalId: $id,
            tipo: 'boleto',
            emitidaEm: new \DateTimeImmutable(),
            linhaDigitavel: $this->texto($boleto['digitable'] ?? null),
            codigoBarras: $this->texto($boleto['barcode'] ?? null),
            pixEmv: $this->texto($data['pix']['emv'] ?? null),
            nossoNumero: $this->texto($boleto['our_number'] ?? null),
            payloadGateway: $data,
        );
    }

    public function emitirPix(EmitirCobrancaInput $input, object $cred, string $tipo): CobrancaEmitidaResult
    {
        throw new DriverNotSupportedException('Cora: o Pix vai junto do boleto (QR Code). Pix avulso não está ligado.');
    }

    public function emitirPixAutomatico(EmitirCobrancaInput $input, object $cred): CobrancaEmitidaResult
    {
        throw new DriverNotSupportedException('Cora: Pix Automático não está ligado.');
    }

    public function cobrarCartao(EmitirCobrancaInput $input, object $cred, CardToken $token): CobrancaEmitidaResult
    {
        throw new DriverNotSupportedException('Cora: cobrança em cartão não está ligada. Use Asaas.');
    }

    public function cancelar(object $cobranca, object $cred, string $motivo): void
    {
        $this->assertCredential($cred);
        $id = $this->referencia($cobranca);

        $response = HttpClientFactory::send(fn () => $this->client($cred)->delete("/v2/invoices/{$id}"));

        if ($response->failed()) {
            $codigo = (string) ($response->json('code') ?? '');
            $msg = $codigo === 'PAY-0005'
                ? 'a Cora não cancela boleto pago, em pagamento ou já cancelado'
                : substr($response->body(), 0, 300);

            throw new GatewayUnavailableException("Cora cancelar falhou ({$response->status()}): {$msg}");
        }
    }

    public function refund(object $cobranca, object $cred, ?int $valorCentavos, string $motivo): void
    {
        throw new DriverNotSupportedException('Cora: boleto pago não é estornado pela API — a devolução é por transferência.');
    }

    public function consultar(object $cobranca, object $cred): CobrancaStatus
    {
        $this->assertCredential($cred);
        $id = $this->referencia($cobranca);

        $response = HttpClientFactory::send(fn () => $this->client($cred)->get("/v2/invoices/{$id}"));
        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Cora consultar falhou ({$response->status()}): " . substr($response->body(), 0, 300),
                $response->status(),
            );
        }

        $data = $response->json() ?? [];
        $status = strtoupper((string) ($data['status'] ?? ''));

        if ($status !== 'PAID') {
            return new CobrancaStatus(status: $this->mapStatus($status), payloadGateway: $data);
        }

        $pagamentos = array_values(array_filter(
            (array) ($data['payments'] ?? []),
            fn ($p) => is_array($p) && strtoupper((string) ($p['status'] ?? 'SUCCESS')) === 'SUCCESS'
        ));
        $ultimo = $pagamentos === [] ? [] : $pagamentos[array_key_last($pagamentos)];

        $pagaEm = $data['occurrence_date'] ?? $ultimo['finalized_at'] ?? null;

        return new CobrancaStatus(
            status: 'paga',
            pagaEm: $pagaEm ? new \DateTimeImmutable((string) $pagaEm) : null,
            // Centavos inteiros na origem: nenhuma conversão.
            valorPagoCentavos: isset($data['total_paid']) ? (int) $data['total_paid'] : null,
            formaPagamento: strtoupper((string) ($ultimo['method'] ?? '')) === 'PIX' ? 'pix' : 'boleto',
            payloadGateway: $data,
        );
    }

    public function healthCheck(object $cred): DriverHealth
    {
        $this->assertCredential($cred);
        $start = microtime(true);

        try {
            $response = $this->pedirToken($cred);
            $latencyMs = (int) round((microtime(true) - $start) * 1000);

            if ($response->successful() && ! empty($response->json('access_token'))) {
                return new DriverHealth(
                    ok: true,
                    status: $latencyMs > 3000 ? 'degraded' : 'ok',
                    latencyMs: $latencyMs,
                    checkedAt: new \DateTimeImmutable(),
                );
            }

            return new DriverHealth(
                ok: false,
                status: 'down',
                latencyMs: $latencyMs,
                checkedAt: new \DateTimeImmutable(),
                errorMessage: "Cora autenticação falhou ({$response->status()})",
            );
        } catch (\Throwable $e) {
            return new DriverHealth(
                ok: false,
                status: 'down',
                latencyMs: (int) round((microtime(true) - $start) * 1000),
                checkedAt: new \DateTimeImmutable(),
                errorMessage: $e->getMessage(),
            );
        }
    }

    /**
     * O aviso da Cora não tem corpo: o controller copia os headers para o payload
     * (`webhook-resource-id` = id da cobrança, `inv_...`).
     */
    public function processWebhook(array $payload, object $cred): ?object
    {
        $id = (string) ($payload['webhook-resource-id'] ?? '');
        if (! str_starts_with($id, 'inv_')) {
            return null;
        }

        return (object) [
            'gateway_external_id' => $id,
            'gateway_key'         => $this->key(),
            'raw_payload'         => $payload,
        ];
    }

    /**
     * Lançamentos do extrato da conta (`GET /bank-statement/statement`).
     *
     * ⚠️ A doc publica o extrato só no host de parceiros (`partners…/bank-statement/statement`) e
     * diz que o extrato também vale na Integração Direta, sem escrever a URL. Usamos o mesmo
     * caminho no host mTLS da Integração Direta — a conferir no primeiro teste com conta real.
     *
     * Paginação: `page` (começa em 1, o default do endpoint) e `perPage` — sem total no retorno,
     * então lê até vir uma página incompleta. Página repetida não duplica: o persister usa o `id`
     * do lançamento como chave. `aggr=false` tira os totais, que não usamos.
     *
     * @return list<array<string, mixed>>
     */
    public function extrato(object $cred, \DateTimeInterface $de, \DateTimeInterface $ate): array
    {
        $this->assertCredential($cred);

        $lancamentos = [];
        for ($pagina = 1; $pagina <= self::EXTRATO_MAX_PAGINAS; $pagina++) {
            $response = HttpClientFactory::send(fn () => $this->client($cred)->get('/bank-statement/statement', [
                'start'   => $de->format('Y-m-d'),
                'end'     => $ate->format('Y-m-d'),
                'page'    => $pagina,
                'perPage' => self::EXTRATO_POR_PAGINA,
                'aggr'    => 'false',
            ]));

            if ($response->failed()) {
                throw new GatewayUnavailableException("Cora extrato falhou ({$response->status()})");
            }

            $entries = array_values(array_filter((array) $response->json('entries', []), 'is_array'));
            array_push($lancamentos, ...$entries);

            if (count($entries) < self::EXTRATO_POR_PAGINA) {
                break;
            }
        }

        return $lancamentos;
    }

    /**
     * Cadastra a URL do aviso para as cobranças (`resource=invoice`, todos os gatilhos).
     */
    public function registerWebhook(object $cred, string $url): bool
    {
        $this->assertCredential($cred);

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->withHeaders(['Idempotency-Key' => self::idempotencyKey('endpoint:' . $url)])
            ->post('/endpoints', ['url' => $url, 'resource' => 'invoice', 'trigger' => '*']));

        return $response->successful();
    }

    /**
     * Idempotency-Key no formato UUID, derivada da nossa chave: a mesma emissão reenviada leva a
     * mesma chave e a Cora devolve o boleto já criado em vez de criar outro.
     */
    public static function idempotencyKey(string $chave): string
    {
        $h = hash('sha256', 'cora:' . $chave);

        return sprintf(
            '%s-%s-5%s-%s%s-%s',
            substr($h, 0, 8),
            substr($h, 8, 4),
            substr($h, 13, 3),
            dechex((hexdec($h[16]) & 0x3) | 0x8),
            substr($h, 17, 3),
            substr($h, 20, 12)
        );
    }

    // ─── helpers ─────────────────────────────────────────────────────────

    private function buildPayload(EmitirCobrancaInput $input): array
    {
        if ($input->valorCentavos < self::MINIMO_CENTAVOS) {
            throw new InvalidPayerException('Cora não emite boleto abaixo de 5 reais.');
        }
        if ((int) ($input->desconto['valor_centavos'] ?? 0) > 0) {
            throw new DriverNotSupportedException(
                'Cora: desconto de pontualidade não é enviado (a API não define até quando vale). '
                . 'Emita sem desconto ou use outro banco nesta carteira.'
            );
        }

        $meta = $input->meta;
        $documento = (string) preg_replace('/\D/', '', (string) ($meta['payer_cpf_cnpj'] ?? ''));

        $payload = [
            'code'          => mb_substr($input->idempotencyKey, 0, 64),
            'customer'      => array_filter([
                'name'     => mb_substr((string) ($meta['payer_name'] ?? ''), 0, 255),
                'email'    => $meta['payer_email'] ?? null,
                'document' => [
                    'identity' => $documento,
                    'type'     => strlen($documento) === 11 ? 'CPF' : 'CNPJ',
                ],
            ], fn ($v) => $v !== null && $v !== ''),
            'services'      => [[
                'name'   => mb_substr($input->descricao, 0, 255),
                'amount' => $input->valorCentavos,
            ]],
            'payment_terms' => [
                'due_date' => Carbon::instance($input->vencimento)->toDateString(),
            ],
            'payment_forms' => ['BANK_SLIP', 'PIX'],
        ];

        $multaPct = (float) ($input->multa['percentual'] ?? 0);
        if ($multaPct > 0) {
            $payload['payment_terms']['fine'] = ['rate' => round($multaPct, 2)];
        }
        $jurosPct = (float) ($input->juros['percentual'] ?? 0);
        if ($jurosPct > 0) {
            $payload['payment_terms']['interest'] = ['rate' => round($jurosPct, 2)];
        }

        return $payload;
    }

    private function mapStatus(string $status): string
    {
        return match ($status) {
            'PAID'      => 'paga',
            'CANCELLED' => 'cancelada',
            // IN_PAYMENT: o pagador pagou, mas a liquidação ainda não fechou — segue em aberto.
            'OPEN', 'LATE', 'INITIATED', 'IN_PAYMENT' => 'emitida',
            default     => 'pending',
        };
    }

    private function referencia(object $cobranca): string
    {
        $id = (string) ($cobranca->gateway_external_id ?? '');
        if ($id === '') {
            throw new InvalidPayerException('Cobrança sem id da Cora (gateway_external_id).');
        }

        return $id;
    }

    private function assertCredential(object $cred): void
    {
        if (! $cred instanceof PaymentGatewayCredential) {
            throw new CredentialMisconfiguredException(
                'Credential precisa ser PaymentGatewayCredential, recebeu: ' . get_class($cred)
            );
        }
        if ($cred->gateway_key !== 'cora') {
            throw new CredentialMisconfiguredException(
                "Credential gateway_key='{$cred->gateway_key}' não bate com driver Cora"
            );
        }
        if (empty($cred->config_json['client_id'])) {
            throw new CredentialMisconfiguredException('Cora: falta o client_id na credencial.');
        }
    }

    private function host(PaymentGatewayCredential $cred): string
    {
        return $cred->ambiente === 'sandbox' ? self::HOST_STAGE : self::HOST_PRODUCAO;
    }

    private function client(PaymentGatewayCredential $cred): PendingRequest
    {
        return HttpClientFactory::make(baseUrl: $this->host($cred), timeoutSec: 30)
            ->withToken($this->getAccessToken($cred))
            ->acceptJson()
            ->withOptions($this->mtlsOptions($cred));
    }

    private function getAccessToken(PaymentGatewayCredential $cred): string
    {
        $key = $cred->id . ':' . $cred->ambiente;
        if (isset($this->tokenCache[$key])) {
            return $this->tokenCache[$key];
        }

        $response = $this->pedirToken($cred);
        if (! $response->successful() || empty($response->json('access_token'))) {
            throw new CredentialMisconfiguredException(
                "Cora autenticação falhou ({$response->status()}): " . substr($response->body(), 0, 200)
            );
        }

        return $this->tokenCache[$key] = (string) $response->json('access_token');
    }

    private function pedirToken(PaymentGatewayCredential $cred): Response
    {
        return Http::asForm()
            ->timeout(10)
            ->withOptions($this->mtlsOptions($cred))
            ->post($this->host($cred) . '/token', [
                'grant_type' => 'client_credentials',
                'client_id'  => (string) ($cred->config_json['client_id'] ?? ''),
            ]);
    }

    /**
     * mTLS com o par da Cora. Só aceita arquivo dentro da pasta desta credencial
     * (`payment-gateway/{business}/{credencial}/`): o caminho vem do `config_json`, e fora dela
     * apontaria para o certificado de outra empresa (mesma regra do Inter e do C6).
     */
    private function mtlsOptions(PaymentGatewayCredential $cred): array
    {
        $config = $cred->config_json ?? [];
        $dir = $this->certDir($cred);
        $opts = [];

        foreach (['certificado_crt' => 'cert', 'certificado_key' => 'ssl_key'] as $campo => $opcao) {
            $path = (string) ($config[$campo] ?? '');
            if ($path === '' || ! is_file($path)) {
                continue;
            }
            $real = realpath($path);
            if ($real === false || $dir === null || ! str_starts_with($real, $dir . DIRECTORY_SEPARATOR)) {
                throw new CredentialMisconfiguredException(
                    'Certificado da Cora fora da pasta desta credencial. Envie o certificado de novo pela tela de gateways.'
                );
            }
            $opts[$opcao] = $real;
        }

        return $opts;
    }

    private function certDir(PaymentGatewayCredential $cred): ?string
    {
        if (empty($cred->business_id) || empty($cred->id)) {
            return null;
        }

        $dir = realpath(Storage::disk('local')->path(
            'payment-gateway/' . (int) $cred->business_id . '/' . (int) $cred->id
        ));

        return ($dir !== false && is_dir($dir)) ? $dir : null;
    }

    private function texto(mixed $v): ?string
    {
        $s = trim((string) ($v ?? ''));

        return $s === '' ? null : $s;
    }
}
