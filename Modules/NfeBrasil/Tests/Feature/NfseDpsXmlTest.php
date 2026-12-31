<?php

declare(strict_types=1);

// @covers-us R-NFSE-005 — a DPS da NFS-e vai em XML assinado, válido no XSD oficial da versão do ambiente (1.01 produção · 1.02 homologação), gzip+base64 em POST /nfse.

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\NFSe\Adapters\SnNfseAdapter;
use Modules\NFSe\DTO\NfseEmissaoPayload;
use Modules\NFSe\Exceptions\NfseException;
use Modules\NfeBrasil\Services\Nfse\DpsXml;
use NFePHP\Common\Signer;

uses(Tests\TestCase::class);

/**
 * R-NFSE-005. O adapter mandava JSON, que a Sefin Nacional não reconhece. Aqui a DPS é
 * gerada, assinada, validada contra os XSDs oficiais versionados em
 * `Modules/NfeBrasil/Resources/schemas/nfse/v1.01/` e empacotada como a API pede.
 * Não chama a Sefin: o envio é exercitado com Http::fake.
 */
function dpsxPfx(): string
{
    static $pfx = null;
    if ($pfx === null) {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => 'EMPRESA TESTE:11222333000181', 'countryName' => 'BR'], $key, ['digest_alg' => 'sha256']);
        $x509 = openssl_csr_sign($csr, null, $key, 365, ['digest_alg' => 'sha256']);
        openssl_pkcs12_export($x509, $pfx, $key, 'senha-teste');
    }

    return $pfx;
}

function dpsxPayload(array $extra = []): NfseEmissaoPayload
{
    return new NfseEmissaoPayload(...array_merge([
        'businessId' => 99, 'rpsNumero' => '123', 'competencia' => Carbon::create(2026, 10, 1),
        'tomadorNome' => 'Tomador Teste', 'tomadorCnpj' => '11.222.333/0001-81', 'tomadorCpf' => null, // pii-allowlist (CNPJ sintético de fixture; testa a remoção da máscara)
        'tomadorEmail' => 'tomador@example.com', 'descricao' => 'Manutenção predial', 'lc116Codigo' => '7.10', 'cTribNac' => '071002',
        'valorServicos' => 1500.0, 'aliquotaIss' => 0.05, 'certPfxBase64' => base64_encode(dpsxPfx()),
        'certSenha' => 'senha-teste', 'ambiente' => 'homologacao', 'municipioIbge' => '4218707',
        'prestadorCnpj' => '11222333000181', 'prestadorIm' => '12345', 'regimePrestador' => 'lucro_presumido',
        // pTotTribSN do ME/EPP; só vai para a DPS quando o regime é Simples.
        'aliquotaSimplesNacional' => '6.00',
    ], $extra));
}

function dpsxAssinada(array $extra = []): string
{
    $xml = DpsXml::serializar((new SnNfseAdapter())->buildDps(dpsxPayload($extra)));

    return DpsXml::assinar($xml, dpsxPfx(), 'senha-teste');
}

/** Valida contra os XSDs versionados; a única mudança é tirar o ^/$ literal do TSSerieDPS (README). */
function dpsxErrosXsd(string $xml): array
{
    // Valida no pacote da versão que o próprio XML declara (1.01 produção · 1.02 homologação).
    $v = preg_match('/versao="(1\.0[12])"/', $xml, $mv) ? $mv[1] : '1.01';
    $origem = base_path('Modules/NfeBrasil/Resources/schemas/nfse/v'.$v);
    $dir = sys_get_temp_dir() . '/dps-xsd-' . uniqid();
    mkdir($dir);
    foreach (glob($origem . '/*.xsd') as $f) {
        copy($f, $dir . '/' . basename($f));
    }
    $simples = $dir . '/tiposSimples_v'.$v.'.xsd';
    file_put_contents($simples, str_replace('value="^0{0,4}\d{1,5}$"', 'value="0{0,4}\d{1,5}"', (string) file_get_contents($simples)));

    $doc = new DOMDocument();
    $doc->loadXML($xml);
    libxml_use_internal_errors(true);
    $doc->schemaValidate($dir . '/DPS_v'.$v.'.xsd');
    $erros = array_map(fn ($e) => trim($e->message), libxml_get_errors());
    libxml_clear_errors();
    array_map('unlink', glob($dir . '/*.xsd'));
    rmdir($dir);

    return $erros;
}

