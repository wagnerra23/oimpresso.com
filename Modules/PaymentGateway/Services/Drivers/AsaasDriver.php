<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Drivers;

use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Modules\PaymentGateway\Contracts\CartaoNaPaginaDriver;
use Modules\PaymentGateway\Contracts\NegativacaoDriver;
use Modules\PaymentGateway\Contracts\PaymentDriverContract;
use Modules\PaymentGateway\Dto\CardToken;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Dto\CobrancaStatus;
use Modules\PaymentGateway\Dto\DriverHealth;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\CardDeclinedException;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Exceptions\DriverNotSupportedException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\InvalidPayerException;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\HttpClientFactory;

/**
 * Driver Asaas — API REST v3.
 *
 * Onda 4b — ADR 0170. Asaas é o driver MAIS completo:
 *   ✓ boleto, pix_cob, card
 *   ✓ cancelar, refund (parcial OK), consultar, healthCheck, processWebhook
 *   ✗ pix_cobv (PIX com vencimento — Asaas suporta via tipo "PIX" + dueDate, mapped boleto+pix; pode chegar 4c)
 *   ✗ pix_recv (PIX Automático Asaas não suporta — usa BCB dedicado driver 4d)
 *
 * Credenciais (config_json):
 *   api_key:  "$aact_..." (token)
 *   ambiente: 'sandbox' | 'production'
 */
class AsaasDriver implements CartaoNaPaginaDriver, NegativacaoDriver, PaymentDriverContract
{
    private const API_BASE_PRODUCTION = 'https://api.asaas.com/v3';
    private const API_BASE_SANDBOX = 'https://sandbox.asaas.com/api/v3';

    public function key(): string
    {
        return 'asaas';
    }

    public function supports(string $tipo): bool
    {
        return in_array($tipo, ['boleto', 'pix_cob', 'card'], true);
    }

    public function emitirBoleto(EmitirCobrancaInput $input, object $cred): CobrancaEmitidaResult
    {
        return $this->emitirPayment($input, $cred, 'BOLETO');
    }

    public function emitirPix(EmitirCobrancaInput $input, object $cred, string $tipo): CobrancaEmitidaResult
    {
        if ($tipo !== 'cob') {
            throw new DriverNotSupportedException("Asaas só suporta PIX cob; recebido '{$tipo}'");
        }

        return $this->emitirPayment($input, $cred, 'PIX');
    }

    public function emitirPixAutomatico(EmitirCobrancaInput $input, object $cred): CobrancaEmitidaResult
    {
        throw new DriverNotSupportedException(
            'Asaas não suporta PIX Automático (recv). Use bcb_pix driver dedicado (Onda 4d).'
        );
    }

    public function cobrarCartao(EmitirCobrancaInput $input, object $cred, CardToken $token): CobrancaEmitidaResult
    {
        $this->assertCredential($cred);

        $customerId = $this->resolveCustomer($input, $cred);

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->post('/payments', [
                'customer'           => $customerId,
                'billingType'        => 'CREDIT_CARD',
                'value'              => round($input->valorCentavos / 100, 2),
                'dueDate'            => Carbon::instance($input->vencimento)->toDateString(),
                'description'        => $input->descricao,
                'externalReference'  => $input->idempotencyKey,
                'creditCard'         => [
                    'holderName'  => $token->holderName,
                    'number'      => '', // PCI: tokenizado, número não trafega
                    'expiryMonth' => $token->expMonth,
                    'expiryYear'  => $token->expYear,
                ],
                'creditCardToken' => $token->token,
            ]));

