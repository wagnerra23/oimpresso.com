<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Drivers;

use Carbon\Carbon;
use Eduardokum\LaravelBoleto\Boleto\AbstractBoleto;
use Eduardokum\LaravelBoleto\Boleto\Banco\Bb as BbBoleto;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Dto\CobrancaStatus;
use Modules\PaymentGateway\Dto\DriverHealth;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Exceptions\DriverNotSupportedException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\InvalidPayerException;
use Modules\PaymentGateway\Services\Cnab\CnabBoletoAdapter;
use Modules\PaymentGateway\Services\HttpClientFactory;

/**
 * Driver Banco do Brasil — API Cobrança v2 (REST + OAuth2). US-PG-014.
 *
 * Origem: decisão [W] 2026-11-18 ("vai ser api"): boleto do BB pela API em toda empresa
 * migrada. Trava a virada da Sabor Brasil (biz=199), que hoje registra pela API no Delphi.
 *
 * Fonte dos detalhes do protocolo: o componente ACBr que o Delphi do cliente usa em produção
 * (`ACBrBoletoW_BancoBrasil_API.pas` + `ACBrBoletoRet_BancoBrasil_API.pas`), não um palpite:
 *   - token: POST oauth[.hm].bb.com.br/oauth/token, Basic client_id:client_secret,
 *     escopo `cobrancas.boletos-info cobrancas.boletos-requisicao`;
 *   - API: api[.hm].bb.com.br/cobrancas/v2, app key na query `gw-dev-app-key` também em produção;
 *   - SEM certificado (o Delphi da 199 roda com `UseCertificateHTTP := False`);
 *   - datas `dd.mm.aaaa`; numeroTituloCliente = '000' + convênio(7) + sequencial(10).
 *
 * Herda a fundação CNAB só pelo que ela tem de reaproveitável: o contador de nosso número por
 * credencial (`proximoNumero`, travado) e o boleto da lib `eduardokum/laravel-boleto`, que dá o
 * PDF. A remessa não é gerada: o registro vai pela API. A baixa de boleto pago vem da consulta
 * (`consultar`) ou do arquivo de retorno CNAB 240 do `bb_cnab`, como o cliente faz hoje.
 *
 * Campos em `config_json`: client_id, client_secret, app_key, convenio (7 dígitos), carteira,
 * variacao_carteira, agencia, conta, cedente_nome, cedente_documento. Opcional: indicador_pix.
 *
 * Valor (regra mestre): o centavo vira reais com 2 casas; juros e multa são as taxas da carteira
 * (% ao mês e % sobre o valor), sem cálculo nosso; o desconto é o valor fixo até a data limite.
 */
final class BBApiDriver extends CnabBoletoAdapter
{
    private const API_BASE_PRODUCAO = 'https://api.bb.com.br/cobrancas/v2';

    private const API_BASE_HOMOLOGACAO = 'https://api.hm.bb.com.br/cobrancas/v2';

    private const OAUTH_PRODUCAO = 'https://oauth.bb.com.br/oauth/token';

    private const OAUTH_HOMOLOGACAO = 'https://oauth.hm.bb.com.br/oauth/token';

    private const ESCOPO = 'cobrancas.boletos-info cobrancas.boletos-requisicao';

    /** codigoEstadoTituloCobranca (tabela do ACBr) → status da Cobranca. */
    private const SITUACOES = [
        1 => 'emitida',     // normal
        6 => 'paga',        // liquidado
        7 => 'cancelada',   // baixado
        10 => 'paga',       // baixado/pago em cartório
        11 => 'paga',       // liquidado/protestado
        12 => 'paga',       // liquidado em cartório
        16 => 'paga',       // creditado
        2 => 'vencida', 3 => 'vencida', 4 => 'vencida', 5 => 'vencida',
        8 => 'vencida', 9 => 'vencida', 13 => 'vencida',
    ];

    private ?string $pdfPath = null;

    private ?string $pdfErro = null;

    public function key(): string
    {
        return 'bb_api';
    }

    protected function getBoletoClass(): string
    {
        return BbBoleto::class;
    }

    protected function getLayoutVersion(): int
    {
        return 240;
    }

    protected function camposObrigatoriosCnab(): array
    {
        return [
            'client_id', 'client_secret', 'app_key',
            'convenio', 'carteira', 'variacao_carteira',
            'agencia', 'conta', 'cedente_nome', 'cedente_documento',
        ];
    }

