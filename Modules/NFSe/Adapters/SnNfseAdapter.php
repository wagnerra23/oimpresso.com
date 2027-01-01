<?php

namespace Modules\NFSe\Adapters;

use Illuminate\Support\Facades\Http;
use Modules\NFSe\Contracts\NfseCancelaComCertificado;
use Modules\NFSe\Contracts\NfseProviderInterface;
use Modules\NFSe\DTO\NfseEmissaoPayload;
use Modules\NFSe\DTO\NfseResultado;
use Modules\NFSe\Exceptions\CertificadoInvalidoException;
use Modules\NFSe\Exceptions\CodigoServicoInvalidoException;
use Modules\NFSe\Exceptions\IssInvalidoException;
use Modules\NFSe\Exceptions\NfseException;
use Modules\NFSe\Exceptions\PrestadorNaoAutorizadoException;
use Modules\NFSe\Exceptions\ProviderTimeoutException;
use Modules\NFSe\Exceptions\RpsDuplicadoException;
use Modules\NFSe\Exceptions\TomadorInvalidoException;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\Nfse\DpsXml;
use Modules\NfeBrasil\Services\Nfse\ListaServicoNacional;
use Modules\NfeBrasil\Services\Tributacao\SimplesNaReforma;
use NFePHP\Common\Certificate;

/**
 * Adapter para o Sistema Nacional NFS-e (Sefin Nacional, API do Emissor Público Nacional).
 *
 * R-NFSE-005 (2026-10-13): a DPS vai em XML assinado no leiaute dos XSDs oficiais v1.01,
 * comprimida em GZip e codificada em Base64 no campo `dpsXmlGZipB64` do POST /nfse
 * (Manual dos Contribuintes — API do Emissor Público Nacional). Até aqui o adapter
 * mandava JSON, que a Sefin não reconhece. Serialização, assinatura e empacotamento
 * moram em `Modules\NfeBrasil\Services\Nfse\DpsXml` (D-NFSE-CONSOLIDA).
 *
 * A conexão é mTLS com o mesmo certificado A1 que assina a DPS.
 */
class SnNfseAdapter implements NfseProviderInterface, NfseCancelaComCertificado
{
    private string $baseUrl;

    public function __construct(private readonly string $ambiente = 'homologacao')
    {
        // Fallback global usado APENAS por consultar()/cancelar() (sem contexto de
        // payload por-business). A EMISSÃO resolve o ambiente POR-BUSINESS via
        // $payload->ambiente — ver emitir()/resolveBaseUrl().
        $this->baseUrl = $this->resolveBaseUrl($ambiente);
    }