it('R-NFSE-005 a DPS assinada é válida no XSD oficial da versão do ambiente (produção 1.01 · homologação 1.02) e a assinatura confere', function (array $extra, string $ambiente, string $versao) {
    $xml = dpsxAssinada([...$extra, 'ambiente' => $ambiente]);

    expect(dpsxErrosXsd($xml))->toBe([]);
    expect(Signer::isSigned($xml, 'infDPS'))->toBeTrue();
    expect($xml)->toContain('<DPS xmlns="http://www.sped.fazenda.gov.br/nfse" versao="'.$versao.'">');
})->with([
    'presumido, tomador CNPJ' => [[]],
    'retenção federal (R-NFSE-003)' => [['retencaoFederalSujeito' => true, 'retPisCentavos' => 975, 'retCofinsCentavos' => 4500, 'retCsllCentavos' => 1500]],
    'Simples, tomador CPF, ISS retido' => [['regimePrestador' => 'simples', 'tomadorCnpj' => null, 'tomadorCpf' => '123.456.789-09', 'issRetido' => true, 'prestadorIm' => null]], // pii-allowlist (CPF sintético de teste)
    'INSS, imposto de renda e PIS, Cofins e CSLL juntos (UC-NFSEM-13)' => [['retPisCentavos' => 975, 'retCofinsCentavos' => 4500, 'retCsllCentavos' => 1500, 'retInssCentavos' => 16500, 'retIrrfCentavos' => 2250]],
    'obra pelo endereço, com material fora da base (UC-NFSEM-13)' => [['lc116Codigo' => '7.02', 'cTribNac' => '070201', 'deducaoCentavos' => 50000, 'obra' => ['cep' => '88701000', 'endereco' => 'Rua A', 'numero' => '10', 'bairro' => 'Centro']]],
    'obra pelo CNO (UC-NFSEM-13)' => [['lc116Codigo' => '7.02', 'cTribNac' => '070201', 'obra' => ['cno' => '123456789012']]],
    'tomador sem documento' => [['tomadorCnpj' => null, 'tomadorCpf' => null, 'tomadorEmail' => null]],
    'perfil da empresa de cobrança: Simples, licenciamento 1.05, tomador CNPJ sem e-mail' => [['regimePrestador' => 'simples', 'lc116Codigo' => '1.05', 'cTribNac' => '010501', 'tomadorEmail' => null, 'prestadorIm' => null, 'valorServicos' => 1.0]],
])->with([
    'produção (1.01)' => ['producao', '1.01'],
    'homologação (1.02)' => ['homologacao', '1.02'],
]);

it('R-NFSE-005 leiaute 1.02: finNFSe e indDest no infDPS e xDescServ por último no cServ; a 1.01 segue sem eles', function () {
    $hom = (new SnNfseAdapter())->buildDps(dpsxPayload(['cNbs' => '123019200']));
    $prod = (new SnNfseAdapter())->buildDps(dpsxPayload(['cNbs' => '123019200', 'ambiente' => 'producao']));

    expect($hom['@versao'])->toBe('1.02')
        ->and($hom['infDPS']['finNFSe'])->toBe('0')
        ->and($hom['infDPS']['indDest'])->toBe('0')
        ->and(array_keys($hom['infDPS']['serv']['cServ']))->toBe(['cTribNac', 'cNBS', 'xDescServ']);
    expect($prod['@versao'])->toBe('1.01')
        ->and($prod['infDPS']['finNFSe'])->toBeNull()
        ->and($prod['infDPS']['indDest'])->toBeNull()
        ->and(array_keys($prod['infDPS']['serv']['cServ']))->toBe(['cTribNac', 'xDescServ', 'cNBS']);
});

it('R-NFSE-005 controle negativo cruzado: a DPS 1.02 não valida no XSD 1.01 nem a 1.01 no 1.02', function () {
    $hom = dpsxAssinada();
    $prod = dpsxAssinada(['ambiente' => 'producao']);

    expect(dpsxErrosXsd(str_replace('versao="1.02"', 'versao="1.01"', $hom)))->not->toBe([])
        ->and(dpsxErrosXsd(str_replace('versao="1.01"', 'versao="1.02"', $prod)))->not->toBe([]);
});

