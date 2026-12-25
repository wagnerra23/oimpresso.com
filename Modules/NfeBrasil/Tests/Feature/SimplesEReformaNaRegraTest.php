<?php

declare(strict_types=1);

// @covers-us US-NFE-010 — crédito do Simples na nota, código do MEI e regra da reforma coerente.
// Contrato: resources/js/Pages/NfeBrasil/Tributacao/Index.casos.md (UC-NFTR-92 a 96) e RegraForm.casos.md (UC-NFRF-14)

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\NfeBrasil\Exceptions\TributacaoNaoConfiguradaException;
use Modules\NfeBrasil\Http\Requests\UpsertConfigDefaultRequest;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeFiscalRule;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Tributacao\ConferenciaNaturezaService;
use Modules\NfeBrasil\Services\Tributacao\SaudeFiscalService;

uses(Tests\TestCase::class);

/** Nada vai à SEFAZ: o XML é montado e conferido no esquema oficial. Empresa fictícia 98, itens fictícios. */
const SER_NCM = '77071028';

function serBiz(): int
{
    return test()->seededTenant()->id;
}

function serConfig(string $regime, array $padrao): void
{
    DB::table('nfe_business_configs')->where('business_id', serBiz())->delete();
    DB::table('nfe_business_configs')->insert(['business_id' => serBiz(), 'regime' => $regime,
        'tributacao_default' => json_encode($padrao + ['ncm_default' => SER_NCM, 'cfop' => '5102']), 'created_at' => now(), 'updated_at' => now()]);
}

function serXml(float $valor = 1000.0, ?float $nota = null): SimpleXMLElement
{
    $nota ??= $valor;
    $servico = new NfeService(\Mockery::mock(CertificadoService::class));
    $itens = $servico->montarItensNfe(
        linhas: [['sell_line_id' => null, 'product_id' => 1, 'cprod' => 'T1', 'xprod' => 'PRODUTO DE TESTE', 'ncm' => SER_NCM,
            'unidade' => 'UN', 'quantidade' => 1, 'valor_unitario' => $valor]],
        valorNota: $nota, frete: 0.0, ncmDefault: SER_NCM, motor: new MotorTributarioService(), businessId: serBiz(),
        ufOrigem: 'SC', ufDestino: 'SC',
    );
    $emissao = new NfeEmissao();
    $emissao->forceFill(['business_id' => serBiz(), 'modelo' => '55', 'serie' => '1', 'numero' => 1]);
    $xml = (string) (new ReflectionMethod(NfeService::class, 'buildXml'))->invoke($servico, (object) [
        'id' => serBiz(), 'cidade_id' => 0, 'regime' => 1, 'ambiente' => 2, 'numero_serie_nfe' => '1', 'ncm_padrao' => SER_NCM,
    ], $emissao, [
        'transaction_id' => null, 'nat_op' => 'VENDA DE MERCADORIA',
        'dest' => ['nome' => 'CLIENTE DE TESTE LTDA', 'cnpj' => '99888777000199', 'ind_ie_dest' => '9', 'logradouro' => 'RUA A',
            'numero' => '2', 'bairro' => 'CENTRO', 'municipio' => 'TUBARAO', 'cod_municipio' => '4218707', 'uf' => 'SC', 'cep' => '88701000'],
        'dets' => $itens['dets'], 'total' => $itens['total'], 'pag' => [['tpag' => '01', 'vpag' => $nota]],
        'valor_total' => $nota, 'inf_cpl' => 'Teste.',
    ], [
        'uf' => 'SC', 'cod_municipio' => '4218707', 'municipio' => 'TUBARAO', 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA',
        'nome_fantasia' => 'TESTE', 'ie' => '251040852', 'logradouro' => 'RUA B', 'numero_end' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000', 'ambiente' => 2,
    ]);
    $dom = new DOMDocument();
    $dom->loadXML($xml);
    libxml_use_internal_errors(true);
    $dom->schemaValidate(base_path('vendor/nfephp-org/sped-nfe/schemes/PL_009_V4/nfe_v4.00.xsd'));
    $erros = array_values(array_filter(array_map(fn ($e) => trim($e->message), libxml_get_errors()), fn ($e) => ! str_contains($e, 'Signature')));
    libxml_clear_errors();
    libxml_use_internal_errors(false);
    expect($erros)->toBe([]);

    return simplexml_load_string(str_replace(' xmlns="http://www.portalfiscal.inf.br/nfe"', '', $xml));
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: nfe_fiscal_rules e nfe_business_configs vêm de migrations do módulo.');
    }
    NfeFiscalRule::esquecerVersionamento();
    DB::beginTransaction();
    DB::table('nfe_fiscal_rules')->where('business_id', serBiz())->delete();
});

afterEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        DB::rollBack();
    }
    \Mockery::close();
});