    /**
     * Resolve o endpoint SN-NFSe a partir do ambiente.
     *
     * Cutover fiscal por-business: o ambiente da EMISSÃO vem do payload
     * (nfse_provider_configs.ambiente do tenant), NÃO do bind global
     * config('nfse.ambiente'). Ligar produção pra um business (ex: biz=164)
     * NÃO pode afetar outros tenants (ROTA LIVRE etc).
     */
    private function resolveBaseUrl(string $ambiente): string
    {
        return rtrim($ambiente === 'producao'
            ? config('nfse.endpoints.producao', 'https://sefin.nfse.gov.br/SefinNacional')
            : config('nfse.endpoints.homologacao', 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional'), '/');
    }

    public function emitir(NfseEmissaoPayload $payload): NfseResultado
    {
        // Ambiente POR-BUSINESS: endpoint e tpAmb derivam do payload do tenant,
        // não do bind global. Isola o cutover de produção a 1 business.
        $baseUrl = $this->resolveBaseUrl($payload->ambiente);
        $pfx = base64_decode((string) $payload->certPfxBase64, true);
        if ($pfx === false || $pfx === '' || $payload->certSenha === null) {
            throw new CertificadoInvalidoException('Nenhum certificado A1 no payload para assinar a DPS.');
        }

        try {
            $xmlAssinado = DpsXml::assinar(
                DpsXml::serializar($this->buildDps($payload)),
                $pfx,
                $payload->certSenha,
                config('nfse.assinatura_algoritmo') === 'sha1' ? OPENSSL_ALGO_SHA1 : OPENSSL_ALGO_SHA256,
            );
        } catch (NfseException $e) {
            throw $e; // o que falta é outra coisa (regime, código do serviço), e a mensagem já diz o quê
        } catch (\Throwable $e) {
            throw new CertificadoInvalidoException('Não foi possível assinar a DPS: ' . $e->getMessage());
        }

        [$certPem, $keyPem] = $this->pemTemporarios($pfx, $payload->certSenha);
        try {
            $response = Http::timeout(30)
                ->acceptJson()
                ->withOptions(['cert' => $certPem, 'ssl_key' => $keyPem])
                ->post("{$baseUrl}/nfse", ['dpsXmlGZipB64' => DpsXml::empacotar($xmlAssinado)]);

            if ($response->serverError() || $response->clientError()) {
                $this->parseErro((array) $response->json());
            }

            $data = (array) $response->json();
            $nfseXml = isset($data['nfseXmlGZipB64']) ? DpsXml::desempacotar((string) $data['nfseXmlGZipB64']) : null;

            return NfseResultado::sucesso(
                numero: $this->numeroNfse($nfseXml),
                protocolo: (string) ($data['chaveAcesso'] ?? ''),
                codigoVerificacao: null,
                pdfUrl: null,
                xmlRetorno: $nfseXml ?? $response->body(),
            );
        } catch (NfseException $e) {
            throw $e;
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new ProviderTimeoutException(1, $e);
        } finally {
            @unlink($certPem);
            @unlink($keyPem);
        }
    }

    public function consultar(string $protocolo): NfseResultado
    {
        $response = Http::timeout(15)
            ->get("{$this->baseUrl}/nfse/{$protocolo}");

        if ($response->failed()) {
            return NfseResultado::erro('Erro ao consultar nota: ' . $response->status());
        }

        $data = $response->json();
        return NfseResultado::sucesso(
            numero: $data['nfseId'] ?? '',
            protocolo: $protocolo,
            pdfUrl: $data['urlDanfse'] ?? null,
        );
    }

    /**
     * Sem ambiente da empresa nem certificado este caminho não cancela: o ambiente global
     * podia não ser o da nota, e a Sefin exige mTLS. O serviço usa cancelarNoAmbiente().
     */
    public function cancelar(string $numero, string $motivo): bool
    {
        throw new NfseException(
            'Cancelamento exige o ambiente e o certificado da empresa da nota.',
            'CANCELAMENTO_SEM_CONTEXTO',
        );
    }

    /**
     * Cancela pelo evento e101101 (Cancelamento de NFS-e), assinado com o certificado da
     * empresa, no ambiente dela. Fontes oficiais (gov.br/nfse, documentação atual):
     *  - Manual dos Contribuintes — API do Emissor Público Nacional v1.2, item 1.5 "API
     *    Eventos": `POST /nfse/{chaveAcesso}/eventos`, mensagem em JSON com o XML do
     *    pedido de registro de evento assinado;
     *  - pacote `nfse-esquemas_xsd-v1-01-20260209.zip`: `pedRegEvento_v1.01.xsd` +
     *    `tiposEventos_v1.01.xsd` (TCPedRegEvt, TCInfPedReg, TE101101);
     *  - Anexo II (`anexo_ii-sefin_adn-pedregevt_evt-snnfse-v1-01-20260122.xlsx`): Id =
     *    "PRE" + chave de acesso (50) + código do evento (6); assinatura obrigatória.
     * O nome dos campos JSON (`pedidoRegistroEventoXmlGZipB64` no envio,
     * `eventoXmlGZipB64` na resposta) vem da Swagger da Sefin, que só abre com mTLS; foi
     * conferido em bibliotecas independentes que já falam com a API, não no PDF.
     *
     * Devolve true só quando a Sefin devolve o evento gerado para esta chave. Recusa da
     * Sefin vira NfseException com o motivo dela; falha de rede, ProviderTimeoutException.
     * Até 2026-11-18 este método mandava `DELETE /nfse/{numero}`, que não está no manual.
     */
    public function cancelarNoAmbiente(
        string $chaveAcesso,
        string $motivo,
        string $ambiente,
        string $certPfxBase64,
        string $certSenha,
        string $cnpjAutor,
    ): bool {
        $pfx = base64_decode($certPfxBase64, true);
        if ($pfx === false || $pfx === '') {
            throw new CertificadoInvalidoException('Nenhum certificado A1 para cancelar a nota.');
        }

        $pedido = $this->buildPedRegEventoCancelamento($chaveAcesso, $motivo, $ambiente, $cnpjAutor);

        try {
            $xmlAssinado = DpsXml::assinarPedRegEvento(
                DpsXml::serializarPedRegEvento($pedido),
                $pfx,
                $certSenha,
                config('nfse.assinatura_algoritmo') === 'sha1' ? OPENSSL_ALGO_SHA1 : OPENSSL_ALGO_SHA256,
            );
        } catch (\Throwable $e) {
            throw new CertificadoInvalidoException('Não foi possível assinar o pedido de cancelamento: ' . $e->getMessage());
        }

        [$certPem, $keyPem] = $this->pemTemporarios($pfx, $certSenha);
        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->withOptions(['cert' => $certPem, 'ssl_key' => $keyPem])
                ->post(
                    $this->resolveBaseUrl($ambiente) . "/nfse/{$chaveAcesso}/eventos",
                    ['pedidoRegistroEventoXmlGZipB64' => DpsXml::empacotar($xmlAssinado)],
                );

            if ($response->clientError() || $response->serverError()) {
                $this->recusaDoEvento((array) $response->json(), $response->status());
            }

            return $this->eventoConfirmaCancelamento((array) $response->json(), $chaveAcesso);
        } catch (NfseException $e) {
            throw $e;
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new ProviderTimeoutException(1, $e);
        } finally {
            @unlink($certPem);
            @unlink($keyPem);
        }
    }

    /**
     * Pedido de registro do evento de cancelamento na ORDEM do XSD (TCInfPedReg + TE101101),
     * pronto para o `DpsXml::serializarPedRegEvento`. Público para os testes de contrato.
     *
     * cMotivo vai 9 ("Outros") com o texto do usuário em xMotivo: a tela só colhe o texto,
     * e o código 1/2 ("Erro na Emissão"/"Serviço não Prestado") seria um palpite nosso.
     *
     * @return array<string, mixed>
     */
    public function buildPedRegEventoCancelamento(string $chaveAcesso, string $motivo, string $ambiente, string $cnpjAutor): array
    {
        $versao = DpsXml::versaoDoAmbiente($ambiente);
        // Chave de acesso: 50 dígitos no leiaute 1.01; no 1.02 aceita letras (CNPJ alfanumérico,
        // `TSChaveNFSe` do tiposSimples_v1.02).
        $padraoChave = $versao === DpsXml::VERSAO_1_02
            ? '/^[0-9]{9}[0-9A-Z]{14}[0-9]{22}[0-9A-Z]{4}[0-9]$/'
            : '/^[0-9]{50}$/';
        if (! preg_match($padraoChave, $chaveAcesso)) {
            throw new NfseException(
                'A nota não tem a chave de acesso da Sefin (50 dígitos); sem ela não há como pedir o cancelamento.',
                'CHAVE_ACESSO_AUSENTE',
            );
        }

        $cnpj = $this->digitos($cnpjAutor);
        if (strlen($cnpj) !== 14) {
            throw new NfseException('CNPJ do prestador não configurado na NFS-e.', 'PRESTADOR_SEM_CNPJ');
        }

        // TSMotivo: 15 a 255 caracteres, sem quebra de linha nem espaço nas pontas (TSString).
        $xMotivo = trim((string) preg_replace('/\s+/u', ' ', $motivo));
        $tamanho = mb_strlen($xMotivo);
        if ($tamanho < 15 || $tamanho > 255) {
            throw new NfseException('O motivo do cancelamento precisa ter de 15 a 255 caracteres.', 'MOTIVO_INVALIDO');
        }

        return [
            '@versao'   => $versao,
            'infPedReg' => [
                '@Id'       => 'PRE' . $chaveAcesso . '101101',
                'tpAmb'     => $ambiente === 'producao' ? '1' : '2',
                'verAplic'  => 'oimpresso',
                'dhEvento'  => now('America/Sao_Paulo')->format('Y-m-d\TH:i:sP'),
                'CNPJAutor' => $cnpj,
                'chNFSe'    => $chaveAcesso,
                'e101101'   => [
                    'xDesc'   => 'Cancelamento de NFS-e',
                    'cMotivo' => '9',
                    'xMotivo' => $xMotivo,
                ],
            ],
        ];
    }

    /**
     * A Sefin só confirma devolvendo o evento gerado. Confere que ele é de cancelamento e
     * da chave pedida — resposta 2xx sem o evento não conta como cancelada.
     */
    private function eventoConfirmaCancelamento(array $data, string $chaveAcesso): bool
    {
        $b64 = (string) ($data['eventoXmlGZipB64'] ?? '');
        if ($b64 === '') {
            return false;
        }

        try {
            $xml = DpsXml::desempacotar($b64);
        } catch (\InvalidArgumentException) {
            return false;
        }

        $doc = new \DOMDocument();
        if (! @$doc->loadXML($xml)) {
            return false;
        }

        $chave = (string) ($doc->getElementsByTagName('chNFSe')->item(0)?->textContent ?? '');

        return $chave === $chaveAcesso && $doc->getElementsByTagName('e101101')->length > 0;
    }

    /** Recusa da Sefin: `erros: [{Codigo, Descricao, Complemento}]` (formato da emissão). */
    private function recusaDoEvento(array $response, int $status): never
    {
        $erro = $response['erros'][0] ?? $response['erro'] ?? $response;
        $codigo = (string) ($erro['Codigo'] ?? $erro['codigo'] ?? '');
        $descricao = (string) ($erro['Descricao'] ?? $erro['descricao'] ?? $erro['mensagem'] ?? "HTTP {$status}");

        throw new NfseException(
            'A Sefin recusou o cancelamento: ' . $descricao,
            $codigo !== '' ? $codigo : 'CANCELAMENTO_RECUSADO',
        );
    }

    /**
     * Estrutura da DPS na ORDEM do XSD v1.01 (TCInfDPS e filhos), pronta para o
     * `DpsXml::serializar`. Pública para os testes de contrato lerem o que vai à Sefin.
     *
     * @return array<string, mixed>
     */
    public function buildDps(NfseEmissaoPayload $payload): array
    {
        $cnpjPrestador = $this->digitos($payload->prestadorCnpj);
        if (strlen($cnpjPrestador) !== 14) {
            throw new NfseException('CNPJ do prestador não configurado na NFS-e.', 'PRESTADOR_SEM_CNPJ');
        }

        $nDps = ltrim($payload->rpsNumero, '0');
        if (! preg_match('/^[1-9][0-9]{0,14}$/', $nDps)) {
            throw new NfseException("Número da DPS inválido: {$payload->rpsNumero}.", 'NDPS_INVALIDO');
        }

        $toma = ['CNPJ' => null, 'CPF' => null];
        $docToma = $this->digitos($payload->tomadorCnpj);
        if (strlen($docToma) === 14) {
            $toma['CNPJ'] = $docToma;
        } elseif (strlen($cpf = $this->digitos($payload->tomadorCpf)) === 11) {
            $toma['CPF'] = $cpf;
        }

        $retido = $payload->retencaoFederalCentavos();
        // Leiaute por ambiente (DpsXml::versaoDoAmbiente). Na 1.02 (NT 009): finNFSe e indDest
        // saem do grupo IBSCBS e viram obrigatórios no infDPS, e xDescServ vai ao fim do cServ.
        $versao = DpsXml::versaoDoAmbiente($payload->ambiente);
        $v102 = $versao === DpsXml::VERSAO_1_02;
        $tomaGrupo = ($toma['CNPJ'] ?? $toma['CPF']) === null ? null : [
            ...$toma,
            'xNome' => $payload->tomadorNome,
            'email' => $payload->tomadorEmail ?: null,
        ];
        $cServ = $v102
            ? [
                'cTribNac'  => $this->cTribNac($payload),
                'cNBS'      => $payload->cNbs ?: null,
                'xDescServ' => $payload->descricao,
            ]
            : [
                'cTribNac'  => $this->cTribNac($payload),
                'xDescServ' => $payload->descricao,
                // Leiaute RTC: NBS do serviço (opcional no XSD, 9 dígitos).
                'cNBS'      => $payload->cNbs ?: null,
            ];

        return [
            '@versao' => $versao,
            'infDPS' => [
                // Manual da API: Id = município emissor (7) + tipo de inscrição (1) +
                // inscrição federal (14) + série (5) + número da DPS (15).
                '@Id'      => 'DPS' . $payload->municipioIbge . '2' . $cnpjPrestador
                    . str_pad($payload->serieDps, 5, '0', STR_PAD_LEFT)
                    . str_pad($nDps, 15, '0', STR_PAD_LEFT),
                // tpAmb POR-BUSINESS (1=produção, 2=homologação) — do payload do tenant.
                'tpAmb'    => $payload->ambiente === 'producao' ? '1' : '2',
                'dhEmi'    => now('America/Sao_Paulo')->format('Y-m-d\TH:i:sP'),
                'verAplic' => 'oimpresso',
                'serie'    => $payload->serieDps,
                'nDPS'     => $nDps,
                'dCompet'  => $payload->competencia->format('Y-m-d'),
                'tpEmit'   => '1', // 1 - Prestador
                // 1.02: finNFSe 0 = NFS-e regular (TSRTCFinNFSe, único valor).
                'finNFSe'  => $v102 ? '0' : null,
                'cLocEmi'  => $payload->municipioIbge,
                'subst'    => $payload->substituiChave === null ? null : [
                    'chSubstda' => $payload->substituiChave,
                    'cMotivo'   => $payload->substituiCodigo,
                    'xMotivo'   => $payload->substituiMotivo,
                ],
                'prest'    => [
                    'CNPJ'    => $cnpjPrestador,
                    'IM'      => $payload->prestadorIm ?: null,
                    'regTrib' => [
                        'opSimpNac'  => $this->opSimpNac($payload->regimePrestador),
                        // TSRegimeApuracaoSimpNac (1.01 e 1.02, entre opSimpNac e regEspTrib): a Sefin
                        // exige para o optante ME/EPP (opSimpNac 3) — "É obrigatorio o preenchimento do
                        // campo de regime de apuração dos tributos do SN". 1 = federais e municipal pelo
                        // SN; 2 = federais pelo SN e ISSQN por fora, o de quem passou do sublimite.
                        // MEI (2) e não optante (1) não levam o campo.
                        'regApTribSN' => $this->opSimpNac($payload->regimePrestador) !== '3' ? null : ($payload->issForaDoSimples ? '2' : '1'),
                        'regEspTrib' => '0', // 0 - Nenhum
                    ],
                ],
                // toma é 0-1, mas quando vai exige CNPJ/CPF/NIF/cNaoNIF (xs:choice) — sem
                // documento do tomador o grupo não é enviado.
                'toma' => $tomaGrupo,
                // 1.02: indDest 0 = o destinatário é o próprio tomador (TSRTCIndDest).
                'indDest' => $v102 ? '0' : null,
                'serv' => [
                    'locPrest' => ['cLocPrestacao' => $payload->municipioPrestacao ?? $payload->municipioIbge],
                    'cServ'    => $cServ,
                    'obra'     => $this->obra($payload),
                ],
                'valores' => [
                    'vServPrest' => ['vServ' => $this->dec($payload->valorServicos)],
                    // Material fora da base do ISS: vDedRed na 1.01, vAjusteBC na 1.02.
                    'vDedRed'    => $payload->deducaoCentavos > 0 && ! $v102 ? ['vDR' => $this->dec($payload->deducaoCentavos / 100)] : null,
                    'vAjusteBC'  => $payload->deducaoCentavos > 0 && $v102 ? ['vAjusteBCISSQN' => $this->dec($payload->deducaoCentavos / 100)] : null,
                    'trib' => [
                        'tribMun' => [
                            'tribISSQN'  => '1', // 1 - Operação tributável
                            'tpRetISSQN' => $payload->issRetido ? '2' : '1', // 2 - Retido pelo tomador
                            // Optante do Simples com ISS retido: a alíquota tem de ir na nota (Resolução
                            // CGSN 140/2018, art. 27, I); sem ela o cliente retém 5% (inciso V). Nos outros
                            // casos, o ISS por fora do Simples entre eles, fica de fora: no município do Sistema
                            // Nacional ela é parametrizada e "será fornecida pelo sistema" (XSD, TCTribMunicipal).
                            'pAliq' => $payload->issRetido && ! $payload->issForaDoSimples && $this->opSimpNac($payload->regimePrestador) === '3'
                                ? $this->dec($payload->aliquotaIss * 100) : null,
                        ],
                        // R-NFSE-003 — retenções federais, NT SE/CGNFS-e nº 007: PIS, COFINS e
                        // CSLL retidos vão SOMADOS em vRetCSLL; vPis/vCofins são débito próprio e
                        // não levam retido; tpRetPisCofins 3 = "PIS/COFINS/CSLL Retidos". Sem
                        // retenção o grupo (0-1) não vai. CST 01 = prestador em presumido/real,
                        // único caso com retenção — a confirmar com o contador.
                        'tribFed' => $retido + $payload->retInssCentavos + $payload->retIrrfCentavos > 0 ? [
                            'piscofins' => $retido > 0 ? ['CST' => '01', 'tpRetPisCofins' => '3'] : null,
                            'vRetCP'    => $payload->retInssCentavos > 0 ? $this->dec($payload->retInssCentavos / 100) : null,
                            'vRetIRRF'  => $payload->retIrrfCentavos > 0 ? $this->dec($payload->retIrrfCentavos / 100) : null,
                            'vRetCSLL'  => $retido > 0 ? $this->dec($retido / 100) : null,
                        ] : null,
                        // indTotTrib = 0: "Não informar nenhum valor estimado para os Tributos
                        // (Decreto 8.264/2014)" — valor fixo no XSD. O ME/EPP não pode usá-lo
                        // ("Para ME/EPP o indicador de informação de valor total de tributos não
                        // pode ser informado"): manda pTotTribSN, a alíquota do Simples da empresa.
                        'totTrib' => $this->totTrib($payload),
                    ],
                ],
                // Leiaute RTC: classificação do IBS e da CBS (opcional no XSD; ver ibsCbs()).
                'IBSCBS' => $this->ibsCbs($payload, $v102),
            ],
        ];
    }


    /** Obra: o número dela no CNO, ou o endereço de onde foi feita (XSD, TCInfoObra). @return array<string,mixed>|null */
    private function obra(NfseEmissaoPayload $payload): ?array
    {
        $o = $payload->obra;
        if ($o === null) {
            return null;
        }

        return ($o['cno'] ?? '') !== '' ? ['cObra' => $o['cno']]
            : ['end' => ['CEP' => $o['cep'] ?? null, 'xLgr' => $o['endereco'] ?? null, 'nro' => $o['numero'] ?? null, 'xBairro' => $o['bairro'] ?? null]];
    }

    private function levaIbsCbs(NfseEmissaoPayload $payload): bool
    {
        $regime = $this->opSimpNac($payload->regimePrestador);
        if ($regime !== '3') {
            return $regime === '1';
        }

        // O adiamento é de quem paga dentro do DAS. Quem optou por pagar os dois por fora segue o calendário do regime regular.
        $porFora = array_intersect(['nfse_por_fora', SimplesNaReforma::FORA], FuncoesDoFiscal::ligadas($payload->businessId)) !== [];
        $desde = $porFora ? config('nfebrasil.simples_na_reforma.por_fora_desde') : config('nfse.ibscbs_simples_desde');

        return $payload->competencia->toDateString() >= (string) ($desde ?: '9999-12-31');
    }

    /**
     * Grupo IBSCBS da DPS (leiaute RTC, XSD v1.01 `TCRTCInfoIBSCBS`): só a classificação vai
     * na DPS — a Sefin calcula base, alíquotas e valores do IBS e da CBS.
     *
     * - Sem classificação nenhuma: o grupo não vai (opcional no XSD; a nota sai como antes).
     * - Classificação pela metade: erro, nunca um grupo incompleto rejeitado na Sefin.
     * - O regime normal leva o grupo desde 2026 (ADR 0442). ME e EPP do Simples passam a levar pela
     *   competência, em 01/03/2027 (Ato Conjunto RFB/CGIBS nº 4/2026, art. 1º, § 1º, na redação do
     *   nº 27/2026), menos quem optou pelo regime regular do IBS e da CBS (função `nfse_por_fora`), que leva
     *   desde 01/01/2027. MEI não leva.
     *
     * finNFSe 0 = NFS-e regular · indFinal 0 = não é uso ou consumo pessoal (art. 57) ·
     * indDest 0 = o destinatário é o próprio tomador.
     */
    private function ibsCbs(NfseEmissaoPayload $payload, bool $v102 = false): ?array
    {
        $campos = [
            'CST' => [$payload->ibsCbsCst, 3],
            'cClassTrib' => [$payload->ibsCbsClassTrib, 6],
            'cIndOp' => [$payload->ibsCbsIndOp, 6],
        ];
        $preenchidos = array_filter($campos, fn (array $c) => $c[0] !== null && $c[0] !== '');
        if ($preenchidos === []) {
            return null;
        }
        if (count($preenchidos) < count($campos)) {
            throw new NfseException(
                'Classificação IBS/CBS incompleta: informe CST, cClassTrib e o indicador da operação (cIndOp).',
                'IBSCBS_INCOMPLETO',
            );
        }
        foreach ($campos as $nome => [$valor, $digitos]) {
            if (! preg_match('/^\d{'.$digitos.'}$/', (string) $valor)) {
                throw new NfseException("IBS/CBS: {$nome} deve ter {$digitos} dígitos.", 'IBSCBS_INVALIDO');
            }
        }
        if (! $this->levaIbsCbs($payload)) {
            return null;
        }

        // 1.02: finNFSe e indDest moram no infDPS, não aqui (TCRTCInfoIBSCBS v1.02).
        return [
            'finNFSe' => $v102 ? null : '0',
            'indFinal' => '0',
            'cIndOp' => $payload->ibsCbsIndOp,
            'indDest' => $v102 ? null : '0',
            // 1.02 (TCRTCInfoTribIBSCBS): CST e cClassTrib vão direto em trib; na 1.01 ficam em gIBSCBS.
            'valores' => [
                'trib' => $v102
                    ? ['CST' => $payload->ibsCbsCst, 'cClassTrib' => $payload->ibsCbsClassTrib]
                    : ['gIBSCBS' => ['CST' => $payload->ibsCbsCst, 'cClassTrib' => $payload->ibsCbsClassTrib]],
            ],
        ];
    }

    /**
     * totTrib da DPS. ME/EPP (opSimpNac 3): pTotTribSN com a alíquota efetiva do Simples que a
     * empresa informou em Fiscal › Configuração; sem ela a emissão para aqui, antes da Sefin,
     * em vez de mandar o indicador que a Sefin recusa ou um percentual chutado. MEI e não
     * optante seguem com indTotTrib 0.
     *
     * @return array<string, string>
     */
    private function totTrib(NfseEmissaoPayload $payload): array
    {
        if ($this->opSimpNac($payload->regimePrestador) !== '3') {
            return ['indTotTrib' => '0'];
        }

        $aliquota = $payload->aliquotaSimplesNacional;
        // TSDec2V2: 0 | 0.dd | [1-9][0-9]?(.dd)
        if ($aliquota === null || ! preg_match('/^(0|0\.[0-9]{2}|[1-9][0-9]?(\.[0-9]{2})?)$/', $aliquota)) {
            throw new NfseException(
                'Informe a alíquota efetiva do Simples Nacional (%) em Fiscal › Configuração › NFS-e: '
                .'a nota de empresa ME/EPP leva esse percentual (pTotTribSN) e a Sefin recusa sem ele.',
                'ALIQUOTA_SN_AUSENTE',
            );
        }

        return ['pTotTribSN' => $aliquota];
    }

    /** `nfe_business_configs.regime` → TSOpSimpNac (1 não optante · 2 MEI · 3 ME/EPP). */
    private function opSimpNac(?string $regime): string
    {
        return match ($regime) {
            'mei'                          => '2',
            'simples'                      => '3',
            'lucro_presumido', 'lucro_real' => '1',
            default => throw new NfseException(
                'Falta o regime tributário da empresa. Preencha em Fiscal, Configuração, e envie a nota de novo.',
                'REGIME_AUSENTE',
            ),
        };
    }

    /**
     * cTribNac pela tabela nacional (R-NFSE-006, Anexo B oficial): item + subitem do
     * LC 116 + desdobro. Subitem com um desdobro resolve sozinho; com vários, vale o
     * escolhido na nota — sem escolha, a emissão falha dizendo as opções. Até o
     * R-NFSE-006 o desdobro era "01" fixo, errado em 62 dos 201 subitens.
     */
    private function cTribNac(NfseEmissaoPayload $payload): string
    {
        try {
            return app(ListaServicoNacional::class)->resolver($payload->lc116Codigo, $payload->cTribNac);
        } catch (\InvalidArgumentException $e) {
            throw new NfseException($e->getMessage(), 'CTRIBNAC');
        }
    }

    private function dec(float $valor): string
    {
        return number_format($valor, 2, '.', '');
    }

    private function digitos(?string $v): string
    {
        return preg_replace('/\D/', '', (string) $v) ?? '';
    }

    private function numeroNfse(?string $nfseXml): string
    {
        if ($nfseXml === null || $nfseXml === '') {
            return '';
        }
        $doc = new \DOMDocument();
        if (! @$doc->loadXML($nfseXml)) {
            return '';
        }

        return (string) ($doc->getElementsByTagName('nNFSe')->item(0)?->textContent ?? '');
    }

    /**
     * Certificado e chave em PEM, em arquivos temporários, para o mTLS do Guzzle (a
     * opção `cert` não lê PKCS#12). Apagados no `finally` do emitir().
     *
     * @return array{0: string, 1: string}
     */
    private function pemTemporarios(string $pfx, string $senha): array
    {
        $certificado = Certificate::readPfx($pfx, $senha);
        $certPem = (string) tempnam(sys_get_temp_dir(), 'nfse_crt_');
        $keyPem = (string) tempnam(sys_get_temp_dir(), 'nfse_key_');
        file_put_contents($certPem, (string) $certificado->publicKey);
        file_put_contents($keyPem, (string) $certificado->privateKey);

        return [$certPem, $keyPem];
    }

    private function parseErro(array $response): void
    {
        // Sefin Nacional devolve `erros: [{Codigo, Descricao, Complemento}]`; o formato
        // antigo (codigo/mensagem soltos) segue aceito.
        $erro = $response['erros'][0] ?? $response['erro'] ?? $response;
        $codigo   = $erro['Codigo'] ?? $erro['codigo'] ?? $erro['code'] ?? '';
        $mensagem = $erro['Descricao'] ?? $erro['descricao'] ?? $erro['mensagem'] ?? $erro['message'] ?? 'Erro desconhecido';

        // O `Complemento` é onde a Sefin diz O QUE falhou (ex.: qual elemento quebrou o esquema no
        // E1235). Sem ele a rejeição chegava só como "Falha no esquema XML do DF-e." e não dava para
        // corrigir. A classificação abaixo segue lendo só a Descrição; o texto exibido leva o resto.
        $texto = self::comDetalhe((string) $mensagem, $erro, (array) ($response['erros'] ?? []));

        match (true) {
            str_starts_with((string) $codigo, 'E501') => throw new IssInvalidoException($texto),
            str_starts_with((string) $codigo, 'E17')  => throw new NfseException($texto, (string) $codigo),
            str_contains($mensagem, 'duplicad')       => throw new RpsDuplicadoException(),
            str_contains($mensagem, 'CNPJ') || str_contains($mensagem, 'CPF') => throw new TomadorInvalidoException($texto),
            str_contains($mensagem, 'LC116') || str_contains($mensagem, 'serviço') => throw new CodigoServicoInvalidoException($texto),
            str_starts_with((string) $codigo, 'L1')   => throw new PrestadorNaoAutorizadoException(),
            default => throw new NfseException($texto, (string) $codigo),
        };
    }

    /**
     * Descrição + Complemento do primeiro erro + os códigos dos demais (a Sefin pode devolver vários).
     *
     * @param  array<string, mixed>  $erro
     * @param  array<int, mixed>  $todos
     */
    private static function comDetalhe(string $mensagem, array $erro, array $todos): string
    {
        $complemento = trim((string) ($erro['Complemento'] ?? $erro['complemento'] ?? ''));
        $texto = $complemento !== '' && ! str_contains($mensagem, $complemento) ? "{$mensagem} — {$complemento}" : $mensagem;

        $outros = [];
        foreach (array_slice($todos, 1) as $e) {
            if (is_array($e) && ($c = (string) ($e['Codigo'] ?? $e['codigo'] ?? '')) !== '') {
                $outros[] = $c;
            }
        }

        return $outros === [] ? $texto : $texto . ' (também: ' . implode(', ', $outros) . ')';
    }
}
