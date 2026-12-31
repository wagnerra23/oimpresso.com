<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Drivers;

use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Modules\PaymentGateway\Contracts\LocalizaBoletoDriver;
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
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\HttpClientFactory;
use Modules\PaymentGateway\Support\PastaDoCertificado;

/**
 * Driver C6 Bank — API "Boleto com Liquidação via Barra ou Pix" (Bolepix, v2).
 *
 * Fonte: as especificações OpenAPI oficiais do portal developers.c6bank.com.br, baixadas em
 * 2026-12-15 — `authentication-api.yaml` v1.1.3, `bankslip-v2-api.yaml` v1.2.0 e
 * `webhook-api.yaml` v1.0.12. A versão anterior deste driver (Onda 4b, maio/2026) foi escrita sem
 * a documentação: host, caminhos e campos eram suposições e nenhuma chamada teria funcionado.
 *
 *   - Hosts: `baas-api-sandbox.c6bank.info` (sandbox, seg–sex 07h–22h) e `baas-api.c6bank.info`.
 *   - Autenticação: mTLS obrigatório em TODAS as chamadas, com o .crt/.key que o C6 envia junto
 *     das credenciais (não é o A1 ICP-Brasil da empresa); token em POST /v1/auth/ (form,
 *     client_credentials), válido por 600 s.
 *   - Cobrança: POST /v2/bank_slips · GET/PATCH /v2/bank_slips/{ref} · PUT …/{ref}/cancel ·
 *     GET …/{ref}/pdf. Toda operação usa o `external_reference_id` que NÓS geramos (26 caracteres
 *     [A-Z0-9]); ele é derivado da chave de idempotência, então reenviar a mesma emissão não cria
 *     um segundo boleto no banco.
 *   - Carteira: 21 no sandbox e 15 em produção (o campo `carteira` da credencial sobrepõe).
 *   - Pix no boleto: só com chave aleatória (EVP) cadastrada no C6 — campo `pix_chave_evp`.
 *   - Webhook: o C6 NÃO assina o aviso (doc oficial); o aviso só serve de gatilho para consultar.
 *
 * Campos em `config_json`: client_id, client_secret, certificado_crt e certificado_key (gravados
 * pela tela de gateways na pasta da credencial). Opcionais: carteira, pix_chave_evp.
 *
 * Valor (regra mestre): centavos viram reais com 2 casas; juros (% ao mês) e multa (% sobre o
 * valor) são as taxas da carteira, sem cálculo nosso. Desconto fixo de pontualidade NÃO é
 * enviado: o C6 só aceita desconto por dia ou percentual mensal, e converter mudaria o valor
 * cobrado — a emissão é recusada com mensagem, em vez de emitir boleto com valor diferente.
 */
class C6Driver implements LocalizaBoletoDriver, PaymentDriverContract
{
    private const HOST_PRODUCAO = 'https://baas-api.c6bank.info';

    private const HOST_SANDBOX = 'https://baas-api-sandbox.c6bank.info';

    private const CARTEIRA_PRODUCAO = '15';

    private const CARTEIRA_SANDBOX = '21';

    private const SOFTWARE = 'oimpresso';

    /** Serviço de aviso do Bolepix v2 (boleto com liquidação por código de barras ou Pix). */
    public const WEBHOOK_SERVICE = 'BANK_SLIP_PIX';

    /** @var array<string, string> */
    private array $tokenCache = [];

    public function key(): string
    {
        return 'c6';
    }

    public function supports(string $tipo): bool
    {
        // O Pix da cobrança vai dentro do boleto (Bolepix). A API de Pix avulso do C6 é outra
        // (padrão BACEN em /v2/pix) e ainda não está ligada aqui.
        return $tipo === 'boleto';
    }

    public function emitirBoleto(EmitirCobrancaInput $input, object $cred): CobrancaEmitidaResult
    {
        $this->assertCredential($cred);
        $payload = $this->buildBoletoPayload($input, $cred);

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->post('/v2/bank_slips', $payload));

        $data = $response->successful() ? ($response->json() ?? []) : null;
        if ($response->status() === 422) {
            $data = $this->boletoJaEmitido($payload, $cred);
        }
        if ($data === null) {
            throw new GatewayUnavailableException(
                "C6 boleto falhou ({$response->status()}): " . substr($response->body(), 0, 300),
                $response->status(),
            );
        }