it('R-NFSE-005 controle negativo: o validador reprova uma DPS quebrada', function () {
    $ruim = str_replace('<cTribNac>071002</cTribNac>', '<cTribNac>07100</cTribNac>', dpsxAssinada());

    expect(dpsxErrosXsd($ruim))->not->toBe([]);
});

it('R-NFSE-005 Id = município (7) + tipo de inscrição (1) + CNPJ (14) + série (5) + nDPS (15)', function () {
    $dps = (new SnNfseAdapter())->buildDps(dpsxPayload(['rpsNumero' => '987', 'serieDps' => '2']));

    expect($dps['infDPS']['@Id'])->toBe('DPS' . '4218707' . '2' . '11222333000181' . '00002' . '000000000000987');
    expect(strlen($dps['infDPS']['@Id']))->toBe(45);
    expect($dps['infDPS']['nDPS'])->toBe('987');
});

it('R-NFSE-005 regime → opSimpNac, LC 116 → cTribNac, ISS retido → tpRetISSQN', function () {
    $a = new SnNfseAdapter();

    expect($a->buildDps(dpsxPayload())['infDPS']['prest']['regTrib']['opSimpNac'])->toBe('1');
    expect($a->buildDps(dpsxPayload(['regimePrestador' => 'simples']))['infDPS']['prest']['regTrib']['opSimpNac'])->toBe('3');
    expect($a->buildDps(dpsxPayload(['regimePrestador' => 'mei']))['infDPS']['prest']['regTrib']['opSimpNac'])->toBe('2');
    expect($a->buildDps(dpsxPayload(['lc116Codigo' => '1.05', 'cTribNac' => null]))['infDPS']['serv']['cServ']['cTribNac'])->toBe('010501');
    expect($a->buildDps(dpsxPayload(['issRetido' => true]))['infDPS']['valores']['trib']['tribMun']['tpRetISSQN'])->toBe('2');
    expect($a->buildDps(dpsxPayload())['infDPS']['valores']['trib']['tribMun']['tpRetISSQN'])->toBe('1');
});

it('R-NFSE-005 regApTribSN só para o optante ME/EPP (opSimpNac 3), válido no XSD das duas versões', function (string $regime, string $opSimpNac, ?string $regAp, string $ambiente) {
    $payload = ['regimePrestador' => $regime, 'ambiente' => $ambiente];
    $regTrib = (new SnNfseAdapter())->buildDps(dpsxPayload($payload))['infDPS']['prest']['regTrib'];

    expect($regTrib['opSimpNac'])->toBe($opSimpNac)
        ->and($regTrib['regApTribSN'])->toBe($regAp)
        ->and(array_keys(array_filter($regTrib, fn ($v) => $v !== null)))
        ->toBe($regAp === null ? ['opSimpNac', 'regEspTrib'] : ['opSimpNac', 'regApTribSN', 'regEspTrib']);

    $xml = dpsxAssinada($payload);
    expect(dpsxErrosXsd($xml))->toBe([]);

    $doc = new DOMDocument();
    $doc->loadXML($xml);
    $x = new DOMXPath($doc);
    $x->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
    expect($x->evaluate('string(//n:infDPS/n:prest/n:regTrib/n:regApTribSN)'))->toBe($regAp ?? '')
        ->and($x->evaluate('count(//n:infDPS/n:prest/n:regTrib/n:regApTribSN)'))->toEqual($regAp === null ? 0 : 1);
})->with([
    'ME/EPP (Simples)' => ['simples', '3', '1'],
    'MEI' => ['mei', '2', null],
    'não optante' => ['lucro_presumido', '1', null],
])->with([
    'produção (1.01)' => ['producao'],
    'homologação (1.02)' => ['homologacao'],
]);