    /** Além dos campos, o BB só registra pela API convênio de 7 dígitos (numeroTituloCliente de 20). */
    protected function assertCredential(object $cred): void
    {
        parent::assertCredential($cred);

        if (strlen(preg_replace('/\D/', '', (string) (($cred->config_json ?? [])['convenio'] ?? ''))) !== 7) {
            throw new CredentialMisconfiguredException(
                'BB API exige convênio de 7 dígitos. Convênio de 4 ou 6 dígitos segue pelo arquivo (bb_cnab).'
            );
        }
    }

    public function emitirBoleto(EmitirCobrancaInput $input, object $cred): CobrancaEmitidaResult
    {
        $this->assertCredential($cred);
        $config = $cred->config_json ?? [];

        $boleto = null;
        for ($tentativa = 0; ; $tentativa++) {
            $sequencial = $this->proximoNumero($cred) ?? (int) abs(crc32($input->idempotencyKey)) % 9999999999;
            try {
                $boleto = new BbBoleto($this->buildBoletoData($input, $config, $sequencial));
            } catch (\Throwable $e) {
                throw new InvalidPayerException('Erro ao montar o boleto BB: ' . $e->getMessage());
            }
            if (! $this->nossoNumeroEmUso((string) $boleto->getNossoNumero(), $cred)) {
                break;
            }
            if ($tentativa >= 20) {
                throw new InvalidPayerException('BB API: 20 números seguidos já em uso — confira o contador da credencial.');
            }
        }

        $numeroTitulo = '000' . str_pad(preg_replace('/\D/', '', (string) $config['convenio']), 7, '0', STR_PAD_LEFT)
            . str_pad((string) $sequencial, 10, '0', STR_PAD_LEFT);

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->post($this->path($cred, '/boletos'), $this->payloadRegistro($input, $config, $numeroTitulo)));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "BB API recusou o registro ({$response->status()}): " . substr($response->body(), 0, 300),
                $response->status(),
            );
        }

        $data = $response->json() ?? [];
        $numero = (string) ($data['numero'] ?? '');
        if ($numero === '') {
            throw new InvalidPayerException('BB API respondeu sem o número do boleto (campo numero).');
        }

        $linhaBanco = (string) ($data['linhaDigitavel'] ?? '');
        $codigoBanco = (string) ($data['codigoBarraNumerico'] ?? '');

        // O PDF sai da lib, que recalcula o código de barras. Se o do banco divergir, o PDF
        // ficaria com um código que o banco não reconhece: não grava e registra o porquê.
        $this->gravarPdf($boleto, $input, $cred, $codigoBanco);

        return new CobrancaEmitidaResult(
            cobrancaId: 0,
            gatewayExternalId: $numero,
            tipo: 'boleto',
            emitidaEm: new \DateTimeImmutable(),
            linhaDigitavel: $linhaBanco ?: null,
            codigoBarras: $codigoBanco ?: null,
            nossoNumero: $numero,
            payloadGateway: array_merge($data, array_filter([
                'gateway_key'     => $this->key(),
                'boleto_pdf_path' => $this->pdfPath,
                'boleto_pdf_erro' => $this->pdfErro,
            ])),
        );
    }

    /** Baixa (cancelamento) do boleto registrado: POST /boletos/{id}/baixar. */
    public function cancelar(object $cobranca, object $cred, string $motivo): void
    {
        $this->assertCredential($cred);
        $id = (string) ($cobranca->gateway_external_id ?? '');
        if ($id === '') {
            throw new InvalidPayerException('Cobranca sem gateway_external_id pra baixar no BB.');
        }

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->post($this->path($cred, '/boletos/' . rawurlencode($id) . '/baixar'), [
                'numeroConvenio' => $this->convenio($cred),
            ]));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "BB API recusou a baixa ({$response->status()}): " . substr($response->body(), 0, 300),
                $response->status(),
            );
        }
    }

    /** Situação do boleto: GET /boletos/{id}?numeroConvenio=. */
    public function consultar(object $cobranca, object $cred): CobrancaStatus
    {
        $this->assertCredential($cred);
        $id = (string) ($cobranca->gateway_external_id ?? '');
        if ($id === '') {
            throw new InvalidPayerException('Cobranca sem gateway_external_id pra consultar no BB.');
        }

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->get($this->path($cred, '/boletos/' . rawurlencode($id), ['numeroConvenio' => $this->convenio($cred)])));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "BB API falhou na consulta ({$response->status()}): " . substr($response->body(), 0, 300),
                $response->status(),
            );
        }

        $data = $response->json() ?? [];
        $status = self::SITUACOES[(int) ($data['codigoEstadoTituloCobranca'] ?? 0)] ?? 'pending';
        $paga = $status === 'paga';

        return new CobrancaStatus(
            status: $status,
            pagaEm: $paga ? $this->dataBB((string) ($data['dataRecebimentoTitulo'] ?? '')) : null,
            valorPagoCentavos: $paga && isset($data['valorPagoSacado'])
                ? (int) round((float) $data['valorPagoSacado'] * 100)
                : null,
            formaPagamento: $paga ? 'boleto' : null,
            payloadGateway: $data,
        );
    }

    /** Saúde = conseguir um token novo com a credencial. */
    public function healthCheck(object $cred): DriverHealth
    {
        $inicio = microtime(true);

        try {
            $this->assertCredential($cred);
            $this->token($cred, renovar: true);
            $ms = (int) round((microtime(true) - $inicio) * 1000);

            return new DriverHealth(ok: true, status: $ms > 3000 ? 'degraded' : 'ok', latencyMs: $ms, checkedAt: new \DateTimeImmutable());
        } catch (\Throwable $e) {
            return new DriverHealth(
                ok: false,
                status: 'down',
                latencyMs: (int) round((microtime(true) - $inicio) * 1000),
                checkedAt: new \DateTimeImmutable(),
                errorMessage: substr($e->getMessage(), 0, 200),
            );
        }
    }

    public function processWebhook(array $payload, object $cred): ?object
    {
        throw new DriverNotSupportedException(
            'BB API: a baixa vem da consulta do boleto ou do arquivo de retorno CNAB 240 (bb_cnab). Webhook do BB não está ligado.'
        );
    }

    // ─── helpers ─────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function payloadRegistro(EmitirCobrancaInput $input, array $config, string $numeroTitulo): array
    {
        $vencimento = Carbon::instance($input->vencimento);
        $documento = preg_replace('/\D/', '', (string) ($input->meta['payer_cpf_cnpj'] ?? ''));

        $payload = [
            'numeroConvenio'                       => (int) preg_replace('/\D/', '', (string) $config['convenio']),
            'numeroCarteira'                       => (int) preg_replace('/\D/', '', (string) $config['carteira']),
            'numeroVariacaoCarteira'               => (int) preg_replace('/\D/', '', (string) $config['variacao_carteira']),
            'codigoModalidade'                     => 1,
            'dataEmissao'                          => Carbon::now()->format('d.m.Y'),
            'dataVencimento'                       => $vencimento->format('d.m.Y'),
            'valorOriginal'                        => round($input->valorCentavos / 100, 2),
            'valorAbatimento'                      => 0,
            'quantidadeDiasProtesto'               => 0,
            'codigoAceite'                         => 'N',
            'codigoTipoTitulo'                     => 2,
            'descricaoTipoTitulo'                  => 'DM',
            'indicadorPermissaoRecebimentoParcial' => 'N',
            'numeroTituloBeneficiario'             => substr(preg_replace('/[^A-Z0-9]/', '', strtoupper($input->idempotencyKey)), 0, 15),
            'campoUtilizacaoBeneficiario'          => substr(preg_replace('/[^A-Z0-9 ]/', '', strtoupper($input->idempotencyKey)), 0, 30),
            'numeroTituloCliente'                  => $numeroTitulo,
            'mensagemBloquetoOcorrencia'           => mb_strtoupper(mb_substr(trim($input->descricao), 0, 30)),
            'pagador' => [
                'tipoInscricao'   => strlen($documento) === 11 ? 1 : 2,
                'numeroInscricao' => $documento,
                'nome'            => (string) ($input->meta['payer_name'] ?? 'Pagador'),
                'endereco'        => (string) ($input->meta['payer_address'] ?? 'Não informado'),
                'cep'             => (int) preg_replace('/\D/', '', (string) ($input->meta['payer_cep'] ?? '0')),
                'cidade'          => (string) ($input->meta['payer_city'] ?? ''),
                'bairro'          => (string) ($input->meta['payer_district'] ?? ''),
                'uf'              => (string) ($input->meta['payer_uf'] ?? ''),
            ],
            'indicadorPix' => ! empty($config['indicador_pix']) ? 'S' : 'N',
        ];

        // Desconto de pontualidade (P-086): tipo 1 = valor fixo até a data informada.
        $descontoCentavos = (int) ($input->desconto['valor_centavos'] ?? 0);
        if ($descontoCentavos > 0) {
            $limite = ! empty($input->desconto['data_limite'])
                ? Carbon::parse((string) $input->desconto['data_limite'])
                : $vencimento;
            $payload['desconto'] = [
                'tipo'          => 1,
                'dataExpiracao' => $limite->format('d.m.Y'),
                'valor'         => round($descontoCentavos / 100, 2),
            ];
        }

        // Juros da carteira: tipo 2 = taxa mensal (%).
        $jurosPct = round((float) ($input->juros['percentual'] ?? 0), 2);
        if ($jurosPct > 0) {
            $payload['jurosMora'] = ['tipo' => 2, 'porcentagem' => $jurosPct];
        }

        // Multa da carteira: tipo 2 = percentual, a partir do dia seguinte ao vencimento.
        $multaPct = round((float) ($input->multa['percentual'] ?? 0), 2);
        if ($multaPct > 0) {
            $payload['multa'] = [
                'tipo'        => 2,
                'data'        => $vencimento->copy()->addDay()->format('d.m.Y'),
                'porcentagem' => $multaPct,
            ];
        }

        return $payload;
    }

    private function gravarPdf(AbstractBoleto $boleto, EmitirCobrancaInput $input, object $cred, string $codigoBanco): void
    {
        $this->pdfPath = null;
        $this->pdfErro = null;

        try {
            $codigoLib = (string) $boleto->getCodigoBarras();
            if ($codigoBanco !== '' && $codigoLib !== $codigoBanco) {
                $this->pdfErro = 'código de barras do banco diferente do calculado; PDF não gerado';

                return;
            }

            $path = sprintf(
                'cnab-boletos/biz-%d/cred-%d/%s.pdf',
                (int) $cred->business_id,
                (int) $cred->id,
                substr(preg_replace('/[^a-z0-9_-]/i', '-', $input->idempotencyKey), 0, 60)
            );
            Storage::disk($this->remessaDisk())->put($path, $boleto->renderPDF());
            $this->pdfPath = $path;
        } catch (\Throwable $e) {
            $this->pdfErro = substr($e->getMessage(), 0, 200);
        }
    }

    private function convenio(object $cred): int
    {
        return (int) preg_replace('/\D/', '', (string) (($cred->config_json ?? [])['convenio'] ?? ''));
    }

    private function producao(object $cred): bool
    {
        return $cred->ambiente !== 'sandbox';
    }

    /** Caminho com a app key na query, como o BB exige em toda chamada. */
    private function path(object $cred, string $caminho, array $query = []): string
    {
        $query = array_merge(['gw-dev-app-key' => (string) (($cred->config_json ?? [])['app_key'] ?? '')], $query);

        return $caminho . '?' . http_build_query($query);
    }

    private function client(object $cred): PendingRequest
    {
        return HttpClientFactory::make(
            baseUrl: $this->producao($cred) ? self::API_BASE_PRODUCAO : self::API_BASE_HOMOLOGACAO,
            timeoutSec: 30,
        )
            ->withToken($this->token($cred))
            ->withHeaders(['Accept' => 'application/json', 'Content-Type' => 'application/json']);
    }

    /**
     * Token OAuth2 client_credentials, em cache por empresa + ambiente + client_id
     * (multi-tenant Tier 0: uma empresa nunca lê o token de outra).
     */
    private function token(object $cred, bool $renovar = false): string
    {
        $config = $cred->config_json ?? [];
        $hash = substr(hash('sha256', (string) ($config['client_id'] ?? '')), 0, 12);
        $chave = "bb_api:token:{$cred->business_id}:{$cred->ambiente}:{$hash}";

        if ($renovar) {
            Cache::forget($chave);
        }

        $emCache = Cache::get($chave);
        if (is_string($emCache) && $emCache !== '') {
            return $emCache;
        }

        $response = Http::asForm()
            ->withBasicAuth((string) ($config['client_id'] ?? ''), (string) ($config['client_secret'] ?? ''))
            ->acceptJson()
            ->timeout(15)
            ->post($this->producao($cred) ? self::OAUTH_PRODUCAO : self::OAUTH_HOMOLOGACAO, [
                'grant_type' => 'client_credentials',
                'scope'      => self::ESCOPO,
            ]);

        $token = (string) $response->json('access_token', '');
        if (! $response->successful() || $token === '') {
            throw new CredentialMisconfiguredException(
                "BB OAuth falhou ({$response->status()}): " . substr($response->body(), 0, 200)
            );
        }

        // Validade que o banco informa, com um minuto de folga (mínimo de um minuto).
        $validade = max(60, (int) $response->json('expires_in', 600) - 60);
        Cache::put($chave, $token, now()->addSeconds($validade));

        return $token;
    }

    private function dataBB(string $data): ?\DateTimeImmutable
    {
        $data = trim($data);
        if ($data === '') {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!d.m.Y', $data);

        return $d === false ? null : $d;
    }
}
