<?php

declare(strict_types=1);

// @covers-us US-FISCAL-008 — manifestação DF-e pela tela `/fiscal/dfe`.

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Fiscal\Http\Controllers\AcoesController;
use Modules\NfeBrasil\Models\NfeDfeEvento;
use Modules\NfeBrasil\Models\NfeDfeRecebido;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\Manifestacao\ManifestacaoService;
use Modules\NfeBrasil\Support\CnpjDoEmitente;
use NFePHP\Common\Certificate;
use NFePHP\Common\Soap\SoapBase;
use NFePHP\NFe\Tools;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(Tests\TestCase::class);

/**
 * Contrato de EFEITO da manifestação DF-e — `AcoesController::manifestarDfe`.
 *
 * =====================================================================================
 * POR QUE ESTE ARQUIVO EXISTE (e por que o `AcoesContratoTest` não bastava)
 * =====================================================================================
 * O `AcoesContratoTest` já cobre `manifestarDfe` em 3 casos (UC-FDFE-03/04), e os três param
 * na fronteira que o próprio docblock dele declara: *"o caso 'payload válido' asserta apenas
 * NÃO ser ValidationException — nunca o erro seguinte, que depende do ambiente ter (ou não)
 * as tabelas"*. Eles medem permissão + whitelist + validação, e nada depois disso.
 *
 * O "erro seguinte" era real e estava em produção. Medido em 2026-09-04 sobre `origin/main`
 * (tip `d23bc3df34`), varrendo os consumidores do service no repo inteiro — 4 de 4 chamadas
 * erradas, todas neste Controller, nenhuma nos demais consumidores:
 *
 *     ManifestacaoService::cienciar(NfeDfeRecebido $dfe)   ← assinatura (recebe o MODEL)
 *     $service->cienciar($businessId, $recebido)           ← chamada (passava dois `int`)
 *
 * `TypeError` em toda invocação, engolido pelo `catch (\Throwable)` do método, que devolve
 * `back()->with('error', ...)`. As 4 ações da tela nunca manifestaram nada. Os 3 casos do
 * contrato seguiam VERDES porque um `TypeError` engolido também não é `ValidationException`.
 *
 * Aqui a asserção é o EFEITO na fronteira que este Controller responde: o registro certo chega
 * ao service, e o registro alheio não é alcançado. Repor a chamada antiga (dois `int`) derruba
 * os dois casos abaixo — foi o vermelho que motivou o conserto.
 *
 * =====================================================================================
 * O CAMINHO INTEIRO (UC-FDFE-25, 2027-01-01)
 * =====================================================================================
 * Até 2026-09-04 o motor morria em `business.state`, coluna que não existe, e os casos 07/08 param
 * na fronteira do Controller por isso. Consertado no #6748, o UC-FDFE-25 vai até o fim: Controller,
 * ManifestacaoService, leitura do banco e Tools do NFePHP são os REAIS, com XML assinado e validado
 * no XSD do pacote. O único dublê é o transporte (`SoapInterface`), que guarda o que sairia pela rede
 * e devolve a resposta da SEFAZ. O que ele não prova: que a SEFAZ de verdade aceita a nota.
 *
 * Tenant fictício (ADR 0358) — nunca `biz=4`, que é cliente real.
 *
 * @see resources/js/Pages/Fiscal/Dfe.casos.md — UC-FDFE-07/08/25
 * @see Modules/Fiscal/Tests/Feature/AcoesContratoTest.php — UC-FDFE-03/04 (as camadas de cima)
 */
const DFE_BIZ_PROPRIO = 98;

const DFE_BIZ_ALHEIO = 99;

function dfeBootstrap(): void
{
    if (! Schema::hasTable('nfe_dfe_recebidos') || ! Schema::hasTable('nfe_dfe_eventos')) {
        test()->markTestSkipped('Tabelas nfe_dfe_* ausentes.');
    }

    // Usuário autorizado SEM hit no banco (Spatie consultaria `permissions`).
    Auth::setUser(new class extends \App\User
    {
        public function can($abilities, $arguments = []): bool
        {
            return true;
        }
    });

    session(['user.business_id' => DFE_BIZ_PROPRIO]);
}