it('R-NFSE-005 totTrib: ME/EPP manda pTotTribSN com a alíquota do Simples; MEI e não optante seguem com indTotTrib 0', function (string $regime, array $esperado, string $ambiente) {
    $payload = ['regimePrestador' => $regime, 'ambiente' => $ambiente, 'aliquotaSimplesNacional' => '6.00'];

    expect((new SnNfseAdapter())->buildDps(dpsxPayload($payload))['infDPS']['valores']['trib']['totTrib'])->toBe($esperado);

    $xml = dpsxAssinada($payload);
    expect(dpsxErrosXsd($xml))->toBe([]);

    $doc = new DOMDocument();
    $doc->loadXML($xml);
    $x = new DOMXPath($doc);
    $x->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
    expect($x->evaluate('count(//n:infDPS/n:valores/n:trib/n:totTrib/n:indTotTrib)'))->toEqual(isset($esperado['indTotTrib']) ? 1 : 0)
        ->and($x->evaluate('string(//n:infDPS/n:valores/n:trib/n:totTrib/n:pTotTribSN)'))->toBe($esperado['pTotTribSN'] ?? '');
})->with([
    'ME/EPP (Simples)' => ['simples', ['pTotTribSN' => '6.00']],
    'MEI' => ['mei', ['indTotTrib' => '0']],
    'não optante' => ['lucro_presumido', ['indTotTrib' => '0']],
])->with([
    'produção (1.01)' => ['producao'],
    'homologação (1.02)' => ['homologacao'],
]);

it('R-NFSE-005 ME/EPP sem a alíquota do Simples (ou fora do TSDec2V2) falha antes da Sefin, apontando o campo', function (?string $aliquota) {
    expect(fn () => (new SnNfseAdapter())->buildDps(dpsxPayload(['regimePrestador' => 'simples', 'aliquotaSimplesNacional' => $aliquota])))
        ->toThrow(NfseException::class, 'alíquota efetiva do Simples Nacional');
})->with(['vazia' => [null], 'três casas' => ['6.125'], 'cem ou mais' => ['100.00']]);

it('R-NFSE-005 alíquota do Simples só pesa no ME/EPP: MEI e não optante emitem sem ela', function (string $regime) {
    $dps = (new SnNfseAdapter())->buildDps(dpsxPayload(['regimePrestador' => $regime, 'aliquotaSimplesNacional' => null]));

    expect($dps['infDPS']['valores']['trib']['totTrib'])->toBe(['indTotTrib' => '0']);
})->with(['mei', 'lucro_presumido']);

it('R-NFSE-005 falha visível sem regime, sem CNPJ do prestador ou com nDPS inválido', function () {
    $a = new SnNfseAdapter();

    expect(fn () => $a->buildDps(dpsxPayload(['regimePrestador' => null])))->toThrow(NfseException::class);
    expect(fn () => $a->buildDps(dpsxPayload(['prestadorCnpj' => null])))->toThrow(NfseException::class);
    expect(fn () => $a->buildDps(dpsxPayload(['rpsNumero' => '20261013101010000001'])))->toThrow(NfseException::class);
});

it('R-NFSE-005 empresa sem regime: a emissão diz que falta o regime, e não que o certificado é inválido', function () {
    Http::fake();
    $erro = null;
    try {
        (new SnNfseAdapter())->emitir(dpsxPayload(['regimePrestador' => null, 'certPfxBase64' => base64_encode(dpsxPfx()), 'certSenha' => 'senha-teste']));
    } catch (NfseException $e) {
        $erro = $e;
    }

    expect($erro?->codigo)->toBe('REGIME_AUSENTE')->and($erro->getMessage())->toContain('Falta o regime tributário da empresa')->not->toContain('ertificado');
    Http::assertNothingSent();
});

it('R-NFSE-005 comNumeroDps troca só o número da DPS', function () {
    $p = dpsxPayload();
    $q = $p->comNumeroDps('4567');

    expect($q->rpsNumero)->toBe('4567');
    expect($q->idempotencyKey())->toBe($p->idempotencyKey());
    expect($q->tomadorNome)->toBe($p->tomadorNome);
});

