<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Drivers;

use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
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
 * Driver Sicredi — API de Cobrança (boleto registrado, tradicional ou híbrido com Pix).
 *
 * Fonte: "Manual API da Cobrança" oficial do Sicredi, versão 4.0 de 24/06/2026 (PDF público em
 * sicredi.com.br), lido em 2026-12-15. Seções 7.1 (autenticação), 7.2 (cadastro), 7.4 (baixa),
 * 7.18 (consulta por nosso número) e 23 (webhook).
 *
 *   - Host único `https://api-parceiro.sicredi.com.br`; homologação usa o prefixo `/sb` nos paths.
 *   - Toda chamada leva o header `x-api-key` (UUID gerado no Portal do Desenvolvedor, um por
 *     ambiente). Sem certificado (mTLS) na Cobrança.
 *   - Token em POST /auth/openapi/token (form): `grant_type=password`, `username` = código do
 *     beneficiário + código da cooperativa, `password` = Código de Acesso gerado no Internet
 *     Banking (Cobrança > Código de Acesso > Gerar), `scope=cobranca`, header `context: COBRANCA`.
 *   - Cadastro: POST /cobranca/boleto/v1/boletos (201) com headers `cooperativa` e `posto`.
 *   - Consulta: GET /cobranca/boleto/v1/boletos?codigoBeneficiario=&nossoNumero=.
 *   - Baixa: PATCH /cobranca/boleto/v1/boletos/{nossoNumero}/baixa com corpo `{}` (202).
 *   - Valores em REAIS com 2 casas (number 14,2).
 *
 * Campos em `config_json`: x_api_key, codigo_acesso, cooperativa (4 dígitos), posto (2),
 * codigo_beneficiario (5). Opcionais: tipo_cobranca (HIBRIDO padrão | NORMAL), especie_documento
 * (DUPLICATA_MERCANTIL_INDICACAO padrão), webhook_token (gravado pelo comando de cadastro do aviso).
 *
 * Valor (regra mestre): centavos viram reais por divisão exata por 100, arredondada em 2 casas; a
 * leitura do pago faz o caminho inverso (reais × 100, arredondado). Multa e juros vão como
 * percentual (juros ao mês, como nos outros bancos); desconto de pontualidade vai em valor fixo até
 * a data-limite.
 */
class SicrediApiDriver implements PaymentDriverContract
{
    private const HOST = 'https://api-parceiro.sicredi.com.br';

    /** @var array<string, string> */
    private array $tokenCache = [];

    public function key(): string
    {
        return 'sicredi_api';
    }

    public function supports(string $tipo): bool
    {
        // No híbrido o Pix vai no mesmo boleto (QR Code). Pix avulso é outra API do Sicredi.
        return $tipo === 'boleto';
    }

