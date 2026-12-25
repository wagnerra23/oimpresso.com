<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Drivers;

use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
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

/**
 * Driver Banco Inter — API Cobrança v3 (OAuth2 + mTLS em prod).
 *
 * Onda 4a — ADR 0170. Implementa subset funcional do PaymentDriverContract:
 *   ✓ key, supports
 *   ✓ emitirBoleto (POST /cobranca/v3/cobrancas)
 *   ✓ cancelar (POST /cobranca/v3/cobrancas/{codigoSolicitacao}/cancelar)
 *   ✓ consultar (GET /cobranca/v3/cobrancas/{codigoSolicitacao})
 *   ✓ healthCheck (POST /oauth/v2/token)
 *   ✓ processWebhook (parse payload + map pra Cobranca)
 *
 * NÃO suportado nesta onda:
 *   ✗ emitirPix / emitirPixAutomatico (Onda 4b — Inter PIX cob)
 *   ✗ cobrarCartao (Inter não suporta — DriverNotSupportedException sempre)
 *   ✗ refund (Onda 4c — Inter parcial)
 *
 * Em prod, mTLS é configurado via cert path em $cred->config_json
 * ('certificado_crt', 'certificado_key'). Em test (Http::fake) bypass.
 */
class InterDriver implements LocalizaBoletoDriver, PaymentDriverContract
{
    private const API_BASE_PRODUCTION = 'https://cdpj.partners.bancointer.com.br';
    private const API_BASE_SANDBOX = 'https://cdpj-sandbox.partners.uatinter.co';

    /** Quanto a emissão espera o banco gerar a linha digitável e o Pix (3 × 1,5 s). */
    private const ESPERA_BOLETO_TENTATIVAS = 3;
    private const ESPERA_BOLETO_MS = 1500;

    public function key(): string
    {
        return 'inter';
    }

    public function supports(string $tipo): bool
    {
        return in_array($tipo, ['boleto', 'pix_cob', 'pix_cobv'], true);
    }