it('R-NFSE-005 emitir() envia dpsXmlGZipB64 assinado ao /nfse do ambiente do tenant e lê chave e número', function (string $ambiente, string $host, string $tpAmb) {
    $nfseRetorno = '<NFSe xmlns="http://www.sped.fazenda.gov.br/nfse"><infNFSe><nNFSe>42</nNFSe></infNFSe></NFSe>';
    Http::fake(['*' => Http::response([
        'chaveAcesso'    => str_repeat('1', 50),
        'nfseXmlGZipB64' => DpsXml::empacotar($nfseRetorno),
    ], 201)]);

    $r = (new SnNfseAdapter('producao'))->emitir(dpsxPayload(['ambiente' => $ambiente]));

    expect($r->numero)->toBe('42');
    expect($r->protocolo)->toBe(str_repeat('1', 50));
    Http::assertSent(function ($request) use ($host, $tpAmb) {
        $xml = DpsXml::desempacotar((string) $request['dpsXmlGZipB64']);

        return $request->url() === "{$host}/SefinNacional/nfse"
            // E1229: a Sefin recusa XML sem a declaração de codificação UTF-8.
            && str_starts_with($xml, '<?xml version="1.0" encoding="UTF-8"?>')
            && str_contains($xml, "<tpAmb>{$tpAmb}</tpAmb>")
            && Signer::isSigned($xml, 'infDPS');
    });
})->with([
    'homologação mesmo com bind global em produção' => ['homologacao', 'https://sefin.producaorestrita.nfse.gov.br', '2'],
    'produção' => ['producao', 'https://sefin.nfse.gov.br', '1'],
]);

it('R-NFSE-005 erro da Sefin no formato erros[{Codigo, Descricao}] vira NfseException com o código', function () {
    Http::fake(['*' => Http::response(['erros' => [['Codigo' => 'E0714', 'Descricao' => 'Arquivo enviado com erro na assinatura']]], 400)]);

    try {
        (new SnNfseAdapter())->emitir(dpsxPayload());
        $this->fail('esperava NfseException');
    } catch (NfseException $e) {
        expect($e->codigo)->toBe('E0714');
        expect($e->getMessage())->toBe('Arquivo enviado com erro na assinatura');
    }
});

it('R-NFSE-005 a rejeição mostra o Complemento da Sefin e os códigos dos demais erros (E1235 sem detalhe não dá para corrigir)', function () {
    Http::fake(['*' => Http::response(['erros' => [
        ['Codigo' => 'E1235', 'Descricao' => 'Falha no esquema XML do DF-e.', 'Complemento' => "O elemento 'cLocEmi' tem valor inválido"],
        ['Codigo' => 'E0042', 'Descricao' => 'Outro erro'],
    ]], 400)]);

    try {
        (new SnNfseAdapter())->emitir(dpsxPayload());
        $this->fail('esperava NfseException');
    } catch (NfseException $e) {
        expect($e->codigo)->toBe('E1235');
        expect($e->getMessage())->toBe("Falha no esquema XML do DF-e. — O elemento 'cLocEmi' tem valor inválido (também: E0042)");
    }
});

// --- Leiaute RTC (reforma tributária): cNBS e grupo IBSCBS -------------------------------------

/** Fisioterapia classificada pelo preset do NFSe (PresetsServico::FISIOTERAPIA). */
function dpsxFisio(array $extra = []): array
{
    return array_merge([
        'lc116Codigo' => '4.08', 'cTribNac' => '040802', 'descricao' => 'Sessão de fisioterapia',
        'cNbs' => '123019200', 'ibsCbsCst' => '200', 'ibsCbsClassTrib' => '200029', 'ibsCbsIndOp' => '030101',
    ], $extra);
}

it('R-NFSE-RTC regime normal com classificação (produção, 1.01): a DPS leva cNBS e o grupo IBSCBS, válida no XSD v1.01', function () {
    $xml = dpsxAssinada(dpsxFisio(['ambiente' => 'producao']));
    expect(dpsxErrosXsd($xml))->toBe([]);

    $doc = new DOMDocument();
    $doc->loadXML($xml);
    $x = new DOMXPath($doc);
    $x->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
    expect($x->evaluate('string(//n:infDPS/n:serv/n:cServ/n:cNBS)'))->toBe('123019200')
        ->and($x->evaluate('string(//n:infDPS/n:IBSCBS/n:finNFSe)'))->toBe('0')
        ->and($x->evaluate('string(//n:infDPS/n:IBSCBS/n:cIndOp)'))->toBe('030101')
        ->and($x->evaluate('string(//n:infDPS/n:IBSCBS/n:indDest)'))->toBe('0')
        ->and($x->evaluate('string(//n:infDPS/n:IBSCBS/n:valores/n:trib/n:gIBSCBS/n:CST)'))->toBe('200')
        ->and($x->evaluate('string(//n:infDPS/n:IBSCBS/n:valores/n:trib/n:gIBSCBS/n:cClassTrib)'))->toBe('200029');
});