/** DF-e nova. Chave sempre única — o UNIQUE da tabela é (business_id, chave_44). */
function dfeSemear(int $businessId): NfeDfeRecebido
{
    $sufixo = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);

    return NfeDfeRecebido::create([
        'business_id'          => $businessId,
        'chave_44'             => '352101123456780001995500100000000110' . $sufixo,
        'nsu'                  => random_int(10000, 99999),
        'cnpj_emitente'        => '12345678000199',
        'nome_emitente'        => 'FORNECEDOR FICTICIO LTDA',
        'valor_total'          => 1500.00,
        'data_emissao'         => now()->subDay(),
        'status_manifestacao'  => NfeDfeRecebido::STATUS_PENDENTE,
        'prazo_confirmacao_em' => now()->addDays(60)->toDateString(),
    ]);
}

/**
 * Dublê do service que registra O QUE recebeu — é a fronteira sob teste.
 *
 * Estende o service REAL de propósito: se a assinatura de qualquer um dos 4 métodos mudar,
 * isto para de compilar. Um mock de array não teria essa propriedade.
 */
function dfeServiceEspiao(): ManifestacaoService
{
    return new class extends ManifestacaoService
    {
        public ?NfeDfeRecebido $recebeu = null;

        public ?string $acaoRecebida = null;

        public ?string $justificativaRecebida = null;

        public function __construct() {}

        public function cienciar(NfeDfeRecebido $dfe): NfeDfeEvento
        {
            return $this->anotar($dfe, 'cienciar');
        }

        public function confirmar(NfeDfeRecebido $dfe): NfeDfeEvento
        {
            return $this->anotar($dfe, 'confirmar');
        }

        public function desconhecer(NfeDfeRecebido $dfe, string $justificativa): NfeDfeEvento
        {
            return $this->anotar($dfe, 'desconhecer', $justificativa);
        }

        public function naoRealizada(NfeDfeRecebido $dfe, string $justificativa): NfeDfeEvento
        {
            return $this->anotar($dfe, 'nao_realizada', $justificativa);
        }

        private function anotar(NfeDfeRecebido $dfe, string $acao, ?string $just = null): NfeDfeEvento
        {
            $this->recebeu = $dfe;
            $this->acaoRecebida = $acao;
            $this->justificativaRecebida = $just;

            return new NfeDfeEvento();
        }
    };
}

afterEach(function () {
    // Guardado: na lane SQLite (`Pest Fiscal`) as tabelas do NfeBrasil não existem e cada caso
    // SKIPA no `dfeBootstrap`. Sem esta guarda o próprio `afterEach` estoura com
    // `no such table: nfe_dfe_recebidos` e o skip vira FALHA — foi o que o CI mostrou.
    // (O `Mockery::close()` saiu junto: este arquivo passou a usar um dublê de classe anônima,
    // não Mockery.)
    if (! Schema::hasTable('nfe_dfe_recebidos')) {
        return;
    }

    NfeDfeRecebido::whereIn('business_id', [DFE_BIZ_PROPRIO, DFE_BIZ_ALHEIO])->delete();

    if (isset($this->cnpjAntes)) {
        DB::table('business')->where('id', DFE_BIZ_PROPRIO)->update(['cnpj' => $this->cnpjAntes]);
    }
});