    public function emitirBoleto(EmitirCobrancaInput $input, object $cred): CobrancaEmitidaResult
    {
        $this->assertCredential($cred);
        $config = $this->config($cred);

        $payload = $this->buildEmitirBoletoPayload($input, $config);

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->post('/cobranca/v3/cobrancas', $payload));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Inter API falhou ({$response->status()}): " . substr($response->body(), 0, 200),
                $response->status(),
                motivo: self::motivoDaRecusa((array) $response->json()),
            );
        }

        $data = $response->json() ?? [];
        $codigo = (string) ($data['codigoSolicitacao'] ?? '');
        $externalId = $codigo !== '' ? $codigo : (string) ($data['nossoNumero'] ?? '');

        if ($externalId === '') {
            throw new InvalidPayerException('Inter API retornou sem nossoNumero — payload incompleto');
        }

        // A v3 é assíncrona: o POST devolve só `codigoSolicitacao`; linha, código de barras, nosso
        // número e Pix nascem depois e vêm do GET da cobrança.
        $boleto = self::dadosDoBoleto($data);
        if ($codigo !== '' && $boleto['linha_digitavel'] === null) {
            $detalhe = $this->esperarBoleto($codigo, $cred);
            $data = array_merge($data, $detalhe);
            $boleto = self::dadosDoBoleto($data);
        }

        return new CobrancaEmitidaResult(
            cobrancaId: 0, // será setado pelo PaymentGatewayService após persistência
            gatewayExternalId: $externalId,
            tipo: 'boleto',
            emitidaEm: new \DateTimeImmutable(),
            linhaDigitavel: $boleto['linha_digitavel'],
            codigoBarras: $boleto['codigo_barras'],
            pixEmv: $boleto['pix_emv'],
            // Sem fallback para o código: ele tem 36 posições e `cobrancas.nosso_numero`, 30.
            nossoNumero: $boleto['nosso_numero'],
            payloadGateway: $data,
        );
    }

    /**
     * O que o Inter reclamou: campo e razão de cada violação, ou o detalhe. O `valor` recusado fica de
     * fora de propósito (é CPF, nome ou endereço do pagador).
     *
     * @param  array<mixed>  $erro
     */
    private static function motivoDaRecusa(array $erro): ?string
    {
        $partes = [];
        foreach (is_array($erro['violacoes'] ?? null) ? $erro['violacoes'] : [] as $v) {
            $partes[] = trim(implode(': ', array_filter([$v['propriedade'] ?? null, $v['razao'] ?? null], 'is_string')));
        }
        $texto = implode('; ', array_filter($partes)) ?: ($erro['detail'] ?? $erro['title'] ?? null);

        return is_string($texto) && $texto !== '' ? mb_substr($texto, 0, 200) : null;
    }

    /**
     * Dados de pagar da cobrança v3, do detalhe (`boleto`/`pix`) ou da raiz. Campo ausente = null.
     *
     * @param  array<string, mixed>  $data
     * @return array{linha_digitavel: ?string, codigo_barras: ?string, nosso_numero: ?string, pix_emv: ?string}
     */
    public static function dadosDoBoleto(array $data): array
    {
        $texto = static function (mixed $v): ?string {
            $v = is_scalar($v) ? trim((string) $v) : '';

            return $v === '' ? null : $v;
        };

        return [
            'linha_digitavel' => $texto($data['boleto']['linhaDigitavel'] ?? $data['linhaDigitavel'] ?? null),
            'codigo_barras' => $texto($data['boleto']['codigoBarras'] ?? $data['codigoBarras'] ?? null),
            'nosso_numero' => $texto($data['boleto']['nossoNumero'] ?? $data['nossoNumero'] ?? null),
            'pix_emv' => $texto($data['pix']['pixCopiaECola'] ?? $data['pixCopiaECola'] ?? null),
        ];
    }

    /**
     * Espera curta pelo boleto recém-pedido. NUNCA lança: o boleto já existe no banco, e um erro aqui
     * faria a emissão parecer falha (e alguém emitir outro). O que não vier agora é completado por
     * `paymentgateway:inter-conferir-boletos`.
     *
     * @return array<string, mixed> detalhe da cobrança, ou [] se ainda não ficou pronto
     */
    private function esperarBoleto(string $codigo, PaymentGatewayCredential $cred): array
    {
        for ($tentativa = 1; $tentativa <= self::ESPERA_BOLETO_TENTATIVAS; $tentativa++) {
            Sleep::for(self::ESPERA_BOLETO_MS)->milliseconds();
            try {
                $detalhe = $this->consultar((object) ['gateway_external_id' => $codigo], $cred)->payloadGateway;
            } catch (\Throwable $e) {
                Log::warning('paymentgateway.inter.boleto.detalhe_indisponivel', [
                    'business_id' => $cred->business_id, 'erro' => substr($e->getMessage(), 0, 200),
                ]);

                return [];
            }
            if (self::dadosDoBoleto($detalhe)['linha_digitavel'] !== null) {
                return $detalhe;
            }
        }

        return [];
    }

    /**
     * Inter PIX cobrança via API Pix v2.
     *
     * Onda 4b: tipo 'cob' (imediata).
     * Onda 4c: tipo 'cobv' (com vencimento) via PUT /pix/v2/cobv/{txid}.
     *
     * Diferenças:
     *   - cob:  calendario.expiracao em segundos (TTL curto, ex 1h)
     *   - cobv: calendario.dataDeVencimento + validadeAposVencimento (dias)
     */
    public function emitirPix(EmitirCobrancaInput $input, object $cred, string $tipo): CobrancaEmitidaResult
    {
        if (! in_array($tipo, ['cob', 'cobv'], true)) {
            throw new DriverNotSupportedException(
                "Inter PIX suporta 'cob' ou 'cobv', recebido '{$tipo}'"
            );
        }
        $this->assertCredential($cred);

        $pixKey = $input->meta['pix_key'] ?? null;
        if ($pixKey === null) {
            throw new InvalidPayerException("Inter PIX {$tipo} exige meta.pix_key (chave PIX do beneficiário)");
        }

        $payload = [
            'devedor' => array_filter([
                'cpf'  => preg_replace('/\D/', '', $input->meta['payer_cpf_cnpj'] ?? '') ?: null,
                'nome' => $input->meta['payer_name'] ?? null,
            ]),
            'valor' => [
                'original' => number_format($input->valorCentavos / 100, 2, '.', ''),
            ],
            'chave'             => $pixKey,
            'solicitacaoPagador' => substr($input->descricao, 0, 140),
        ];

        if ($tipo === 'cob') {
            $payload['calendario'] = ['expiracao' => 3600]; // 1h padrão
        } else { // cobv
            $payload['calendario'] = [
                'dataDeVencimento'         => Carbon::instance($input->vencimento)->toDateString(),
                'validadeAposVencimento'   => $input->meta['validade_apos_vencimento'] ?? 30,
            ];
        }

        $endpoint = "/pix/v2/{$tipo}/{$input->idempotencyKey}";
        $response = HttpClientFactory::send(fn () => $this->client($cred)->put($endpoint, $payload));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Inter PIX {$tipo} falhou ({$response->status()}): " . substr($response->body(), 0, 200)
            );
        }

        $data = $response->json() ?? [];
        $txid = (string) ($data['txid'] ?? $input->idempotencyKey);
        $emv = (string) ($data['pixCopiaECola'] ?? '');

        if ($emv === '') {
            throw new InvalidPayerException("Inter PIX {$tipo} retornou sem pixCopiaECola");
        }

        return new CobrancaEmitidaResult(
            cobrancaId: 0,
            gatewayExternalId: $txid,
            tipo: $tipo === 'cob' ? 'pix_cob' : 'pix_cobv',
            emitidaEm: new \DateTimeImmutable(),
            pixEmv: $emv,
            payloadGateway: $data,
        );
    }

    public function emitirPixAutomatico(EmitirCobrancaInput $input, object $cred): CobrancaEmitidaResult
    {
        throw new DriverNotSupportedException(
            'Inter PIX Automático chega em Onda 4b. Use bcb_pix driver dedicado (Onda 4d).'
        );
    }

    public function cobrarCartao(EmitirCobrancaInput $input, object $cred, CardToken $token): CobrancaEmitidaResult
    {
        throw new DriverNotSupportedException('Inter não emite cartão. Use Asaas.');
    }

    public function cancelar(object $cobranca, object $cred, string $motivo): void
    {
        $this->assertCredential($cred);
        $nossoNumero = (string) ($cobranca->gateway_external_id ?? '');
        if ($nossoNumero === '') {
            throw new InvalidPayerException('Cobranca sem gateway_external_id pra cancelar no Inter');
        }

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->post("/cobranca/v3/cobrancas/{$nossoNumero}/cancelar", [
                'motivoCancelamento' => $this->mapMotivoCancelar($motivo),
            ]));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Inter cancelar falhou ({$response->status()}): " . substr($response->body(), 0, 200)
            );
        }
    }

    /**
     * Inter refund — Onda 4c.
     *
     * **PIX cob/cobv:** suportado via POST /pix/v2/cob/{txid}/devolucao/{idDev}
     * (BCB padrão Pix devolução). Valor opcional pra refund parcial.
     *
     * **Boleto:** NÃO suportado via API Inter — banco exige estorno via PIX
     * recebimento (TED reverso operado pelo operador da conta). Throw
     * DriverNotSupportedException com mensagem clara.
     *
     * O tipo é inferido pelo cobranca->tipo (preenchido pelo Service quando
     * criou a Cobranca). Se ausente, throw.
     */
    public function refund(object $cobranca, object $cred, ?int $valorCentavos, string $motivo): void
    {
        $this->assertCredential($cred);
        $tipo = (string) ($cobranca->tipo ?? '');
        $extId = (string) ($cobranca->gateway_external_id ?? '');

        if ($extId === '') {
            throw new InvalidPayerException('Cobranca sem gateway_external_id pra refund no Inter');
        }

        if (! in_array($tipo, ['pix_cob', 'pix_cobv'], true)) {
            throw new DriverNotSupportedException(
                "Inter refund só funciona pra PIX (cob/cobv). Tipo recebido '{$tipo}'. " .
                'Refund de boleto Inter precisa ser feito manualmente via PIX recebimento ' .
                '(TED reverso operado pelo titular da conta).'
            );
        }

        // Sem valor informado a devolução é do que o cliente pagou. O banco não aceita 0,00, e ele não é "tudo".
        $valorCentavos ??= (int) ($cobranca->valor_pago_centavos ?? $cobranca->valor_centavos ?? 0);
        if ($valorCentavos <= 0) {
            throw new InvalidPayerException('Cobrança sem valor pago conhecido: informe quanto devolver no Inter');
        }

        $idDevolucao = (string) ($cobranca->refund_idempotency_key ?? 'devolucao-' . substr(md5($extId . microtime()), 0, 20));

        $payload = ['valor' => number_format($valorCentavos / 100, 2, '.', '')];
        if ($motivo !== '') {
            $payload['descricao'] = substr($motivo, 0, 140);
        }

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->put("/pix/v2/cob/{$extId}/devolucao/{$idDevolucao}", $payload));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Inter PIX devolução falhou ({$response->status()}): " . substr($response->body(), 0, 200)
            );
        }
    }

    public function consultar(object $cobranca, object $cred): CobrancaStatus
    {
        // O txid do Pix não existe na API de boleto: perguntar lá responde sempre "não encontrada".
        if (in_array((string) ($cobranca->tipo ?? ''), ['pix_cob', 'pix_cobv'], true)) {
            return $this->consultarPixCob($cobranca, $cred);
        }

        $this->assertCredential($cred);
        $nossoNumero = (string) ($cobranca->gateway_external_id ?? '');
        if ($nossoNumero === '') {
            throw new InvalidPayerException('Cobranca sem gateway_external_id pra consultar no Inter');
        }

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->get("/cobranca/v3/cobrancas/{$nossoNumero}"));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Inter consultar falhou ({$response->status()}): " . substr($response->body(), 0, 200)
            );
        }

        $data = $response->json() ?? [];
        $situacao = (string) ($data['cobranca']['situacao'] ?? $data['situacao'] ?? 'PENDING');
        $status = $this->mapSituacao($situacao);
        // A v3 responde `valorTotalRecebido`/`dataSituacao`; os outros nomes são os que este driver lia
        // antes. `dataSituacao` existe em qualquer situação: só é data de pagamento se está paga.
        $recebido = $data['cobranca']['valorTotalRecebido'] ?? $data['cobranca']['valorTotalRecebimento'] ?? null;
        $dataSituacao = (string) ($data['cobranca']['dataSituacao'] ?? $data['cobranca']['dataHoraSituacao'] ?? '');
        $valorPago = $status === 'paga' && is_numeric($recebido) && (float) $recebido > 0
            ? (int) round((float) $recebido * 100)
            : null;
        $pagaEm = $status === 'paga' && $dataSituacao !== '' ? new \DateTimeImmutable($dataSituacao) : null;

        return new CobrancaStatus(
            status: $status,
            pagaEm: $pagaEm,
            valorPagoCentavos: $valorPago,
            formaPagamento: $status === 'paga' ? 'boleto' : null,
            payloadGateway: $data,
        );
    }

    /**
     * Consulta status de uma cobrança PIX (cob/cobv) via API Pix v2.
     *
     * Usado pelo polling de reconciliação (`InterReconcilePixCommand`) — o
     * fallback de quando o webhook não chegou (ou nem foi cadastrado no Inter).
     *
     *   - pix_cob  → GET /pix/v2/cob/{txid}
     *   - pix_cobv → GET /pix/v2/cobv/{txid}
     *
     * Resposta BCB Pix tem `status` (ATIVA/CONCLUIDA/REMOVIDA_*) + array `pix[]`
     * com os recebimentos (valor + horário). Quando CONCLUIDA, soma os valores
     * recebidos e pega o horário do primeiro PIX como data de pagamento.
     *
     * NOTA: difere de `consultar()` (que usa a API Cobrança v3 de boleto —
     * /cobranca/v3/cobrancas/{nossoNumero}). PIX e boleto têm APIs distintas.
     */
    public function consultarPixCob(object $cobranca, object $cred): CobrancaStatus
    {
        $this->assertCredential($cred);
        $txid = (string) ($cobranca->gateway_external_id ?? '');
        if ($txid === '') {
            throw new InvalidPayerException('Cobranca sem gateway_external_id (txid) pra consultar PIX no Inter');
        }

        $tipo = (string) ($cobranca->tipo ?? 'pix_cob');
        $path = $tipo === 'pix_cobv' ? "/pix/v2/cobv/{$txid}" : "/pix/v2/cob/{$txid}";

        $response = HttpClientFactory::send(fn () => $this->client($cred)->get($path));

        if ($response->failed()) {
            throw new GatewayUnavailableException(
                "Inter consultar PIX falhou ({$response->status()}): " . substr($response->body(), 0, 200)
            );
        }

        $data = $response->json() ?? [];
        $situacao = (string) ($data['status'] ?? 'ATIVA');

        $valorPago = null;
        $pagaEm = null;
        $pixList = $data['pix'] ?? [];
        if (is_array($pixList) && $pixList !== []) {
            $somaCentavos = 0;
            foreach ($pixList as $pix) {
                $somaCentavos += (int) round(((float) ($pix['valor'] ?? 0)) * 100);
            }
            $valorPago = $somaCentavos > 0 ? $somaCentavos : null;

            $horario = $pixList[0]['horario'] ?? null;
            $pagaEm = $horario ? new \DateTimeImmutable((string) $horario) : null;
        }

        return new CobrancaStatus(
            status: $this->mapPixStatus($situacao),
            pagaEm: $pagaEm,
            valorPagoCentavos: $valorPago,
            formaPagamento: $valorPago !== null ? 'pix' : null,
            payloadGateway: $data,
        );
    }

    /**
     * Lista cobranças (boletos) RECEBIDAS num período — GET /cobranca/v3/cobrancas
     * (paginado, filtrarDataPor=PAGAMENTO). Usado pelo import de recebimentos
     * pro Financeiro (US-PG-008): puxa os boletos pagos no Inter mesmo quando
     * foram emitidos por fora (sistema legado WR).
     *
     * Escopo OAuth: boleto-cobranca.read (que o app WR2 já tem).
     *
     * @return array<int, array<string, mixed>> itens brutos da API (cada um com
     *         `cobranca` {codigoSolicitacao, seuNumero, situacao, valorNominal,
     *         dataSituacao, pagador} + `boleto` {nossoNumero} + `pix`)
     */
    public function listarCobrancasPagas(object $cred, \DateTimeImmutable $ini, \DateTimeImmutable $fim): array
    {
        return $this->listar($cred, $ini, $fim, ['filtrarDataPor' => 'PAGAMENTO', 'situacao' => 'RECEBIDO'])['itens'];
    }

    /**
     * Procura no Inter o boleto de uma emissão que ficou sem resposta. Lista os que vencem perto da data
     * (o banco pode empurrar para o dia útil) e compara aqui: `seuNumero` (que é a nossa chave cortada em
     * 15) e CPF/CNPJ do pagador. O valor volta junto, para quem chama desconfiar do que não bate.
     *
     * "Não está lá" só vale com a lista inteira na mão: se o que veio não soma o `totalElementos` do banco
     * (página repetida, resposta sem o total), lança. Emitir outro com dúvida é boleto em dobro.
     */
    public function localizarBoleto(Cobranca $cobranca, object $cred): array
    {
        $dia = \DateTimeImmutable::createFromInterface($cobranca->getAttribute('vencimento'));
        ['itens' => $itens, 'total' => $total] = $this->listar($cred, $dia->modify('-3 days'), $dia->modify('+5 days'), ['filtrarDataPor' => 'VENCIMENTO']);

        $porCodigo = [];
        foreach ($itens as $item) {
            $codigo = (string) (($item['cobranca'] ?? $item)['codigoSolicitacao'] ?? '');
            if ($codigo !== '') {
                $porCodigo[$codigo] = $item;
            }
        }
        if ($total === null || count($porCodigo) !== $total) {
            throw new GatewayUnavailableException('Inter devolveu a lista de cobranças incompleta');
        }

        $seuNumero = self::seuNumero((string) $cobranca->getAttribute('idempotency_key'));
        $documento = (string) preg_replace('/\D/', '', (string) $cobranca->getAttribute('payer_cpf_cnpj'));
        $achados = [];
        foreach ($porCodigo as $codigo => $item) {
            $c = $item['cobranca'] ?? $item;
            $doPagador = (string) preg_replace('/\D/', '', (string) ($c['pagador']['cpfCnpj'] ?? ''));
            if ((string) ($c['seuNumero'] ?? '') !== $seuNumero
                || ($documento !== '' && $doPagador !== '' && ltrim($doPagador, '0') !== ltrim($documento, '0'))) {
                continue;
            }
            $achados[] = [
                'codigo' => (string) $codigo,
                'status' => $this->mapSituacao((string) ($c['situacao'] ?? '')),
                'valor_centavos' => (int) round((float) ($c['valorNominal'] ?? 0) * 100),
                'dados' => self::dadosDoBoleto($item),
                'payload' => $item,
            ];
        }

        return $achados;
    }

    /**
     * GET /cobranca/v3/cobrancas de um período, página a página.
     *
     * @param  array<string, string>  $filtros
     * @return array{itens: list<array<string, mixed>>, total: ?int} `total` = o que o banco diz ter
     */
    private function listar(object $cred, \DateTimeImmutable $ini, \DateTimeImmutable $fim, array $filtros): array
    {
        $this->assertCredential($cred);

        $out = [];
        $pagina = 0;
        $total = null;
        $maxPaginas = 50; // teto defensivo

        do {
            $query = http_build_query([
                'dataInicial'    => $ini->format('Y-m-d'),
                'dataFinal'      => $fim->format('Y-m-d'),
                'itensPorPagina' => 100,
                'paginaAtual'    => $pagina,
            ] + $filtros);

            $response = HttpClientFactory::send(fn () => $this->client($cred)->get("/cobranca/v3/cobrancas?{$query}"));

            if ($response->failed()) {
                throw new GatewayUnavailableException(
                    "Inter listar cobranças falhou ({$response->status()}): " . substr($response->body(), 0, 200)
                );
            }

            $data = $response->json() ?? [];
            $itens = $data['cobrancas'] ?? $data['content'] ?? [];
            if (is_array($itens)) {
                foreach ($itens as $item) {
                    $out[] = $item;
                }
            }

            $total = is_numeric($data['totalElementos'] ?? null) ? (int) $data['totalElementos'] : null;
            $totalPaginas = (int) ($data['totalPaginas'] ?? 1);
            $pagina++;
        } while ($pagina < $totalPaginas && $pagina < $maxPaginas);

        return ['itens' => $out, 'total' => $total];
    }

    public function healthCheck(object $cred): DriverHealth
    {
        $this->assertCredential($cred);
        $config = $this->config($cred);
        $start = microtime(true);

        try {
            $response = Http::asForm()
                ->withOptions($this->mtlsOptions($cred))
                ->timeout(10)
                ->post($this->baseUrl($cred) . '/oauth/v2/token', [
                    'client_id'     => $config['client_id'] ?? '',
                    'client_secret' => $this->maybeDecrypt((string) ($config['client_secret'] ?? '')),
                    'scope'         => 'boleto-cobranca.read boleto-cobranca.write',
                    'grant_type'    => 'client_credentials',
                ]);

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
                errorMessage: "OAuth failed ({$response->status()}): " . substr($response->body(), 0, 120),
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
        // Onda 3 já persistiu o webhook em gateway_webhook_events.
        // Onda 4a apenas mapeia payload pro shape de Cobranca esperado
        // pelo dispatcher de eventos (Onda 4d-final).
        // A v3 avisa com uma LISTA de cobranças e identifica pelo `codigoSolicitacao`, que é o que a
        // emissão grava; o nosso número fica para o que foi gravado antes dela.
        $payload = array_is_list($payload) && is_array($payload[0] ?? null) ? $payload[0] : $payload;
        $nossoNumero = (string) ($payload['codigoSolicitacao'] ?? $payload['cobranca']['codigoSolicitacao']
            ?? $payload['nossoNumero'] ?? $payload['cobranca']['nossoNumero'] ?? '');
        if ($nossoNumero === '') {
            return null;
        }

        return (object) [
            'gateway_external_id' => $nossoNumero,
            'nosso_numero'        => (string) ($payload['nossoNumero'] ?? $payload['cobranca']['nossoNumero'] ?? ''),
            'gateway_key'         => $this->key(),
            'raw_payload'         => $payload,
        ];
    }

    /**
     * Registra a URL pública do webhook de cobrança no Inter via API.
     *
     * Inter v3 não expõe esse cadastro no portal — só PUT /cobranca/v3/cobrancas/webhook
     * com body {webhookUrl: "..."}. Sem isso, o Inter não notifica /paymentgateway/webhooks/inter/{businessId}.
     *
     * Idempotente — chamar de novo sobrescreve a URL anterior.
     */
    public function registerWebhook(object $cred, string $url): bool
    {
        $this->assertCredential($cred);

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->put('/cobranca/v3/cobrancas/webhook', ['webhookUrl' => $url]));

        return $response->successful();
    }

    /**
     * Consulta a URL atualmente registrada (pra healthcheck / UI).
     * Retorna null se Inter responder erro ou ainda não tiver webhook registrado.
     */
    public function consultarWebhook(object $cred): ?string
    {
        $this->assertCredential($cred);

        $response = HttpClientFactory::send(fn () => $this->client($cred)
            ->get('/cobranca/v3/cobrancas/webhook'));

        if (! $response->successful()) {
            return null;
        }

        return (string) ($response->json('webhookUrl') ?? '') ?: null;
    }

    // ─── helpers ─────────────────────────────────────────────────────────

    private function assertCredential(object $cred): void
    {
        if (! $cred instanceof PaymentGatewayCredential) {
            throw new CredentialMisconfiguredException(
                'Credential precisa ser PaymentGatewayCredential, recebeu: ' . get_class($cred)
            );
        }
        if ($cred->gateway_key !== 'inter') {
            throw new CredentialMisconfiguredException(
                "Credential gateway_key='{$cred->gateway_key}' não bate com driver Inter"
            );
        }
        if (empty($cred->config_json['client_id']) || empty($cred->config_json['client_secret'])) {
            throw new CredentialMisconfiguredException(
                'Inter credential precisa client_id + client_secret em config_json'
            );
        }
    }

    private function config(PaymentGatewayCredential $cred): array
    {
        return $cred->config_json ?? [];
    }

    private function baseUrl(PaymentGatewayCredential $cred): string
    {
        return $cred->ambiente === 'sandbox'
            ? self::API_BASE_SANDBOX
            : self::API_BASE_PRODUCTION;
    }

    /**
     * Cliente principal — com retry + 429 handler via HttpClientFactory
     * (Auditoria 2026-05-23 Onda 4e gap #1+#2). mTLS preservado via withOptions.
     */
    private function client(PaymentGatewayCredential $cred): PendingRequest
    {
        return HttpClientFactory::make(
            baseUrl: $this->baseUrl($cred),
            timeoutSec: 30,
        )
            ->withToken($this->getAccessToken($cred))
            ->withOptions($this->mtlsOptions($cred));
    }

    /**
     * Arquivos de certificado temporários materializados a partir de base64
     * inline. Keyed por hash do PEM (reuso entre chamadas). Limpos em __destruct.
     *
     * @var array<string, string>
     */
    private array $tempCertFiles = [];

    /**
     * mTLS — suporta DUAS formas de armazenar o certificado:
     *
     *   1. **Caminho de arquivo** (`certificado_crt` / `certificado_key`) — só vale
     *      se o arquivo estiver na pasta DESTA credencial no disco privado
     *      (`payment-gateway/{business_id}/{credencial}/`, onde a tela grava o upload).
     *      Caminho fora dela é recusado: o valor vem de `config_json`, que o
     *      formulário alimenta, e apontaria para o cert de outra empresa ou para
     *      qualquer arquivo do servidor (auditoria PaymentGateway 2026-11-19, A5).
     *   2. **Base64 inline** (`certificado_crt_b64` / `certificado_key_b64`) —
     *      formato que o antigo `scripts/inter-credentials/install-biz.py` (removido em
     *      2026-11-24) gravava em `rb_boleto_credentials` e que foi copiado pra cá. Pode vir Crypt-encriptado
     *      por-campo (a key vem). Materializa em arquivo temp na hora da chamada.
     *
     * Em test (Http::fake) o mTLS é bypass — os arquivos só importam pro Guzzle real.
     */
    private function mtlsOptions(PaymentGatewayCredential $cred): array
    {
        $config = $this->config($cred);
        $dir = $this->certDir($cred);
        $opts = [];

        $crt = $this->resolveCertFile($config['certificado_crt'] ?? null, $config['certificado_crt_b64'] ?? null, $dir);
        if ($crt !== null) {
            $opts['cert'] = $crt;
        }

        $key = $this->resolveCertFile($config['certificado_key'] ?? null, $config['certificado_key_b64'] ?? null, $dir);
        if ($key !== null) {
            $opts['ssl_key'] = $key;
        }

        return $opts;
    }

    /**
     * Pasta onde a tela grava o certificado desta credencial (mesmo caminho de
     * PaymentGatewaysController::storeCertFiles). Null se ainda não existe.
     */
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

    /**
     * Resolve um arquivo de cert utilizável: caminho existente dentro da pasta da
     * credencial OU materializa o PEM a partir do base64 inline (cacheado por
     * hash do conteúdo). Caminho existente fora da pasta lança exceção.
     */
    private function resolveCertFile(?string $path, ?string $b64, ?string $allowedDir): ?string
    {
        if (! empty($path) && is_file($path)) {
            $real = realpath($path);
            if ($real === false || $allowedDir === null
                || ! str_starts_with($real, $allowedDir . DIRECTORY_SEPARATOR)) {
                throw new CredentialMisconfiguredException(
                    'Certificado mTLS do Inter fora da pasta desta credencial. Envie o certificado de novo pela tela de gateways.'
                );
            }

            return $real;
        }
        if (empty($b64)) {
            return null;
        }

        $pem = $this->decodePem((string) $b64);
        if ($pem === null) {
            return null;
        }

        $hash = md5($pem);
        if (isset($this->tempCertFiles[$hash]) && is_file($this->tempCertFiles[$hash])) {
            return $this->tempCertFiles[$hash];
        }

        $file = tempnam(sys_get_temp_dir(), 'inter_cert_');
        file_put_contents($file, $pem);
        @chmod($file, 0600);

        return $this->tempCertFiles[$hash] = $file;
    }

    /**
     * Normaliza um valor de cert que pode ser: PEM cru, base64(PEM), ou
     * Crypt::encryptString(base64(PEM) | PEM). Retorna o PEM cru ou null.
     */
    private function decodePem(string $value): ?string
    {
        $v = $this->maybeDecrypt($value);
        if (str_contains($v, '-----BEGIN')) {
            return $v;
        }
        $decoded = base64_decode($v, true);
        if ($decoded !== false && str_contains($decoded, '-----BEGIN')) {
            return $decoded;
        }

        return null;
    }

    /**
     * Tenta Crypt::decryptString (campo cifrado por-campo pelo install-biz.py);
     * se não for payload Laravel-encriptado, devolve o valor original (já plano).
     */
    private function maybeDecrypt(string $value): string
    {
        if ($value === '') {
            return $value;
        }
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return $value;
        }
    }

    public function __destruct()
    {
        foreach ($this->tempCertFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * Token cache simples in-memory per credential (Onda 4 — não persiste em DB).
     * Em prod, usar Redis cache com TTL = expires_in.
     */
    private array $tokenCache = [];

    private function getAccessToken(PaymentGatewayCredential $cred): string
    {
        $key = $cred->id . ':' . $cred->ambiente;

        if (isset($this->tokenCache[$key])) {
            return $this->tokenCache[$key];
        }

        $config = $this->config($cred);
        $response = Http::asForm()
            ->withOptions($this->mtlsOptions($cred))
            ->timeout(10)
            ->post($this->baseUrl($cred) . '/oauth/v2/token', [
                'client_id'     => $config['client_id'] ?? '',
                'client_secret' => $this->maybeDecrypt((string) ($config['client_secret'] ?? '')),
                'scope'         => 'boleto-cobranca.read boleto-cobranca.write',
                'grant_type'    => 'client_credentials',
            ]);

        if (! $response->successful() || empty($response->json('access_token'))) {
            throw new CredentialMisconfiguredException(
                "Inter OAuth falhou ({$response->status()}): " . substr($response->body(), 0, 200)
            );
        }

        return $this->tokenCache[$key] = (string) $response->json('access_token');
    }

    private function buildEmitirBoletoPayload(EmitirCobrancaInput $input, array $config): array
    {
        $valorReais = number_format($input->valorCentavos / 100, 2, '.', '');

        $payload = [
            'seuNumero'           => self::seuNumero($input->idempotencyKey),
            'valorNominal'        => (float) $valorReais,
            'dataVencimento'      => Carbon::instance($input->vencimento)->toDateString(),
            'numDiasAgenda'       => $input->meta['dias_baixa'] ?? 30,
            'pagador' => array_filter([
                'cpfCnpj'     => preg_replace('/\D/', '', $input->meta['payer_cpf_cnpj'] ?? ''),
                'tipoPessoa'  => $this->detectTipoPessoa($input->meta['payer_cpf_cnpj'] ?? ''),
                'nome'        => $input->meta['payer_name'] ?? 'Pagador',
                'endereco'    => $input->meta['payer_address'] ?? 'Não informado',
                'cidade'      => $input->meta['payer_city'] ?? 'São Paulo',
                'uf'          => $input->meta['payer_uf'] ?? 'SP',
                'cep'         => preg_replace('/\D/', '', $input->meta['payer_cep'] ?? '00000000'),
                'email'       => $input->meta['payer_email'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'mensagem' => [
                'linha1' => substr($input->descricao, 0, 80),
                'linha2' => $input->instrucoesPagador ?? 'Não receber após o vencimento',
            ],
        ];

        // P-086 — desconto de pontualidade: API v3 usa UM objeto `desconto` (changelog Inter
        // 18/05/2026). Valor fixo em reais, válido até `quantidadeDias` antes do vencimento;
        // 0 = até o próprio vencimento (BOLETOS.DIADESCONTO = 0 no Delphi).
        $descontoCentavos = (int) ($input->desconto['valor_centavos'] ?? 0);
        if ($descontoCentavos > 0) {
            $payload['desconto'] = [
                'codigo'         => 'VALORFIXODATAINFORMADA',
                'quantidadeDias' => 0,
                'valor'          => (float) number_format($descontoCentavos / 100, 2, '.', ''),
            ];
        }

        // Juros e multa da carteira (JurosMultaCarteira): taxa em % — mora ao mês, multa sobre o valor.
        // A partir do dia seguinte ao vencimento, regra do próprio Inter (v3 não leva data).
        $jurosPct = (float) ($input->juros['percentual'] ?? 0);
        if ($jurosPct > 0) {
            $payload['mora'] = ['codigo' => 'TAXAMENSAL', 'taxa' => round($jurosPct, 2)];
        }
        $multaPct = (float) ($input->multa['percentual'] ?? 0);
        if ($multaPct > 0) {
            $payload['multa'] = ['codigo' => 'PERCENTUAL', 'taxa' => round($multaPct, 2)];
        }

        return $payload;
    }

    /** O identificador do emissor no Inter tem no máximo 15 posições. */
    private static function seuNumero(string $idempotencyKey): string
    {
        return substr($idempotencyKey, 0, 15);
    }

    private function detectTipoPessoa(?string $cpfCnpj): string
    {
        $digits = preg_replace('/\D/', '', (string) $cpfCnpj);

        return strlen($digits ?? '') === 14 ? 'JURIDICA' : 'FISICA';
    }

    private function mapMotivoCancelar(string $motivo): string
    {
        // Inter aceita: ACERTOS, APEDIDODOCLIENTE, PAGODIRETOAOCLIENTE, SUBSTITUICAO
        return match (strtolower($motivo)) {
            'cliente_pediu', 'apedido', 'pedido_cliente' => 'APEDIDODOCLIENTE',
            'pago_direto', 'pago_fora'                    => 'PAGODIRETOAOCLIENTE',
            'substituicao', 'substituido'                 => 'SUBSTITUICAO',
            default                                       => 'ACERTOS',
        };
    }

    /**
     * Mapeia `status` da cobrança PIX v2 (cob/cobv) pro status interno.
     *
     * Valores BCB: ATIVA (aguardando) | CONCLUIDA (paga) |
     * REMOVIDA_PELO_USUARIO_RECEBEDOR | REMOVIDA_PELO_PSP (cancelada).
     */
    private function mapPixStatus(string $pixStatus): string
    {
        return match (strtoupper($pixStatus)) {
            'CONCLUIDA'                       => 'paga',
            'ATIVA'                           => 'emitida',
            'REMOVIDA_PELO_USUARIO_RECEBEDOR',
            'REMOVIDA_PELO_PSP'               => 'cancelada',
            default                           => 'pending',
        };
    }

    private function mapSituacao(string $interStatus): string
    {
        return match (strtoupper($interStatus)) {
            'RECEBIDO', 'MARCADO_RECEBIDO' => 'paga',
            'A_RECEBER', 'EM_PROCESSAMENTO' => 'emitida',
            'ATRASADO', 'VENCIDO'           => 'vencida',
            'CANCELADO', 'EXPIRADO'         => 'cancelada',
            'FALHA_EMISSAO'                 => 'erro', // o pedido foi aceito, mas o boleto não saiu
            default                         => 'pending',
        };
    }
}