        $ref = (string) ($data['external_reference_id'] ?? '');
        if ($ref === '') {
            throw new InvalidPayerException('C6 retornou a cobrança sem external_reference_id');
        }
        $boleto = $data['payment_method']['bank_slip'] ?? [];
        $pix = $data['payment_method']['pix'] ?? [];

        return new CobrancaEmitidaResult(
            cobrancaId: 0,
            gatewayExternalId: $ref,
            tipo: 'boleto',
            emitidaEm: new \DateTimeImmutable(),
            linhaDigitavel: $this->texto($boleto['digitable_line'] ?? null),
            codigoBarras: $this->texto($boleto['bar_code'] ?? null),
            pixEmv: $this->texto($pix['qr_code'] ?? null),
            nossoNumero: $this->texto($boleto['our_number'] ?? null),
            payloadGateway: $this->semImagem($data),
        );
    }

    public function emitirPix(EmitirCobrancaInput $input, object $cred, string $tipo): CobrancaEmitidaResult
    {
        throw new DriverNotSupportedException(
            'C6: o Pix vai junto do boleto (QR Code no mesmo documento). Pix avulso ainda não está ligado.'
        );
    }

    public function emitirPixAutomatico(EmitirCobrancaInput $input, object $cred): CobrancaEmitidaResult
    {
        throw new DriverNotSupportedException('C6: Pix Automático ainda não está ligado.');
    }

    public function cobrarCartao(EmitirCobrancaInput $input, object $cred, CardToken $token): CobrancaEmitidaResult
    {
        throw new DriverNotSupportedException('C6: cobrança em cartão (Checkout) não está ligada. Use Asaas.');
    }

    public function cancelar(object $cobranca, object $cred, string $motivo): void
    {
        $this->assertCredential($cred);
        $ref = $this->referencia($cobranca);

        // Sem corpo: `put()` mandaria `[]`, e o C6 recusa com 400 "No request body is expected" (medido em 2026-12-31).
        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->send('PUT', "/v2/bank_slips/{$ref}/cancel"));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "C6 cancelar falhou ({$response->status()}): " . substr($response->body(), 0, 300),
                $response->status(),
            );
        }
    }

    public function refund(object $cobranca, object $cred, ?int $valorCentavos, string $motivo): void
    {
        throw new DriverNotSupportedException(
            'C6: a API de cobrança não estorna boleto pago — a devolução é por transferência.'
        );
    }

    public function consultar(object $cobranca, object $cred): CobrancaStatus
    {
        $this->assertCredential($cred);
        $ref = $this->referencia($cobranca);

        $response = HttpClientFactory::send(fn () => $this->client($cred)->get("/v2/bank_slips/{$ref}"));
        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "C6 consultar falhou ({$response->status()}): " . substr($response->body(), 0, 300),
                $response->status(),
            );
        }

        $data = $response->json() ?? [];
        $status = strtoupper((string) ($data['status'] ?? ''));

        if ($status !== 'PAID') {
            return new CobrancaStatus(status: $this->mapStatus($status), payloadGateway: $this->semImagem($data));
        }

        // A consulta unitária não traz os pagamentos; a listagem traz (valor, data, boleto ou Pix).
        // Filtro pelo próprio vencimento + a nossa referência: devolve só esta cobrança.
        $pagamentos = $this->pagamentos($cred, $ref, (string) ($data['due_date'] ?? ''));
        $valorPago = null;
        $pagaEm = null;
        $forma = null;
        foreach ($pagamentos as $p) {
            $valorPago = ($valorPago ?? 0) + (int) round(((float) ($p['amount'] ?? 0)) * 100);
            if (! empty($p['payment_date'])) {
                $pagaEm = new \DateTimeImmutable((string) $p['payment_date']);
            }
            $forma = ($p['payment_type'] ?? '') === 'PIX' ? 'pix' : 'boleto';
        }

        return new CobrancaStatus(
            status: 'paga',
            pagaEm: $pagaEm,
            valorPagoCentavos: $valorPago,
            formaPagamento: $forma ?? 'boleto',
            payloadGateway: $this->semImagem($data) + ['payments' => $pagamentos],
        );
    }

    /**
     * PDF da cobrança como o C6 gera (boleto + QR Code Pix). Binário cru.
     */
    public function pdf(object $cobranca, object $cred): string
    {
        $this->assertCredential($cred);
        $ref = $this->referencia($cobranca);

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->accept('application/pdf')
            ->get("/v2/bank_slips/{$ref}/pdf"));

        if ($response->failed()) {
            throw new GatewayUnavailableException("C6 PDF falhou ({$response->status()})");
        }

        return $response->body();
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
                errorMessage: "C6 autenticação falhou ({$response->status()})",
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
     * Aviso do C6: `{external_id, status, service, information}`, onde `information` é o objeto
     * atualizado em JSON (string). O aviso não é assinado — vale só para achar a cobrança e
     * disparar a consulta; o estado vem do `consultar`.
     */
    public function processWebhook(array $payload, object $cred): ?object
    {
        $info = $payload['information'] ?? null;
        if (is_string($info)) {
            $info = json_decode($info, true);
        }
        $ref = is_array($info) ? (string) ($info['external_reference_id'] ?? '') : '';
        if ($ref === '') {
            $ref = (string) ($payload['external_reference_id'] ?? $payload['external_id'] ?? '');
        }
        if ($ref === '') {
            return null;
        }

        return (object) [
            'gateway_external_id' => $ref,
            'gateway_key'         => $this->key(),
            'raw_payload'         => $payload,
        ];
    }

    /**
     * Cadastra no C6 a URL que recebe os avisos do boleto com Pix (`service` BANK_SLIP_PIX).
     * O C6 só aceita https e notifica só o client_id que gerou o boleto.
     */
    public function registerWebhook(object $cred, string $url): bool
    {
        $this->assertCredential($cred);

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->post('/v1/webhooks/', ['url' => $url, 'service' => self::WEBHOOK_SERVICE]));

        return $response->successful();
    }

    /** URL cadastrada no C6 para os avisos do boleto com Pix, ou null se não houver. */
    public function webhookCadastrado(object $cred): ?string
    {
        $this->assertCredential($cred);

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->get('/v1/webhooks/', ['service' => self::WEBHOOK_SERVICE]));

        if ($response->failed()) {
            return null;
        }

        return $this->texto($response->json('url'));
    }

    /**
     * Lançamentos do extrato da conta (API Saldo & Extrato v2.0.1, `GET /v1/statement/`).
     * O C6 aceita no máximo 30 dias por consulta: o período é quebrado em janelas.
     * Cada lançamento: reference (chave estável de conciliação), entry_date, amount (texto,
     * sempre positivo), operation_type INCOMING|OUTGOING, transaction_type, title, description.
     *
     * @return list<array<string, mixed>>
     */
    public function extrato(object $cred, \DateTimeInterface $de, \DateTimeInterface $ate): array
    {
        $this->assertCredential($cred);

        $lancamentos = [];
        $inicio = \DateTimeImmutable::createFromInterface($de)->setTime(0, 0);
        $fim = \DateTimeImmutable::createFromInterface($ate)->setTime(0, 0);

        while ($inicio <= $fim) {
            $fimJanela = min($inicio->modify('+29 days'), $fim);

            $response = HttpClientFactory::send(fn () => $this->client($cred)
                ->get('/v1/statement/', [
                    'start_date' => $inicio->format('Y-m-d'),
                    'end_date'   => $fimJanela->format('Y-m-d'),
                ]));

            if ($response->failed()) {
                throw new GatewayUnavailableException("C6 extrato falhou ({$response->status()})");
            }

            foreach ((array) $response->json('entries', []) as $l) {
                if (is_array($l)) {
                    $lancamentos[] = $l;
                }
            }

            $inicio = $fimJanela->modify('+1 day');
        }

        return $lancamentos;
    }

    /**
     * `external_reference_id` determinístico: 26 caracteres [A-Z0-9] tirados do hash da chave de
     * idempotência. A mesma emissão reenviada leva a mesma referência e o C6 recusa a duplicata.
     */
    public static function referenciaDaChave(string $idempotencyKey): string
    {
        return strtoupper(substr(hash('sha256', 'c6:' . $idempotencyKey), 0, 26));
    }

    // ─── helpers ─────────────────────────────────────────────────────────

    private function buildBoletoPayload(EmitirCobrancaInput $input, PaymentGatewayCredential $cred): array
    {
        if ((int) ($input->desconto['valor_centavos'] ?? 0) > 0) {
            throw new DriverNotSupportedException(
                'C6 não aceita desconto fixo de pontualidade (só por dia ou percentual). '
                . 'Emita sem desconto ou use outro banco nesta carteira.'
            );
        }

        $meta = $input->meta;
        $config = $cred->config_json ?? [];

        $boleto = ['billing_scheme' => $this->carteira($cred)];
        $instrucao = mb_substr(trim((string) $input->instrucoesPagador), 0, 80);
        if ($instrucao !== '') {
            $boleto['instructions'] = [$instrucao];
        }

        $payload = [
            'external_reference_id' => self::referenciaDaChave($input->idempotencyKey),
            'amount'                => round($input->valorCentavos / 100, 2),
            'due_date'              => Carbon::instance($input->vencimento)->toDateString(),
            'description'           => mb_substr($input->descricao, 0, 100),
            'payer'                 => array_filter([
                'name'    => mb_substr((string) ($meta['payer_name'] ?? ''), 0, 40),
                'tax_id'  => preg_replace('/\D/', '', (string) ($meta['payer_cpf_cnpj'] ?? '')),
                'email'   => $meta['payer_email'] ?? null,
                'address' => [
                    'address'      => mb_substr((string) ($meta['payer_address'] ?? ''), 0, 40),
                    'neighborhood' => mb_substr((string) ($meta['payer_district'] ?? ''), 0, 40),
                    'city'         => mb_substr((string) ($meta['payer_city'] ?? ''), 0, 40),
                    'state'        => strtoupper((string) ($meta['payer_uf'] ?? '')),
                    'zip_code'     => preg_replace('/\D/', '', (string) ($meta['payer_cep'] ?? '')),
                ],
            ], fn ($v) => $v !== null && $v !== ''),
            'payment_method'        => ['bank_slip' => $boleto],
            'origin'                => 'ERP',
        ];

        if (! empty($config['pix_chave_evp'])) {
            $payload['payment_method']['pix'] = ['key' => (string) $config['pix_chave_evp'], 'type' => 'EVP'];
        }

        // Juros e multa da carteira (JurosMultaCarteira): % ao mês e % sobre o valor, a partir do
        // dia seguinte ao vencimento.
        $fees = [];
        $jurosPct = (float) ($input->juros['percentual'] ?? 0);
        if ($jurosPct > 0) {
            $fees += ['interest_type' => 'MONTHLY_PERCENTAGE', 'interest_value' => round($jurosPct, 2), 'interest_deadline' => 1];
        }
        $multaPct = (float) ($input->multa['percentual'] ?? 0);
        if ($multaPct > 0) {
            $fees += ['fine_type' => 'PERCENTAGE', 'fine_value' => round($multaPct, 2), 'fine_deadline' => 1];
        }
        if ($fees !== []) {
            $payload['fees'] = $fees;
        }

        return $payload;
    }

    /**
     * Pergunta ao C6 se o boleto de uma emissão sem resposta saiu. A referência é nossa e derivada da
     * chave de idempotência, então a consulta é direta. 404 = não chegou lá; na dúvida, lança.
     */
    public function localizarBoleto(Cobranca $cobranca, object $cred): array
    {
        $this->assertCredential($cred);
        $ref = self::referenciaDaChave((string) $cobranca->getAttribute('idempotency_key'));

        $data = $this->boletoDaReferencia($ref, $cred);
        if ($data === null) {
            return [];
        }
        if (! $this->mesmoPagador($data, (string) $cobranca->getAttribute('payer_cpf_cnpj'))) {
            throw new GatewayUnavailableException('C6 tem esta referência com outro pagador. Confira no banco.');
        }

        $boleto = $data['payment_method']['bank_slip'] ?? [];

        return [[
            'codigo'         => $ref,
            'status'         => $this->temBoleto($data) ? $this->mapStatus(strtoupper((string) ($data['status'] ?? ''))) : 'erro',
            'valor_centavos' => (int) round(((float) ($data['amount'] ?? 0)) * 100),
            'dados'          => [
                'linha_digitavel' => $this->texto($boleto['digitable_line'] ?? null),
                'codigo_barras'   => $this->texto($boleto['bar_code'] ?? null),
                'nosso_numero'    => $this->texto($boleto['our_number'] ?? null),
                'pix_emv'         => $this->texto($data['payment_method']['pix']['qr_code'] ?? null),
            ],
            'payload'        => $this->semImagem($data),
        ]];
    }

    /**
     * O C6 responde 422 tanto para dado recusado quanto para referência repetida (medido no sandbox em
     * 2026-12-29), e o recusado deixa lá um registro CREATED sem boleto. Só a consulta separa os casos.
     *
     * Null = não há boleto no banco: a recusa vale. Boleto igual e em aberto = é o da emissão anterior,
     * cuja resposta se perdeu. Boleto diferente ou já pago = lança sem código de recusa, para ninguém
     * emitir outro achando que nada saiu.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function boletoJaEmitido(array $payload, PaymentGatewayCredential $cred): ?array
    {
        $data = $this->boletoDaReferencia((string) $payload['external_reference_id'], $cred);
        if ($data === null || ! $this->temBoleto($data)) {
            return null;
        }

        $mesmo = strtoupper((string) ($data['status'] ?? '')) === 'CREATED'
            && (int) round(((float) ($data['amount'] ?? 0)) * 100) === (int) round(((float) $payload['amount']) * 100)
            && ($data['due_date'] ?? null) === $payload['due_date']
            && $this->mesmoPagador($data, (string) ($payload['payer']['tax_id'] ?? ''));
        if (! $mesmo) {
            throw new GatewayUnavailableException('O C6 já tem um boleto desta cobrança com outros dados ou situação. Confira no banco.');
        }

        return $data;
    }

    /**
     * Registro do C6 pela nossa referência; null só no 404.
     *
     * @return array<string, mixed>|null
     */
    private function boletoDaReferencia(string $ref, PaymentGatewayCredential $cred): ?array
    {
        $response = HttpClientFactory::send(fn () => $this->client($cred)->get("/v2/bank_slips/{$ref}"));
        if ($response->status() === 404) {
            return null;
        }

        $data = $response->successful() ? $response->json() : null;
        if (! is_array($data) || ($data['external_reference_id'] ?? null) !== $ref) {
            throw new GatewayUnavailableException("C6 não confirmou se o boleto saiu ({$response->status()})");
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    private function temBoleto(array $data): bool
    {
        return $this->texto($data['payment_method']['bank_slip']['digitable_line'] ?? null) !== null;
    }

    /** @param array<string, mixed> $data */
    private function mesmoPagador(array $data, string $documento): bool
    {
        $nosso = (string) preg_replace('/\D/', '', $documento);
        $doBanco = (string) preg_replace('/\D/', '', (string) ($data['payer']['tax_id'] ?? ''));

        return $nosso === '' || $doBanco === '' || ltrim($nosso, '0') === ltrim($doBanco, '0');
    }

    /** @return list<array<string, mixed>> */
    private function pagamentos(PaymentGatewayCredential $cred, string $ref, string $vencimento): array
    {
        if ($vencimento === '') {
            return [];
        }

        $response = HttpClientFactory::send(fn () => $this->client($cred)->get('/v2/bank_slips', [
            'external_reference_id' => $ref,
            'due_date_from'         => $vencimento,
            'due_date_to'           => $vencimento,
        ]));
        if ($response->failed()) {
            return [];
        }

        foreach ((array) $response->json('content', []) as $item) {
            if (($item['external_reference_id'] ?? null) === $ref) {
                return array_values((array) ($item['payments'] ?? []));
            }
        }

        return [];
    }

    private function mapStatus(string $status): string
    {
        return match ($status) {
            'PAID'     => 'paga',
            'CANCELED' => 'cancelada',
            // Pago, mas o dinheiro ainda não entrou na conta: segue em aberto até o PAID.
            'CREATED', 'WAITING_CONFIRMATION' => 'emitida',
            default    => 'pending',
        };
    }

    private function carteira(PaymentGatewayCredential $cred): string
    {
        $config = $cred->config_json ?? [];
        if (! empty($config['carteira'])) {
            return (string) $config['carteira'];
        }

        return $cred->ambiente === 'sandbox' ? self::CARTEIRA_SANDBOX : self::CARTEIRA_PRODUCAO;
    }

    private function referencia(object $cobranca): string
    {
        $ref = (string) ($cobranca->gateway_external_id ?? '');
        if ($ref === '') {
            throw new InvalidPayerException('Cobrança sem referência do C6 (gateway_external_id).');
        }

        return $ref;
    }

    private function assertCredential(object $cred): void
    {
        if (! $cred instanceof PaymentGatewayCredential) {
            throw new CredentialMisconfiguredException(
                'Credential precisa ser PaymentGatewayCredential, recebeu: ' . get_class($cred)
            );
        }
        if ($cred->gateway_key !== 'c6') {
            throw new CredentialMisconfiguredException(
                "Credential gateway_key='{$cred->gateway_key}' não bate com driver C6"
            );
        }
        if (empty($cred->config_json['client_id']) || empty($cred->config_json['client_secret'])) {
            throw new CredentialMisconfiguredException('C6: falta client_id e client_secret na credencial.');
        }
    }

    private function host(PaymentGatewayCredential $cred): string
    {
        return $cred->ambiente === 'sandbox' ? self::HOST_SANDBOX : self::HOST_PRODUCAO;
    }

    private function client(PaymentGatewayCredential $cred): PendingRequest
    {
        return HttpClientFactory::make(baseUrl: $this->host($cred), timeoutSec: 30)
            ->withToken($this->getAccessToken($cred))
            ->withHeaders([
                'partner-software-name'    => self::SOFTWARE,
                'partner-software-version' => (string) config('app.version', '1.0.0'),
            ])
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
                "C6 autenticação falhou ({$response->status()}): " . substr($response->body(), 0, 200)
            );
        }

        return $this->tokenCache[$key] = (string) $response->json('access_token');
    }

    private function pedirToken(PaymentGatewayCredential $cred): \Illuminate\Http\Client\Response
    {
        $config = $cred->config_json ?? [];

        return Http::asForm()
            ->timeout(10)
            ->withOptions($this->mtlsOptions($cred))
            ->post($this->host($cred) . '/v1/auth/', [
                'client_id'     => (string) ($config['client_id'] ?? ''),
                'client_secret' => (string) ($config['client_secret'] ?? ''),
                'grant_type'    => 'client_credentials',
            ]);
    }

    /**
     * mTLS com o .crt/.key do C6. Só aceita arquivo dentro da pasta desta credencial
     * (`payment-gateway/{business}/{credencial}/`, onde a tela grava o upload): o caminho vem do
     * `config_json`, e fora dela apontaria para o certificado de outra empresa (auditoria
     * PaymentGateway 2026-11-19, A5 — mesma regra do Inter).
     */
    private function mtlsOptions(PaymentGatewayCredential $cred): array
    {
        $config = $cred->config_json ?? [];
        $opts = [];

        foreach (['certificado_crt' => 'cert', 'certificado_key' => 'ssl_key'] as $campo => $opcao) {
            $path = (string) ($config[$campo] ?? '');
            if ($path === '' || ! is_file($path)) {
                continue;
            }
            $real = PastaDoCertificado::daCredencial($cred, $path);
            if ($real === null) {
                throw new CredentialMisconfiguredException(
                    'Certificado do C6 fora da pasta desta credencial. Envie o certificado de novo pela tela de gateways.'
                );
            }
            $opts[$opcao] = $real;
        }

        return $opts;
    }

    private function texto(mixed $v): ?string
    {
        $s = trim((string) ($v ?? ''));

        return $s === '' ? null : $s;
    }

    /** A imagem do QR Code vem em base64 (dezenas de KB) — não vai para o payload guardado. */
    private function semImagem(array $data): array
    {
        unset($data['payment_method']['pix']['image_content']);

        return $data;
    }
}