it('UC-FDFE-07 · manifestarDfe ENTREGA a DF-e carregada ao service (nao um id solto)', function () {
    dfeBootstrap();
    $dfe = dfeSemear(DFE_BIZ_PROPRIO);
    $espiao = dfeServiceEspiao();

    (new AcoesController())->manifestarDfe(
        Request::create('/fiscal/acoes/dfe/' . $dfe->id . '/cienciar', 'POST', []),
        $espiao,
        (int) $dfe->id,
        'cienciar',
    );

    // Com a chamada antiga (dois `int`) o `TypeError` era engolido pelo catch e o espião
    // nunca era tocado: `recebeu` ficava `null`. Este bloco é o vermelho.
    expect($espiao->recebeu)->toBeInstanceOf(
        NfeDfeRecebido::class,
        'o service tem que receber o MODELO, nunca um id',
    );

    expect($espiao->recebeu->id)->toBe($dfe->id, 'e tem que ser exatamente a DF-e pedida')
        ->and($espiao->recebeu->business_id)->toBe(DFE_BIZ_PROPRIO)
        ->and($espiao->acaoRecebida)->toBe('cienciar');
});

it('UC-FDFE-07 · manifestarDfe repassa a justificativa de desconhecer ao service', function () {
    dfeBootstrap();
    $dfe = dfeSemear(DFE_BIZ_PROPRIO);
    $espiao = dfeServiceEspiao();
    $motivo = 'mercadoria recusada na portaria, nunca entrou no estoque';

    (new AcoesController())->manifestarDfe(
        Request::create('/x', 'POST', ['justificativa' => $motivo]),
        $espiao,
        (int) $dfe->id,
        'desconhecer',
    );

    expect($espiao->acaoRecebida)->toBe('desconhecer')
        ->and($espiao->justificativaRecebida)->toBe($motivo);
});

it('UC-FDFE-08 · manifestarDfe NAO alcanca DF-e de outro business (Tier 0 · ADR 0093)', function () {
    dfeBootstrap();                          // sessão em DFE_BIZ_PROPRIO
    $alheia = dfeSemear(DFE_BIZ_ALHEIO);     // registro de OUTRO tenant
    $espiao = dfeServiceEspiao();

    $capturada = null;

    try {
        (new AcoesController())->manifestarDfe(
            Request::create('/fiscal/acoes/dfe/' . $alheia->id . '/cienciar', 'POST', []),
            $espiao,
            (int) $alheia->id,
            'cienciar',
        );
    } catch (\Throwable $e) {
        $capturada = $e;
    }

    expect($capturada)->toBeInstanceOf(
        NotFoundHttpException::class,
        'DF-e de outro business tem que ser 404, nunca manifestavel',
    );

    expect($espiao->recebeu)->toBeNull('o service nao pode nem ser chamado com registro alheio')
        ->and($alheia->fresh()->status_manifestacao)
        ->toBe(NfeDfeRecebido::STATUS_PENDENTE, 'o registro alheio tem que ficar intacto');
});

// ─────────────────────────── UC-FDFE-25 · o caminho inteiro ───────────────────────────