        if ($response->status() === 400) {
            throw new CardDeclinedException(
                'Asaas recusou cartão: ' . substr($response->body(), 0, 200)
            );
        }
        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Asaas cartão falhou ({$response->status()}): " . substr($response->body(), 0, 200),
                $response->status(),
            );
        }

        $data = $response->json() ?? [];

        return new CobrancaEmitidaResult(
            cobrancaId: 0,
            gatewayExternalId: (string) ($data['id'] ?? ''),
            tipo: 'card',
            emitidaEm: new \DateTimeImmutable(),
            payloadGateway: $data,
        );
    }

    public function cobrarCartaoNaPagina(EmitirCobrancaInput $input, object $cred, int $parcelas): CobrancaEmitidaResult
    {
        $this->assertCredential($cred);

        // O pedido anterior pode ter chegado sem a resposta voltar: a referência diz se a cobrança já existe.
        $antes = $this->cobrancaNaPagina($input->idempotencyKey, $cred);
        if ($antes !== null) {
            $la = $antes->payloadGateway;
            if ($la['aprovada'] || ($la['parcelas'] === $parcelas && $la['total_centavos'] === $input->valorCentavos)) {
                return $antes;
            }
            // Outro valor ou outras vezes: sai a de antes, para o cliente não ter duas páginas da mesma dívida.
            $this->apagarNaPagina($antes->gatewayExternalId, (string) $antes->nossoNumero, $cred);
        }

        $total = round($input->valorCentavos / 100, 2);
        $customerId = $this->resolveCustomer($input, $cred);
        $split = empty($input->meta['split']) ? [] : ['split' => $input->meta['split']];
        $response = HttpClientFactory::send(fn () => $this->client($cred)->post('/payments', [
            'customer' => $customerId,
            'billingType' => 'CREDIT_CARD',
            'dueDate' => Carbon::instance($input->vencimento)->toDateString(),
            'description' => $input->descricao,
            'externalReference' => $input->idempotencyKey,
        ] + ($parcelas > 1 ? ['installmentCount' => $parcelas, 'totalValue' => $total] : ['value' => $total]) + $split));
        $this->exigirResposta($response, 'criar a cobrança no cartão');

        return $this->paginaDoCartao($response->json() ?? [], ['parcelas' => $parcelas, 'total_centavos' => $input->valorCentavos, 'aprovada' => false] + $split);
    }

    public function cobrancaNaPagina(string $referencia, object $cred): ?CobrancaEmitidaResult
    {
        $this->assertCredential($cred);
        $r = HttpClientFactory::send(fn () => $this->client($cred)->get('/payments', ['externalReference' => $referencia, 'limit' => 100]));
        $this->exigirResposta($r, 'procurar a cobrança');
        $vivas = self::vivas($r->json('data'))->sortBy('installmentNumber')->values();
        if ($vivas->every(fn ($p) => ($p['status'] ?? '') === 'REFUNDED')) { // nenhuma, ou tudo já devolvido
            return null;
        }
        $a = (array) $vivas->first();

        return $this->paginaDoCartao($a, ['parcelas' => $vivas->count(), 'total_centavos' => (int) round($vivas->sum(fn ($p) => (float) ($p['value'] ?? 0)) * 100),
            'aprovada' => $vivas->contains(fn ($p) => ! in_array((string) ($p['status'] ?? ''), ['PENDING', 'OVERDUE'], true))] + (empty($a['split']) ? [] : ['split' => $a['split']]));
    }

    /** @return \Illuminate\Support\Collection<int, array<string, mixed>> as cobranças da lista que não foram apagadas */
    private static function vivas(mixed $lista): \Illuminate\Support\Collection
    {
        /** @var list<array<string, mixed>> $todas */
        $todas = array_values((array) $lista);

        return collect($todas)->filter(fn (array $p) => empty($p['deleted']))->values();
    }

    /** @param array<string, mixed> $data @param array<string, mixed> $nosso */
    private function paginaDoCartao(array $data, array $nosso): CobrancaEmitidaResult
    {
        $id = (string) ($data['id'] ?? '');
        if ($id === '') {
            throw new GatewayUnavailableException('Asaas cartão respondeu sem o código da cobrança');
        }

        return new CobrancaEmitidaResult(
            cobrancaId: 0,
            gatewayExternalId: $id,
            tipo: 'card',
            emitidaEm: new \DateTimeImmutable(),
            boletoPdfUrl: str_starts_with((string) ($data['invoiceUrl'] ?? ''), 'https://') ? (string) $data['invoiceUrl'] : null,
            nossoNumero: ! empty($data['installment']) ? (string) $data['installment'] : null,
            payloadGateway: $nosso + $data,
        );
    }

    private function apagarNaPagina(string $id, string $parcelamento, object $cred): void
    {
        $this->exigirResposta(HttpClientFactory::send(fn () => $this->client($cred)->delete($parcelamento !== '' ? "/installments/{$parcelamento}" : "/payments/{$id}")), 'trocar a cobrança de antes');
    }

    public function negativar(Cobranca $cobranca, object $cred, array $devedor): string
    {
        $this->assertCredential($cred);
        $pagamento = (string) $cobranca->getAttribute('gateway_external_id');
        if ($pagamento === '') {
            throw new InvalidPayerException('A cobrança não tem o código do Asaas.');
        }

        // Uma por cobrança: a que ficou sem resposta, ou foi pedida no site do Asaas, é a mesma.
        if (($viva = $this->negativacaoViva($cobranca, $cred)) !== null) {
            return $viva;
        }

        $response = HttpClientFactory::send(fn () => $this->client($cred)->post('/paymentDunnings', array_filter([
            'payment' => $pagamento,
            'type' => 'CREDIT_BUREAU',
            'description' => (string) $cobranca->getAttribute('descricao'),
            'customerName' => $devedor['nome'] ?? '',
            'customerCpfCnpj' => $devedor['documento'] ?? '',
            'customerPrimaryPhone' => $devedor['telefone'] ?? '',
            'customerPostalCode' => $devedor['cep'] ?? '',
            'customerAddress' => $devedor['rua'] ?? '',
            'customerAddressNumber' => $devedor['numero'] ?? '',
            'customerComplement' => $devedor['complemento'] ?? '',
            'customerProvince' => $devedor['bairro'] ?? '',
        ], fn (string $v) => $v !== '')));
        $this->exigirResposta($response, 'pedir a negativação');
        $id = (string) $response->json('id');
        if ($id === '') {
            throw new GatewayUnavailableException('Asaas negativação respondeu sem o código do pedido');
        }

        return $id;
    }

    public function negativacaoViva(Cobranca $cobranca, object $cred): ?string
    {
        $this->assertCredential($cred);
        $r = HttpClientFactory::send(fn () => $this->client($cred)->get('/paymentDunnings', ['payment' => (string) $cobranca->getAttribute('gateway_external_id'), 'limit' => 100]));
        $this->exigirResposta($r, 'procurar a negativação');
        $viva = collect((array) $r->json('data'))->first(fn ($n) => ! in_array((string) ($n['status'] ?? ''), self::NEGATIVACAO_ENCERRADA, true));

        return $viva === null ? null : (string) ($viva['id'] ?? '');
    }

    public function retirarNegativacao(string $codigo, object $cred): void
    {
        $this->assertCredential($cred);
        $hoje = HttpClientFactory::send(fn () => $this->client($cred)->get('/paymentDunnings/'.rawurlencode($codigo)));
        $this->exigirResposta($hoje, 'consultar a negativação');
        if (in_array((string) $hoje->json('status'), [...self::NEGATIVACAO_ENCERRADA, 'AWAITING_CANCELLATION'], true)) {
            return;
        }
        $this->exigirResposta(HttpClientFactory::send(fn () => $this->client($cred)->post('/paymentDunnings/'.rawurlencode($codigo).'/cancel')), 'retirar a negativação');
    }

    /** Situações em que a negativação não pesa mais sobre o cliente. */
    private const NEGATIVACAO_ENCERRADA = ['PAID', 'DENIED', 'CANCELLED'];

    /** Falhou: diz o que o Asaas respondeu, para quem corrige. */
    private function exigirResposta(\Illuminate\Http\Client\Response $r, string $oque): void
    {
        if ($r->failed()) {
            $motivo = trim((string) $r->json('errors.0.description'));
            throw new GatewayUnavailableException("Asaas: não deu para {$oque} ({$r->status()})", $r->status(), null, $motivo !== '' ? mb_substr($motivo, 0, 200) : null);
        }
    }

    /** O código do parcelamento, na compra feita no cartão em mais de uma vez. */
    private function parcelamento(object $cobranca): string
    {
        return ($cobranca->tipo ?? null) === 'card' ? (string) ($cobranca->nosso_numero ?? '') : '';
    }

    public function cancelar(object $cobranca, object $cred, string $motivo): void
    {
        $this->assertCredential($cred);
        $extId = (string) ($cobranca->gateway_external_id ?? '');
        if ($extId === '') {
            throw new InvalidPayerException('Cobranca sem gateway_external_id pra cancelar no Asaas');
        }

        $todas = $this->parcelamento($cobranca);
        $response = HttpClientFactory::send(fn () => $this->client($cred)->delete($todas !== '' ? "/installments/{$todas}" : "/payments/{$extId}"));
        if ($response->failed() && ! $this->jaNaoExiste($cobranca, $cred)) {
            throw new GatewayUnavailableException(
                "Asaas cancelar falhou ({$response->status()}): " . substr($response->body(), 0, 200),
                $response->status(),
            );
        }
    }

    /**
     * A cobrança foi apagada no painel do Asaas? Só vale com ele dizendo: marcada como apagada, ou não encontrada na mesma conta
     * em que está o cliente dela. Com a chave de outra conta tudo parece não existir, e soltar deixaria a cobrança viva lá.
     */
    private function jaNaoExiste(object $cobranca, object $cred): bool
    {
        $ler = fn (string $rota, array $q = []) => HttpClientFactory::send(fn () => $this->client($cred)->get($rota, $q));
        if (($todas = $this->parcelamento($cobranca)) !== '') {
            $parcelas = $ler("/installments/{$todas}/payments", ['limit' => 100]);
            if (($parcelas->failed() && $parcelas->status() !== 404) || self::vivas($parcelas->json('data'))->isNotEmpty()) {
                return false;
            }
        }
        $r = $ler('/payments/'.$cobranca->gateway_external_id);
        if ($r->successful()) {
            return $r->json('deleted') === true;
        }
        $cliente = (string) (((array) $cobranca->payload_gateway)['customer'] ?? '');

        return $r->status() === 404 && $cliente !== '' && $ler("/customers/{$cliente}")->successful();
    }

    public function refund(object $cobranca, object $cred, ?int $valorCentavos, string $motivo): void
    {
        $this->assertCredential($cred);
        $extId = (string) ($cobranca->gateway_external_id ?? '');
        if ($extId === '') {
            throw new InvalidPayerException('Cobranca sem gateway_external_id pra estornar no Asaas');
        }

        $payload = ['description' => $motivo];
        if ($valorCentavos !== null) {
            $payload['value'] = round($valorCentavos / 100, 2);
        }

        $todas = $this->parcelamento($cobranca);
        $response = HttpClientFactory::send(fn () => $this->client($cred)->post(($todas !== '' ? "/installments/{$todas}" : "/payments/{$extId}").'/refund', $payload));
        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Asaas refund falhou ({$response->status()}): " . substr($response->body(), 0, 200),
                $response->status(),
            );
        }
    }

    public function consultar(object $cobranca, object $cred): CobrancaStatus
    {
        $this->assertCredential($cred);
        $extId = (string) ($cobranca->gateway_external_id ?? '');
        if ($extId === '') {
            throw new InvalidPayerException('Cobranca sem gateway_external_id pra consultar no Asaas');
        }

        $response = HttpClientFactory::send(fn () => $this->client($cred)->get("/payments/{$extId}"));
        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Asaas consultar falhou ({$response->status()}): " . substr($response->body(), 0, 200),
                $response->status(),
            );
        }

        $data = $response->json() ?? [];
        $quando = $data['paymentDate'] ?? null;
        $valor = $data['value'] ?? null;

        // No cartão em várias vezes o cliente aprova a compra inteira de uma vez, e o Asaas tem uma cobrança por parcela:
        // o valor pago é a soma delas. Sem a lista não há valor certo, e o aviso é tentado de novo.
        $lista = collect([$data]);
        if (($todas = $this->parcelamento($cobranca)) !== '') {
            $parcelas = HttpClientFactory::send(fn () => $this->client($cred)->get("/installments/{$todas}/payments", ['limit' => 100]));
            $this->exigirResposta($parcelas, 'ler as parcelas do cartão');
            $lista = self::vivas($parcelas->json('data'));
            $valor = $lista->sum(fn ($p) => (float) ($p['value'] ?? 0));
        }
        if (! empty($cobranca->payload_gateway['parcelas'])) { // cobrada pela página: vale o dia em que o cliente aprovou
            // Devolvida uma parcela, a compra continua aprovada pelas outras; quanto voltou vai à parte, parcela por parcela.
            $data = $lista->sortBy('installmentNumber')->first(fn ($p) => $this->mapStatus((string) ($p['status'] ?? '')) === 'paga') ?? $data;
            $quando = $data['confirmedDate'] ?? $data['paymentDate'] ?? null;
            $data['devolvido_por_parcela'] = $lista->mapWithKeys(fn ($p) => [(string) ($p['id'] ?? '') => self::devolvido($p)])->filter()->all();
        }

        // `value` é o que o cliente pagou (com juros e multa, se houve). `netValue` é o que sobra depois da
        // taxa do Asaas: a taxa é despesa da empresa, não dívida do cliente, e não pode ficar em aberto na conta.
        return new CobrancaStatus(
            status: $this->mapStatus((string) ($data['status'] ?? '')),
            pagaEm: ! empty($quando) ? new \DateTimeImmutable($quando) : null,
            valorPagoCentavos: $valor !== null ? (int) round((float) $valor * 100) : null,
            formaPagamento: $this->mapBillingType((string) ($data['billingType'] ?? '')),
            payloadGateway: $data,
        );
    }

    /** @param array<string, mixed> $p uma parcela @return int centavos que já voltaram ao cliente */
    private static function devolvido(array $p): int
    {
        $reais = in_array((string) ($p['status'] ?? ''), ['REFUNDED', 'CHARGEBACK_REQUESTED', 'CHARGEBACK_DISPUTE'], true) ? (float) ($p['value'] ?? 0)
            : collect((array) ($p['refunds'] ?? []))->filter(fn ($r) => ($r['status'] ?? '') === 'DONE')->sum(fn ($r) => (float) ($r['value'] ?? 0));

        return (int) round($reais * 100);
    }

    public function healthCheck(object $cred): DriverHealth
    {
        $this->assertCredential($cred);
        $start = microtime(true);

        try {
            $response = $this->clientHealth($cred)->get('/finance/balance');
            $latencyMs = (int) round((microtime(true) - $start) * 1000);

            if ($response->successful()) {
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
                errorMessage: "Asaas {$response->status()}: " . substr($response->body(), 0, 120),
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

    public function processWebhook(array $payload, object $cred): ?object
    {
        $extId = (string) ($payload['payment']['id'] ?? $payload['id'] ?? '');
        if ($extId === '') {
            return null;
        }

        return (object) [
            'gateway_external_id' => $extId,
            // No cartão em várias vezes cada parcela avisa com o código dela; o do parcelamento acha a mesma cobrança.
            'nosso_numero'        => ($payload['payment']['billingType'] ?? null) === 'CREDIT_CARD' ? (string) ($payload['payment']['installment'] ?? '') : '',
            // A cobrança cujo pedido ficou sem resposta ainda não tem nenhum dos dois códigos: a referência é a nossa.
            'referencia'          => ($payload['payment']['billingType'] ?? null) === 'CREDIT_CARD' ? (string) ($payload['payment']['externalReference'] ?? '') : '',
            'gateway_key'         => $this->key(),
            'raw_payload'         => $payload,
        ];
    }

    // ─── helpers ─────────────────────────────────────────────────────────

    private function emitirPayment(EmitirCobrancaInput $input, object $cred, string $billingType): CobrancaEmitidaResult
    {
        $this->assertCredential($cred);
        $customerId = $this->resolveCustomer($input, $cred);

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->post('/payments', [
                'customer'           => $customerId,
                'billingType'        => $billingType, // BOLETO | PIX
                'value'              => round($input->valorCentavos / 100, 2),
                'dueDate'            => Carbon::instance($input->vencimento)->toDateString(),
                'description'        => $input->descricao,
                'externalReference'  => $input->idempotencyKey,
                'postalService'      => false,
            ] + (empty($input->meta['split']) ? [] : ['split' => $input->meta['split']])));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Asaas {$billingType} falhou ({$response->status()}): " . substr($response->body(), 0, 200),
                $response->status(),
            );
        }

        $data = $response->json() ?? [];
        $id = (string) ($data['id'] ?? '');
        if ($id === '') {
            throw new InvalidPayerException('Asaas retornou sem id — payload incompleto');
        }

        // BOLETO → busca identificationField + bankSlipUrl
        // PIX → busca QR code
        $linhaDigitavel = null;
        $codigoBarras = null;
        $boletoPdfUrl = null;
        $pixEmv = null;

        if ($billingType === 'BOLETO') {
            $bankSlip = HttpClientFactory::send(fn () => $this->client($cred)->get("/payments/{$id}/identificationField"));
            if ($bankSlip->successful()) {
                $bs = $bankSlip->json() ?? [];
                $linhaDigitavel = (string) ($bs['identificationField'] ?? '');
                $codigoBarras = (string) ($bs['barCode'] ?? '');
            }
            $boletoPdfUrl = (string) ($data['bankSlipUrl'] ?? '');
        }

        if ($billingType === 'PIX') {
            $pixData = HttpClientFactory::send(fn () => $this->client($cred)->get("/payments/{$id}/pixQrCode"));
            if ($pixData->successful()) {
                $pd = $pixData->json() ?? [];
                $pixEmv = (string) ($pd['payload'] ?? '');
            }
        }

        return new CobrancaEmitidaResult(
            cobrancaId: 0,
            gatewayExternalId: $id,
            tipo: $billingType === 'BOLETO' ? 'boleto' : 'pix_cob',
            emitidaEm: new \DateTimeImmutable(),
            linhaDigitavel: $linhaDigitavel,
            codigoBarras: $codigoBarras,
            pixEmv: $pixEmv,
            boletoPdfUrl: $boletoPdfUrl,
            // O que foi pedido de divisão fica com a cobrança: a parte do parceiro sai dela, não da regra do dia do pagamento.
            payloadGateway: $data + (empty($input->meta['split']) ? [] : ['split' => $input->meta['split']]),
        );
    }

    /**
     * Asaas exige customer pre-existente. Cria via externalReference (idempotente).
     */
    private function resolveCustomer(EmitirCobrancaInput $input, PaymentGatewayCredential $cred): string
    {
        $externalRef = 'contact:' . $input->contactId;
        $cpfCnpj = preg_replace('/\D/', '', $input->meta['payer_cpf_cnpj'] ?? '');
        $name = $input->meta['payer_name'] ?? "Pagador {$input->contactId}";
        $email = $input->meta['payer_email'] ?? null;

        // Procura por externalReference primeiro
        $existing = HttpClientFactory::send(fn () => $this->client($cred)->get('/customers', ['externalReference' => $externalRef]));
        if ($existing->successful()) {
            $data = $existing->json() ?? [];
            if (! empty($data['data'][0]['id'])) {
                return (string) $data['data'][0]['id'];
            }
        }

        // Cria novo
        $created = HttpClientFactory::send(fn () => $this->client($cred)->post('/customers', array_filter([
            'name'              => $name,
            'cpfCnpj'           => $cpfCnpj,
            'email'             => $email,
            'externalReference' => $externalRef,
        ])));

        if ($created->failed()) {
            throw new InvalidPayerException(
                "Asaas customer create falhou ({$created->status()}): " . substr($created->body(), 0, 200)
            );
        }

        $newId = (string) ($created->json('id') ?? '');
        if ($newId === '') {
            throw new InvalidPayerException('Asaas customer create retornou sem id');
        }

        return $newId;
    }

    private function assertCredential(object $cred): void
    {
        if (! $cred instanceof PaymentGatewayCredential) {
            throw new CredentialMisconfiguredException(
                'Credential precisa ser PaymentGatewayCredential, recebeu: ' . get_class($cred)
            );
        }
        if ($cred->gateway_key !== 'asaas') {
            throw new CredentialMisconfiguredException(
                "Credential gateway_key='{$cred->gateway_key}' não bate com driver Asaas"
            );
        }
        if (empty($cred->config_json['api_key'])) {
            throw new CredentialMisconfiguredException('Falta a chave de acesso (API) do Asaas no cadastro em Configurações › Gateways de pagamento. Complete o cadastro lá e tente de novo.');
        }
    }

    private function baseUrl(PaymentGatewayCredential $cred): string
    {
        return $cred->ambiente === 'sandbox'
            ? self::API_BASE_SANDBOX
            : self::API_BASE_PRODUCTION;
    }

    /**
     * Cliente principal — com retry + 429 handler via HttpClientFactory
     * (Auditoria 2026-05-23 Onda 4e gap #1+#2).
     */
    private function client(PaymentGatewayCredential $cred): PendingRequest
    {
        $config = $cred->config_json ?? [];

        return HttpClientFactory::make(
            baseUrl: $this->baseUrl($cred),
            headers: [
                'access_token' => (string) ($config['api_key'] ?? ''),
                'Accept'       => 'application/json',
            ],
            timeoutSec: 30,
        );
    }

    /**
     * Cliente healthcheck — SEM retry (1 fail = down).
     */
    private function clientHealth(PaymentGatewayCredential $cred): PendingRequest
    {
        $config = $cred->config_json ?? [];

        return HttpClientFactory::make(
            baseUrl: $this->baseUrl($cred),
            headers: [
                'access_token' => (string) ($config['api_key'] ?? ''),
                'Accept'       => 'application/json',
            ],
            timeoutSec: 30,
            withRetry: false,
        );
    }

    private function mapStatus(string $asaasStatus): string
    {
        return match ($asaasStatus) {
            'CONFIRMED', 'RECEIVED', 'RECEIVED_IN_CASH' => 'paga',
            'PENDING', 'AWAITING_RISK_ANALYSIS'         => 'emitida',
            'OVERDUE'                                   => 'vencida',
            'CHARGEBACK_REQUESTED', 'CHARGEBACK_DISPUTE', 'REFUNDED',
            'REFUND_REQUESTED', 'REFUND_IN_PROGRESS'    => 'cancelada',
            default                                     => 'pending',
        };
    }

    private function mapBillingType(string $billingType): ?string
    {
        return match ($billingType) {
            'BOLETO'       => 'boleto',
            'PIX'          => 'pix',
            'CREDIT_CARD'  => 'cartao',
            default        => null,
        };
    }
}