    public function emitirBoleto(EmitirCobrancaInput $input, object $cred): CobrancaEmitidaResult
    {
        $this->assertCredential($cred);

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->withHeaders($this->headersConta($cred))
            ->post($this->path($cred, '/cobranca/boleto/v1/boletos'), $this->buildPayload($input, $cred)));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Sicredi boleto falhou ({$response->status()}): " . $this->mensagem($response)
            );
        }

        $data = $response->json() ?? [];
        $nossoNumero = (string) ($data['nossoNumero'] ?? '');
        if ($nossoNumero === '') {
            throw new InvalidPayerException('Sicredi retornou o boleto sem nosso número.');
        }

        return new CobrancaEmitidaResult(
            cobrancaId: 0,
            gatewayExternalId: $nossoNumero,
            tipo: 'boleto',
            emitidaEm: new \DateTimeImmutable(),
            linhaDigitavel: $this->texto($data['linhaDigitavel'] ?? null),
            codigoBarras: $this->texto($data['codigoBarras'] ?? null),
            pixEmv: $this->texto($data['qrCode'] ?? null),
            nossoNumero: $nossoNumero,
            payloadGateway: $data,
        );
    }

    public function emitirPix(EmitirCobrancaInput $input, object $cred, string $tipo): CobrancaEmitidaResult
    {
        throw new DriverNotSupportedException('Sicredi: o Pix vai junto do boleto híbrido. Pix avulso não está ligado.');
    }

    public function emitirPixAutomatico(EmitirCobrancaInput $input, object $cred): CobrancaEmitidaResult
    {
        throw new DriverNotSupportedException('Sicredi: Pix Automático não está ligado.');
    }

    public function cobrarCartao(EmitirCobrancaInput $input, object $cred, CardToken $token): CobrancaEmitidaResult
    {
        throw new DriverNotSupportedException('Sicredi: cobrança em cartão não está ligada. Use Asaas.');
    }

    /**
     * Pedido de baixa. O Sicredi responde 202 (MOVIMENTO_ENVIADO): a baixa é processada depois, e
     * a consulta passa a mostrar BAIXADO POR SOLICITACAO.
     */
    public function cancelar(object $cobranca, object $cred, string $motivo): void
    {
        $this->assertCredential($cred);
        $nossoNumero = $this->referencia($cobranca);
        $config = $cred->config_json;

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->withHeaders($this->headersConta($cred) + ['codigoBeneficiario' => (string) $config['codigo_beneficiario']])
            ->withBody('{}', 'application/json')
            ->patch($this->path($cred, "/cobranca/boleto/v1/boletos/{$nossoNumero}/baixa")));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Sicredi baixa falhou ({$response->status()}): " . $this->mensagem($response),
                $response->status(),
            );
        }
    }

    public function refund(object $cobranca, object $cred, ?int $valorCentavos, string $motivo): void
    {
        throw new DriverNotSupportedException('Sicredi: boleto pago não é estornado pela API — a devolução é por transferência.');
    }

    public function consultar(object $cobranca, object $cred): CobrancaStatus
    {
        $this->assertCredential($cred);
        $nossoNumero = $this->referencia($cobranca);

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->withHeaders($this->headersConta($cred))
            ->get($this->path($cred, '/cobranca/boleto/v1/boletos'), [
                'codigoBeneficiario' => (string) $cred->config_json['codigo_beneficiario'],
                'nossoNumero'        => $nossoNumero,
            ]));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Sicredi consultar falhou ({$response->status()}): " . $this->mensagem($response)
            );
        }

        $data = $response->json() ?? [];
        $situacao = self::situacao((string) ($data['situacao'] ?? ''));

        if (! str_starts_with($situacao, 'LIQUIDADO')) {
            return new CobrancaStatus(status: $this->mapStatus($situacao), payloadGateway: $data);
        }

        $liq = is_array($data['dadosLiquidacao'] ?? null) ? $data['dadosLiquidacao'] : [];
        $valor = $liq['valor'] ?? null;
        $data_ = $liq['data'] ?? $data['dataPrevisaoPagamento'] ?? null;

        return new CobrancaStatus(
            status: 'paga',
            pagaEm: $data_ ? new \DateTimeImmutable((string) $data_) : null,
            // Reais (14,2) na origem → centavos inteiros.
            valorPagoCentavos: is_numeric($valor) ? (int) round(((float) $valor) * 100) : null,
            formaPagamento: $situacao === 'LIQUIDADO PIX' ? 'pix' : 'boleto',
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
                errorMessage: "Sicredi autenticação falhou ({$response->status()})",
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
     * Aviso de liquidação (webhook do Sicredi). O corpo traz `nossoNumero`, `movimento` (ex.
     * LIQUIDACAO_PIX) e valores em texto, mas não é assinado: serve de gatilho para consultar o
     * boleto, nunca de fonte do valor.
     */
    public function processWebhook(array $payload, object $cred): ?object
    {
        $nossoNumero = trim((string) ($payload['nossoNumero'] ?? ''));
        if ($nossoNumero === '' || ! ctype_digit($nossoNumero)) {
            return null;
        }

        return (object) [
            'gateway_external_id' => $nossoNumero,
            'gateway_key'         => $this->key(),
            'raw_payload'         => $payload,
        ];
    }

    /**
     * Cadastra (ou atualiza, se o contrato já existe) a URL do aviso de liquidação.
     * O manual só publica o contrato em produção.
     */
    public function registerWebhook(object $cred, string $url): bool
    {
        $this->assertCredential($cred);
        if ($cred->ambiente === 'sandbox') {
            throw new DriverNotSupportedException('Sicredi: o contrato de aviso só existe em produção.');
        }
        $config = $cred->config_json;

        $contrato = [
            'cooperativa'     => (string) $config['cooperativa'],
            'posto'           => (string) $config['posto'],
            'codBeneficiario' => (string) $config['codigo_beneficiario'],
            'eventos'         => ['LIQUIDACAO'],
            'url'             => $url,
            'urlStatus'       => 'ATIVO',
            'contratoStatus'  => 'ATIVO',
        ];

        $criar = HttpClientFactory::send(fn () => $this->client($cred)
            ->post('/cobranca/boleto/v1/webhook/contrato/', $contrato));
        if ($criar->successful()) {
            return true;
        }
        if ($criar->status() !== 422) {
            return false;
        }

        // "Contrato já existente." — um por beneficiário: troca a URL do contrato que existe.
        $consulta = HttpClientFactory::send(fn () => $this->client($cred)
            ->get('/cobranca/boleto/v1/webhook/contratos/', [
                'cooperativa' => $contrato['cooperativa'],
                'posto'       => $contrato['posto'],
                'beneficiario' => $contrato['codBeneficiario'],
            ]));
        $lista = $consulta->json() ?? [];
        $primeiro = array_is_list($lista) ? ($lista[0] ?? []) : $lista;
        $idContrato = (string) ($primeiro['idContrato'] ?? '');
        if (! $consulta->successful() || $idContrato === '') {
            return false;
        }

        return HttpClientFactory::send(fn () => $this->client($cred)
            ->put("/cobranca/boleto/v1/webhook/contrato/{$idContrato}", $contrato))->successful();
    }

    /**
     * `seuNumero` (10 caracteres, obrigatório): derivado da nossa chave, para o mesmo título sair
     * sempre com o mesmo número.
     */
    /**
     * Boletos liquidados no período (`GET /cobranca/boleto/v1/boletos/liquidados/dia`), um dia por
     * consulta, para a Conciliação. O Sicredi informa o Pix pago no fim de semana no dia útil
     * seguinte, por isso todos os dias do período são consultados, e a data que vale é a
     * `dataPagamento` do item, não o dia consultado.
     *
     * Até 500 itens por página, com `hasNext` indicando a próxima. O manual não diz se a numeração
     * começa em 0 ou em 1: a primeira consulta vai sem `pagina`, as seguintes de 1 em diante, e o
     * que já veio é descartado pela chave nossoNumero + dataPagamento.
     *
     * @return list<array<string, mixed>>
     */
    public function liquidados(object $cred, \DateTimeInterface $de, \DateTimeInterface $ate): array
    {
        $this->assertCredential($cred);

        $itens = [];
        $dia = \DateTimeImmutable::createFromInterface($de)->setTime(0, 0);
        $fim = \DateTimeImmutable::createFromInterface($ate)->setTime(0, 0);

        while ($dia <= $fim) {
            $pagina = null;
            do {
                $query = [
                    'codigoBeneficiario' => (string) $cred->config_json['codigo_beneficiario'],
                    'dia'                => $dia->format('d/m/Y'),
                ];
                if ($pagina !== null) {
                    $query['pagina'] = $pagina;
                }

                $response = HttpClientFactory::send(fn () => $this->client($cred)
                    ->withHeaders($this->headersConta($cred))
                    ->get($this->path($cred, '/cobranca/boleto/v1/boletos/liquidados/dia'), $query));

                if ($response->failed()) {
                    throw new GatewayUnavailableException(
                        "Sicredi liquidados falhou ({$response->status()}): " . $this->mensagem($response)
                    );
                }

                $lista = (array) $response->json('items', []);
                foreach ($lista as $item) {
                    $nossoNumero = is_array($item) ? $this->texto($item['nossoNumero'] ?? null) : null;
                    if ($nossoNumero !== null) {
                        $itens[$nossoNumero . '|' . ($item['dataPagamento'] ?? '')] = $item;
                    }
                }

                $proxima = $lista !== [] && filter_var($response->json('hasNext'), FILTER_VALIDATE_BOOLEAN);
                $pagina = $pagina === null ? 1 : $pagina + 1;
            } while ($proxima && $pagina <= 50);

            $dia = $dia->modify('+1 day');
        }

        return array_values($itens);
    }

    public static function seuNumero(string $chave): string
    {
        return strtoupper(substr(hash('sha256', 'sicredi:' . $chave), 0, 10));
    }

    /** O manual escreve a situação com espaço na consulta e com sublinhado no glossário. */
    public static function situacao(string $s): string
    {
        return strtoupper(trim(str_replace('_', ' ', $s)));
    }

    // ─── helpers ─────────────────────────────────────────────────────────

    private function buildPayload(EmitirCobrancaInput $input, PaymentGatewayCredential $cred): array
    {
        if ($input->valorCentavos <= 0) {
            throw new InvalidPayerException('Sicredi não emite boleto de valor zero.');
        }

        $config = $cred->config_json;
        $meta = $input->meta;
        $documento = (string) preg_replace('/\D/', '', (string) ($meta['payer_cpf_cnpj'] ?? ''));
        if (! in_array(strlen($documento), [11, 14], true)) {
            throw new InvalidPayerException('Sicredi exige CPF ou CNPJ do pagador.');
        }
        $nome = trim((string) ($meta['payer_name'] ?? ''));
        if ($nome === '') {
            throw new InvalidPayerException('Sicredi exige o nome do pagador.');
        }

        $pagador = [
            'tipoPessoa' => strlen($documento) === 11 ? 'PESSOA_FISICA' : 'PESSOA_JURIDICA',
            'documento'  => $documento,
            'nome'       => mb_substr($nome, 0, 40),
        ];
        // Endereço só é exigido quando a carteira valida CEP: vai quando a venda tem.
        $cep = (string) preg_replace('/\D/', '', (string) ($meta['payer_cep'] ?? ''));
        if (strlen($cep) === 8) {
            $pagador += array_filter([
                'endereco' => mb_substr((string) ($meta['payer_address'] ?? ''), 0, 40),
                'cidade'   => mb_substr((string) ($meta['payer_city'] ?? ''), 0, 40),
                'uf'       => mb_substr((string) ($meta['payer_uf'] ?? ''), 0, 2),
                'cep'      => $cep,
            ], fn ($v) => $v !== '');
        }
        $email = (string) ($meta['payer_email'] ?? '');
        if ($email !== '' && mb_strlen($email) <= 40) {
            $pagador['email'] = $email;
        }

        $vencimento = Carbon::instance($input->vencimento)->toDateString();

        $payload = [
            'tipoCobranca'       => strtoupper((string) ($config['tipo_cobranca'] ?? 'HIBRIDO')) === 'NORMAL' ? 'NORMAL' : 'HIBRIDO',
            'codigoBeneficiario' => (string) $config['codigo_beneficiario'],
            'pagador'            => $pagador,
            'especieDocumento'   => (string) ($config['especie_documento'] ?? 'DUPLICATA_MERCANTIL_INDICACAO'),
            'seuNumero'          => self::seuNumero($input->idempotencyKey),
            'dataVencimento'     => $vencimento,
            'valor'              => self::reais($input->valorCentavos),
        ];

        $multaPct = (float) ($input->multa['percentual'] ?? 0);
        if ($multaPct > 0) {
            $payload['tipoMulta'] = 'PERCENTUAL';
            $payload['multa'] = round($multaPct, 2);
        }
        $jurosPct = (float) ($input->juros['percentual'] ?? 0);
        if ($jurosPct > 0) {
            $payload['tipoJuros'] = 'PERCENTUAL';
            $payload['tipoJurosPercentual'] = 'MENSAL';
            $payload['juros'] = round($jurosPct, 2);
        }

        $descontoCentavos = (int) ($input->desconto['valor_centavos'] ?? 0);
        if ($descontoCentavos > 0) {
            if ($descontoCentavos >= $input->valorCentavos) {
                throw new InvalidPayerException('Sicredi: o desconto precisa ser menor que o valor do boleto.');
            }
            $limite = ! empty($input->desconto['data_limite'])
                ? Carbon::parse((string) $input->desconto['data_limite'])->toDateString()
                : $vencimento;
            if ($limite > $vencimento) {
                throw new InvalidPayerException('Sicredi: a data do desconto não pode passar do vencimento.');
            }
            $payload['tipoDesconto'] = 'VALOR';
            $payload['valorDesconto1'] = self::reais($descontoCentavos);
            $payload['dataDesconto1'] = $limite;
        }

        $instrucao = trim((string) $input->instrucoesPagador);
        if ($instrucao !== '') {
            $payload['informativos'] = array_slice(mb_str_split($instrucao, 80), 0, 5);
        }

        return $payload;
    }

    /** Centavos → reais (number 14,2). */
    public static function reais(int $centavos): float
    {
        return round($centavos / 100, 2);
    }

    private function mapStatus(string $situacao): string
    {
        return match (true) {
            str_starts_with($situacao, 'LIQUIDADO') => 'paga',
            str_starts_with($situacao, 'BAIXADO')   => 'cancelada',
            $situacao === 'VENCIDO'                 => 'vencida',
            $situacao === 'REJEITADO'               => 'erro',
            // Em carteira, protesto e negativação seguem em aberto até liquidar ou baixar.
            str_starts_with($situacao, 'EM ')
                || str_starts_with($situacao, 'AGUARDANDO')
                || in_array($situacao, ['PROTESTADO', 'NEGATIVADO'], true) => 'emitida',
            default                                 => 'pending',
        };
    }

    private function referencia(object $cobranca): string
    {
        $nn = trim((string) ($cobranca->gateway_external_id ?? ''));
        if ($nn === '' || ! ctype_digit($nn)) {
            throw new InvalidPayerException('Cobrança sem nosso número do Sicredi (gateway_external_id).');
        }

        return $nn;
    }

    private function assertCredential(object $cred): void
    {
        if (! $cred instanceof PaymentGatewayCredential) {
            throw new CredentialMisconfiguredException(
                'Credential precisa ser PaymentGatewayCredential, recebeu: ' . get_class($cred)
            );
        }
        if ($cred->gateway_key !== 'sicredi_api') {
            throw new CredentialMisconfiguredException(
                "Credential gateway_key='{$cred->gateway_key}' não bate com driver Sicredi"
            );
        }

        $c = (array) ($cred->config_json ?? []);
        $faltando = array_filter(
            ['x_api_key', 'codigo_acesso', 'cooperativa', 'posto', 'codigo_beneficiario'],
            fn ($k) => trim((string) ($c[$k] ?? '')) === ''
        );
        if ($faltando !== []) {
            throw new CredentialMisconfiguredException('Sicredi: falta ' . implode(', ', $faltando) . ' na credencial.');
        }
        if (! preg_match('/^\d{4}$/', (string) $c['cooperativa'])
            || ! preg_match('/^\d{2}$/', (string) $c['posto'])
            || ! preg_match('/^\d{5}$/', (string) $c['codigo_beneficiario'])) {
            throw new CredentialMisconfiguredException(
                'Sicredi: cooperativa tem 4 dígitos, posto 2 e código do beneficiário 5.'
            );
        }
    }

    /** Homologação usa o prefixo /sb em todos os paths. */
    private function path(PaymentGatewayCredential $cred, string $path): string
    {
        return ($cred->ambiente === 'sandbox' ? '/sb' : '') . $path;
    }

    /** @return array<string, string> */
    private function headersConta(PaymentGatewayCredential $cred): array
    {
        return [
            'cooperativa' => (string) $cred->config_json['cooperativa'],
            'posto'       => (string) $cred->config_json['posto'],
        ];
    }

    private function client(PaymentGatewayCredential $cred): PendingRequest
    {
        return HttpClientFactory::make(baseUrl: self::HOST, timeoutSec: 30)
            ->withToken($this->getAccessToken($cred))
            ->withHeaders(['x-api-key' => (string) $cred->config_json['x_api_key']])
            ->acceptJson();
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
                "Sicredi autenticação falhou ({$response->status()}): " . $this->mensagem($response)
            );
        }

        return $this->tokenCache[$key] = (string) $response->json('access_token');
    }

    private function pedirToken(PaymentGatewayCredential $cred): Response
    {
        $c = $cred->config_json;

        return Http::asForm()
            ->timeout(10)
            ->withHeaders(['x-api-key' => (string) $c['x_api_key'], 'context' => 'COBRANCA'])
            ->post(self::HOST . $this->path($cred, '/auth/openapi/token'), [
                'grant_type' => 'password',
                // Código do beneficiário seguido do código da cooperativa (9 dígitos).
                'username'   => (string) $c['codigo_beneficiario'] . (string) $c['cooperativa'],
                'password'   => (string) $c['codigo_acesso'],
                'scope'      => 'cobranca',
            ]);
    }

    /** Mensagem legível do erro do Sicredi (`message`, `errors[].detail` ou o corpo cortado). */
    private function mensagem(Response $response): string
    {
        $json = $response->json();
        if (is_array($json)) {
            if (! empty($json['message'])) {
                return mb_substr((string) $json['message'], 0, 300);
            }
            $detalhes = array_filter(array_map(
                fn ($e) => is_array($e) ? (string) ($e['detail'] ?? $e['title'] ?? '') : '',
                (array) ($json['errors'] ?? [])
            ));
            if ($detalhes !== []) {
                return mb_substr(implode('; ', $detalhes), 0, 300);
            }
        }

        return substr($response->body(), 0, 300);
    }

    private function texto(mixed $v): ?string
    {
        $s = trim((string) ($v ?? ''));

        return $s === '' ? null : $s;
    }
}