/** A1 autoassinado com o CNPJ no campo ICP-Brasil (2.16.76.1.3.3): sem ele o NFePHP não monta a tag CNPJ. */
function dfePfxComCnpj(): string
{
    static $pfx = null;
    if ($pfx !== null) {
        return $pfx;
    }

    $cnf = (string) tempnam(sys_get_temp_dir(), 'dfe');
    file_put_contents($cnf, "[req]\ndistinguished_name=dn\n[dn]\n[ext]\n"
        . "subjectAltName=otherName:2.16.76.1.3.3;PRINTABLESTRING:11222333000181\n"); # pii-allowlist: CNPJ fictício de fixture
    $op = ['config' => $cnf, 'digest_alg' => 'sha256', 'x509_extensions' => 'ext',
        'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    $chave = openssl_pkey_new($op);
    $x509 = openssl_csr_sign(openssl_csr_new(['commonName' => 'TESTE DFE FICTICIO'], $chave, $op), null, $chave, 30, $op);
    openssl_pkcs12_export($x509, $pfx, $chave, '1234');
    unlink($cnf);

    return $pfx;
}

/** A rede, e só ela: guarda o que sairia para a SEFAZ e responde com o cStat combinado por chave. */
function dfeRedeFalsa(array $cstatPorChave = []): SoapBase
{
    return new class($cstatPorChave) extends SoapBase
    {
        /** @var list<string> */
        public array $enviados = [];

        public function __construct(private array $cstatPorChave)
        {
            parent::__construct();
        }

        public function send($url, $operation = '', $action = '', $soapver = SOAP_1_2, $parameters = [], $namespaces = [], $request = '', $soapheader = null)
        {
            $this->enviados[] = (string) $request;
            preg_match('/<chNFe>(\d{44})</', (string) $request, $ch);
            preg_match('/<tpEvento>(\d{6})</', (string) $request, $tp);
            $cstat = $this->cstatPorChave[$ch[1]] ?? '135';

            // O lote é 128 (processado) também quando o evento é recusado: o veredito é o de dentro.
            return '<env:Envelope xmlns:env="http://www.w3.org/2003/05/soap-envelope"><env:Body>'
                . '<nfeRecepcaoEventoNFResult xmlns="http://www.portalfiscal.inf.br/nfe/wsdl/NFeRecepcaoEvento4">'
                . '<retEnvEvento versao="1.00" xmlns="http://www.portalfiscal.inf.br/nfe"><idLote>1</idLote><tpAmb>2</tpAmb>'
                . '<cOrgao>91</cOrgao><cStat>128</cStat><xMotivo>Lote de Evento Processado</xMotivo>'
                . "<retEvento versao=\"1.00\"><infEvento><tpAmb>2</tpAmb><cOrgao>91</cOrgao><cStat>{$cstat}</cStat>"
                . "<xMotivo>Resposta de teste</xMotivo><chNFe>{$ch[1]}</chNFe><tpEvento>{$tp[1]}</tpEvento>"
                . '<nSeqEvento>1</nSeqEvento></infEvento></retEvento></retEnvEvento></nfeRecepcaoEventoNFResult></env:Body></env:Envelope>';
        }
    };
}

/** O service REAL com o Tools REAL; só o transporte é trocado. */
function dfeServiceReal(SoapBase $rede): ManifestacaoService
{
    $cert = Mockery::mock(CertificadoService::class);
    $cert->shouldReceive('carregarParaSefaz')->andReturn(['pfx_binary' => dfePfxComCnpj(), 'senha' => '1234']);

    return new ManifestacaoService($cert, function (string $config, array $dados) use ($rede): Tools {
        $tools = new Tools($config, Certificate::readPfx($dados['pfx_binary'], $dados['senha']));
        $tools->model(55);
        $tools->loadSoapClass($rede);

        return $tools;
    });
}

function dfePrepararEmitente(): void
{
    test()->seededTenant();
    test()->cnpjAntes = DB::table('business')->where('id', DFE_BIZ_PROPRIO)->value('cnpj');
    DB::table('business')->where('id', DFE_BIZ_PROPRIO)->update(['cnpj' => '11.222.333/0001-81']); # pii-allowlist: CNPJ fictício de fixture
}

it('UC-FDFE-25 · a manifestação sai assinada para a SEFAZ e a nota muda de estado', function (string $acao, string $tpEvento, string $statusFinal) {
    dfeBootstrap();
    dfePrepararEmitente();
    $dfe = dfeSemear(DFE_BIZ_PROPRIO);
    $rede = dfeRedeFalsa();
    $motivo = 'mercadoria nunca chegou ao endereco da empresa';
    $clicar = fn () => (new AcoesController())->manifestarDfe(
        Request::create('/x', 'POST', ['justificativa' => $motivo]),
        dfeServiceReal($rede),
        (int) $dfe->id,
        $acao,
    );

    $resposta = $clicar();

    expect($resposta->getSession()->get('error'))->toBeNull()
        ->and($resposta->getSession()->get('success'))->not->toBeNull();

    // O que saiu pela rede: ambiente nacional (91), o CNPJ da empresa, a chave e o evento certos.
    expect($rede->enviados)->toHaveCount(1);
    expect($rede->enviados[0])->toContain('<cOrgao>91</cOrgao>')
        ->toContain('<CNPJ>' . CnpjDoEmitente::resolver(DFE_BIZ_PROPRIO) . '</CNPJ>')
        ->toContain("<chNFe>{$dfe->chave_44}</chNFe>")
        ->toContain("<tpEvento>{$tpEvento}</tpEvento>")
        ->toContain('<SignatureValue>');
    // A NT só leva a justificativa no XML da operação não realizada.
    expect(str_contains($rede->enviados[0], "<xJust>{$motivo}</xJust>"))->toBe($acao === 'nao_realizada');

    // O que ficou gravado.
    $evento = NfeDfeEvento::where('dfe_recebido_id', $dfe->id)->sole();
    expect($evento->tipo)->toBe($tpEvento)
        ->and($evento->status)->toBe('autorizado')
        ->and($evento->cstat_evento)->toBe('135');
    expect($dfe->fresh()->status_manifestacao)->toBe($statusFinal)
        ->and($dfe->fresh()->manifestado_em)->not->toBeNull();

    // Clicar de novo não manda outro evento.
    $clicar();
    expect($rede->enviados)->toHaveCount(1)
        ->and(NfeDfeEvento::where('dfe_recebido_id', $dfe->id)->count())->toBe(1);
})->with([
    'ciência'       => ['cienciar', '210210', NfeDfeRecebido::STATUS_CIENCIA],
    'confirmação'   => ['confirmar', '210200', NfeDfeRecebido::STATUS_CONFIRMADA],
    'desconhecida'  => ['desconhecer', '210220', NfeDfeRecebido::STATUS_DESCONHECIDA],
    'não realizada' => ['nao_realizada', '210240', NfeDfeRecebido::STATUS_NAO_REALIZADA],
]);

it('UC-FDFE-25 · a SEFAZ recusou: a tela diz que recusou e a nota fica como estava', function () {
    dfeBootstrap();
    dfePrepararEmitente();
    $dfe = dfeSemear(DFE_BIZ_PROPRIO);

    $resposta = (new AcoesController())->manifestarDfe(
        Request::create('/x', 'POST', []),
        dfeServiceReal(dfeRedeFalsa([$dfe->chave_44 => '596'])),
        (int) $dfe->id,
        'confirmar',
    );

    expect($resposta->getSession()->get('success'))->toBeNull('recusa não pode aparecer como sucesso')
        ->and((string) $resposta->getSession()->get('error'))->toContain('recusou')->toContain('596');
    expect($dfe->fresh()->status_manifestacao)->toBe(NfeDfeRecebido::STATUS_PENDENTE)
        ->and(NfeDfeEvento::where('dfe_recebido_id', $dfe->id)->sole()->status)->toBe('rejeitado');
});

it('UC-FDFE-25 · no lote, a nota recusada pela SEFAZ volta nomeada como falha', function () {
    dfeBootstrap();
    dfePrepararEmitente();
    $aceita = dfeSemear(DFE_BIZ_PROPRIO);
    $recusada = dfeSemear(DFE_BIZ_PROPRIO);

    $resposta = (new AcoesController())->manifestarDfeLote(
        Request::create('/x', 'POST', ['ids' => [$recusada->id, $aceita->id], 'acao' => 'confirmar']),
        dfeServiceReal(dfeRedeFalsa([$recusada->chave_44 => '596'])),
    );
    $rel = (array) $resposta->getSession()->get('fiscal.dfe.lote');

    expect(array_column($rel['aplicadas'], 'id'))->toBe([(int) $aceita->id])
        ->and(array_column($rel['falhas'], 'id'))->toBe([(int) $recusada->id])
        ->and($rel['falhas'][0]['erro'])->toContain('596');
});