it('R-NFSE-RTC regime normal com classificação (homologação, 1.02): IBSCBS sem finNFSe/indDest, que vão no infDPS; válida no XSD v1.02', function () {
    $xml = dpsxAssinada(dpsxFisio());
    expect(dpsxErrosXsd($xml))->toBe([]);

    $doc = new DOMDocument();
    $doc->loadXML($xml);
    $x = new DOMXPath($doc);
    $x->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
    expect($x->evaluate('string(//n:infDPS/n:finNFSe)'))->toBe('0')
        ->and($x->evaluate('string(//n:infDPS/n:indDest)'))->toBe('0')
        ->and($x->evaluate('count(//n:infDPS/n:IBSCBS/n:finNFSe)'))->toEqual(0)
        ->and($x->evaluate('count(//n:infDPS/n:IBSCBS/n:indDest)'))->toEqual(0)
        ->and($x->evaluate('string(//n:infDPS/n:IBSCBS/n:cIndOp)'))->toBe('030101')
        ->and($x->evaluate('string(//n:infDPS/n:IBSCBS/n:valores/n:trib/n:CST)'))->toBe('200')
        ->and($x->evaluate('string(//n:infDPS/n:IBSCBS/n:valores/n:trib/n:cClassTrib)'))->toBe('200029')
        ->and($x->evaluate('count(//n:infDPS/n:IBSCBS/n:valores/n:trib/n:gIBSCBS)'))->toEqual(0);
});

it('R-NFSE-RTC optante do Simples Nacional: o grupo IBSCBS não vai em 2026 (mesma postura da NF-e, ADR 0442)', function () {
    // O Simples lê nos ajustes da empresa se ela optou por pagar por fora; o banco em memória nasce sem a tabela.
    if (! Schema::hasTable('business')) {
        Schema::create('business', function ($t) {
            $t->id();
            $t->text('common_settings')->nullable();
        });
    }
    $dps = (new SnNfseAdapter())->buildDps(dpsxPayload(dpsxFisio(['regimePrestador' => 'simples'])));

    expect($dps['infDPS']['IBSCBS'])->toBeNull()
        ->and($dps['infDPS']['serv']['cServ']['cNBS'])->toBe('123019200');
    expect(dpsxErrosXsd(dpsxAssinada(dpsxFisio(['regimePrestador' => 'simples']))))->toBe([]);
});

it('R-NFSE-RTC sem classificação a DPS sai como antes, sem IBSCBS e sem cNBS', function () {
    $dps = (new SnNfseAdapter())->buildDps(dpsxPayload());

    expect($dps['infDPS']['IBSCBS'])->toBeNull()
        ->and($dps['infDPS']['serv']['cServ']['cNBS'])->toBeNull();
});

it('R-NFSE-RTC classificação pela metade é erro antes da Sefin, nunca um grupo incompleto', function () {
    expect(fn () => (new SnNfseAdapter())->buildDps(dpsxPayload(dpsxFisio(['ibsCbsIndOp' => null]))))
        ->toThrow(NfseException::class, 'Classificação IBS/CBS incompleta');
    expect(fn () => (new SnNfseAdapter())->buildDps(dpsxPayload(dpsxFisio(['ibsCbsClassTrib' => '2000']))))
        ->toThrow(NfseException::class, 'cClassTrib deve ter 6 dígitos');
});

it('R-NFSE-005 empacotar põe a declaração UTF-8 uma vez só (E1229 da Sefin)', function () {
    $sem = '<DPS xmlns="http://www.sped.fazenda.gov.br/nfse"><infDPS Id="x"/></DPS>';
    $com = DpsXml::DECLARACAO . $sem;

    expect(DpsXml::desempacotar(DpsXml::empacotar($sem)))->toBe($com)
        ->and(DpsXml::desempacotar(DpsXml::empacotar($com)))->toBe($com);
});
