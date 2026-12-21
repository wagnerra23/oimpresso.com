<?php

declare(strict_types=1);

// @covers-us US-NFSE-025 — atendimento domiciliar marca cIndOp 030102 só na nota, sem trocar o padrão da empresa.
// Contrato da tela: resources/js/Pages/Nfse/Emitir.casos.md — UC-NFSEM-07

use Carbon\Carbon;
use Modules\NFSe\Adapters\SnNfseAdapter;
use Modules\NFSe\DTO\NfseEmissaoPayload;
use Modules\NFSe\Services\PresetsServico;
use Modules\NfeBrasil\Services\Nfse\DpsXml;

uses(Tests\TestCase::class);

/**
 * cIndOp por emissão (US-NFSE-025). A decisão é pura (PresetsServico::indOpDaEmissao) e a DPS com
 * 030102 é validada contra os XSDs oficiais v1.01, no mesmo padrão do NfseDpsXmlTest. Sem banco.
 */
function ndomPfx(): string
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

function ndomPayload(string $indOp): NfseEmissaoPayload
{
    return new NfseEmissaoPayload(
        businessId: 99, rpsNumero: '321', competencia: Carbon::create(2026, 12, 1),
        tomadorNome: 'Tomador Teste', tomadorCnpj: '11222333000181', tomadorCpf: null, tomadorEmail: null, // pii-allowlist (CNPJ sintético de fixture)
        descricao: 'Sessão de fisioterapia domiciliar', lc116Codigo: '4.08', valorServicos: 150.0, aliquotaIss: 0.02,
        certPfxBase64: base64_encode(ndomPfx()), certSenha: 'senha-teste', ambiente: 'homologacao', municipioIbge: '4218707',
        prestadorCnpj: '11222333000181', prestadorIm: '12345', regimePrestador: 'lucro_presumido', // pii-allowlist (CNPJ sintético de fixture)
        cTribNac: '040802', cNbs: '123019200', ibsCbsCst: '200', ibsCbsClassTrib: '200029', ibsCbsIndOp: $indOp,
    );
}

/** Erros do XSD v1.01 versionado (mesmo ajuste do TSSerieDPS feito no NfseDpsXmlTest). */
function ndomErrosXsd(string $xml): array
{
    // Valida no pacote da versão que o próprio XML declara (1.01 produção · 1.02 homologação).
    $v = preg_match('/versao="(1\.0[12])"/', $xml, $mv) ? $mv[1] : '1.01';
    $origem = base_path('Modules/NfeBrasil/Resources/schemas/nfse/v'.$v);
    $dir = sys_get_temp_dir().'/dps-dom-xsd-'.uniqid();
    mkdir($dir);
    foreach (glob($origem.'/*.xsd') as $f) {
        copy($f, $dir.'/'.basename($f));
    }
    $simples = $dir.'/tiposSimples_v'.$v.'.xsd';
    file_put_contents($simples, str_replace('value="^0{0,4}\d{1,5}$"', 'value="0{0,4}\d{1,5}"', (string) file_get_contents($simples)));

    $doc = new DOMDocument();
    $doc->loadXML($xml);
    libxml_use_internal_errors(true);
    $doc->schemaValidate($dir.'/DPS_v'.$v.'.xsd');
    $erros = array_map(fn ($e) => trim($e->message), libxml_get_errors());
    libxml_clear_errors();
    array_map('unlink', glob($dir.'/*.xsd'));
    rmdir($dir);

    return $erros;
}

it('UC-NFSEM-07 · atendimento domiciliar troca 030101 por 030102 só quando pedido e só no grupo presencial 0301', function () {
    expect(PresetsServico::indOpDaEmissao('030101', true))->toBe('030102')
        ->and(PresetsServico::indOpDaEmissao('030101', false))->toBe('030101')
        ->and(PresetsServico::indOpDaEmissao('030102', true))->toBe('030102')
        // Fora do grupo de serviço presencial sobre a pessoa, o flag não inventa local.
        ->and(PresetsServico::indOpDaEmissao('100301', true))->toBe('100301')
        // Sem classificação RTC, nada vai: não nasce grupo IBSCBS pela metade.
        ->and(PresetsServico::indOpDaEmissao(null, true))->toBeNull();
    // O padrão da clínica de fisioterapia continua 030101.
    expect(PresetsServico::FISIOTERAPIA['ibscbs_cindop'])->toBe(PresetsServico::INDOP_ESTABELECIMENTO)
        ->and(PresetsServico::INDOP_ESTABELECIMENTO)->toBe('030101');
});

it('UC-NFSEM-07 · a DPS do atendimento domiciliar leva cIndOp 030102 e é válida no XSD oficial da versão do ambiente', function () {
    $xml = DpsXml::assinar(
        DpsXml::serializar((new SnNfseAdapter())->buildDps(ndomPayload(PresetsServico::indOpDaEmissao('030101', true)))),
        ndomPfx(),
        'senha-teste',
    );
    expect(ndomErrosXsd($xml))->toBe([]);

    $doc = new DOMDocument();
    $doc->loadXML($xml);
    $x = new DOMXPath($doc);
    $x->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
    expect($x->evaluate('string(//n:infDPS/n:IBSCBS/n:cIndOp)'))->toBe('030102')
        ->and($x->evaluate('string(//n:infDPS/n:IBSCBS/n:valores/n:trib/n:gIBSCBS/n:cClassTrib)'))->toBe('200029');
});

it('UC-NFSEM-07 · o pedido de emissão aceita o flag de atendimento domiciliar só como booleano', function () {
    $regras = (new \Modules\NFSe\Http\Requests\StoreNfseRequest())->rules();

    expect($regras)->toHaveKey('atendimento_domiciliar')
        ->and($regras['atendimento_domiciliar'])->toBe(['nullable', 'boolean']);
});