it('UC-NFTR-96 · no CSOSN 101 a nota leva o percentual da empresa e o crédito sobre o valor da operação', function () {
    serConfig('simples', ['csosn' => '101', 'credito_simples' => 2.56]);
    // À mão: 1.000,00 com 100,00 de desconto = 900,00; 900,00 x 2,56% = 23,04.
    $icms = serXml(1000.0, 900.0)->xpath('//det/imposto/ICMS/ICMSSN101')[0];
    expect((string) $icms->pCredSN)->toBe('2.5600')
        ->and((string) $icms->vCredICMSSN)->toBe('23.04');

    // CSOSN 102 não dá crédito, mesmo com o percentual cadastrado.
    serConfig('simples', ['csosn' => '102', 'credito_simples' => 2.56]);
    expect(serXml()->xpath('//pCredSN'))->toBe([]);
});

it('UC-NFTR-96 · CSOSN 101 sem percentual não sai, e a mensagem diz onde preencher', function () {
    serConfig('simples', ['csosn' => '101']);
    expect(fn () => serXml())->toThrow(TributacaoNaoConfiguradaException::class, 'percentual de crédito do Simples');
});

it('UC-NFCD-09 · o percentual do crédito fica entre 0 e 5', function () {
    $regra = ['credito_simples' => (new UpsertConfigDefaultRequest())->rules()['credito_simples']];
    expect(Validator::make(['credito_simples' => 2.56], $regra)->passes())->toBeTrue()
        ->and(Validator::make(['credito_simples' => 25.6], $regra)->passes())->toBeFalse()
        ->and(Validator::make([], $regra)->passes())->toBeTrue();
});

it('UC-NFTR-92 · o MEI sai com o código de regime 4, e o Simples segue com o 1', function () {
    serConfig('mei', ['csosn' => '102']);
    expect((string) serXml()->xpath('//emit/CRT')[0])->toBe('4');
    serConfig('simples', ['csosn' => '102']);
    expect((string) serXml()->xpath('//emit/CRT')[0])->toBe('1');
});

it('UC-NFTR-93 · natureza com cClassTrib de outro CST é erro na conferência', function () {
    $erros = fn (string $cst, string $classe) => array_values(array_filter(
        (new ConferenciaNaturezaService())->conferir(['nome' => 'Venda', 'tipo' => 'S', 'ibs' => ['on' => true, 'cst' => $cst, 'cClass' => $classe]], 'LP', []),
        fn ($a) => $a['nivel'] === 'erro' && str_contains($a['mensagem'], 'cClassTrib'),
    ));
    expect($erros('000', '000001'))->toBe([])
        ->and($erros('200', '200032'))->toBe([])
        ->and($erros('000', '200032'))->toHaveCount(1);
});

it('UC-NFTR-94 · a saúde fiscal aponta a regra sem código da reforma só no regime normal', function () {
    $regra = fn (string $ncm, ?string $classe, ?string $ate = null) => DB::table('nfe_fiscal_rules')->insertGetId([
        'business_id' => serBiz(), 'ncm' => $ncm, 'uf_origem' => 'SC', 'cfop' => '5102', 'cst' => '00', 'aliquota_icms' => 0.17, 'aliquota_pis' => 0,
        'aliquota_cofins' => 0, 'aliquota_ipi' => 0, 'c_class_trib' => $classe, 'cst_ibs' => $classe ? '000' : null, 'cst_cbs' => $classe ? '000' : null,
        'valida_ate' => $ate, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $falta = $regra('77071028', null);
    $regra('77071029', '000001');
    $regra('77071030', null, now()->subDay()->toDateString()); // versão antiga não conta
    $item = fn () => collect(app(SaudeFiscalService::class)->avaliar(serBiz())['itens'])->firstWhere('tipo', 'regra_sem_ibs_cbs');

    serConfig('lucro_presumido', ['cst' => '00']);
    expect($item()['ids'])->toBe([$falta])->and($item()['bloqueante'])->toBeFalse();
    serConfig('simples', ['csosn' => '102']);
    expect($item())->toBeNull();
});

it('UC-NFTR-95 · a saúde fiscal avisa a NFS-e sem a classificação da reforma, menos no MEI', function () {
    DB::table('nfse_provider_configs')->where('business_id', serBiz())->delete();
    $item = fn () => collect(app(SaudeFiscalService::class)->avaliar(serBiz())['itens'])->firstWhere('tipo', 'nfse_sem_ibs_cbs');
    serConfig('simples', ['csosn' => '102']);
    expect($item())->toBeNull(); // empresa sem NFS-e configurada
    DB::table('nfse_provider_configs')->insert(['business_id' => serBiz(), 'municipio_codigo_ibge' => '4218707', 'created_at' => now(), 'updated_at' => now()]);
    expect($item()['titulo'])->toContain('2027')->and($item()['bloqueante'])->toBeFalse();
    serConfig('mei', ['csosn' => '102']);
    expect($item())->toBeNull();
    serConfig('simples', ['csosn' => '102']);
    DB::table('nfse_provider_configs')->where('business_id', serBiz())->update(['ibscbs_cst' => '000', 'ibscbs_cclasstrib' => '000001', 'ibscbs_cindop' => '100301']);
    expect($item())->toBeNull();
});
