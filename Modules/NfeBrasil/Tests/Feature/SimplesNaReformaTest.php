<?php

declare(strict_types=1);

// @covers-us US-FISCAL-021 — IBS e CBS na nota do Simples (NT 2026.005), dentro do DAS ou por fora.

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Tributacao\ApuracaoDasService;
use Modules\NfeBrasil\Services\Tributacao\SimplesNaReforma;

uses(Tests\TestCase::class);

/**
 * REGRA MESTRE DE VALOR: cada valor sai do XML e da conta à mão escrita ao lado. O XML é conferido no esquema oficial
 * PL_010h. Empresa fictícia 98, Simples, nada vai à SEFAZ.
 */
function snrBiz(): int
{
    return test()->seededTenant()->id;
}

/** @param list<array<string,mixed>> $dets @param array<string,mixed> $nota */
function snrXml(string $dia, array $dets = [[]], array $nota = [], int $crt = 1): string
{
    test()->travelTo($dia . ' 10:00:00');
    $dets = array_map(fn (array $d) => array_replace(['cprod' => 'T1', 'xprod' => 'PRODUTO DE TESTE', 'ncm' => '49111090', 'cfop' => '5102', 'ucm' => 'UN',
        'qcom' => 1.0, 'vuncom' => 1000.0, 'vprod' => 1000.0, 'utrib' => 'UN', 'qtrib' => 1.0, 'vuntrib' => 1000.0, 'ind_tot' => 1,
        'icms' => ['cst_csosn' => '102', 'orig' => 0], 'pis' => ['cst' => '07', 'vbc' => 0, 'ppis' => 0, 'vpis' => 0],
        'cofins' => ['cst' => '07', 'vbc' => 0, 'pcofins' => 0, 'vcofins' => 0]], $d), $dets);
    $total = array_sum(array_column($dets, 'vprod')) - array_sum(array_column($dets, 'vdesc'));
    $e = new NfeEmissao();
    $e->forceFill(['business_id' => snrBiz(), 'modelo' => '55', 'serie' => '1', 'numero' => 1]);
    $xml = (string) (new ReflectionMethod(NfeService::class, 'buildXml'))->invoke(new NfeService(Mockery::mock(CertificadoService::class)),
        (object) ['id' => snrBiz(), 'cidade_id' => 0, 'regime' => $crt, 'ambiente' => 2, 'numero_serie_nfe' => '1', 'ncm_padrao' => '49111090'], $e, array_replace([
            'transaction_id' => null, 'nat_op' => 'VENDA DE MERCADORIA',
            'dest' => ['nome' => 'CLIENTE DE TESTE LTDA', 'cnpj' => '99888777000199', 'ind_ie_dest' => '9', 'logradouro' => 'RUA A', // pii-allowlist (CNPJ fictício)
                'numero' => '2', 'bairro' => 'CENTRO', 'municipio' => 'TUBARAO', 'cod_municipio' => '4218707', 'uf' => 'SC', 'cep' => '88701000'],
            'dets' => $dets, 'total' => ['v_prod' => array_sum(array_column($dets, 'vprod')), 'v_desc' => array_sum(array_column($dets, 'vdesc')), 'v_nf' => $total],
            'pag' => [['tpag' => '01', 'vpag' => $total]], 'valor_total' => $total,
        ], $nota), ['uf' => 'SC', 'cod_municipio' => '4218707', 'municipio' => 'TUBARAO', 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA', // pii-allowlist (CNPJ fictício)
            'nome_fantasia' => 'TESTE', 'ie' => '251040852', 'crt' => $crt, 'logradouro' => 'RUA B', 'numero_end' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000', 'ambiente' => 2]);

    $leiaute = (string) (new ReflectionMethod(NfeService::class, 'leiauteDoXml'))->invoke(null, $xml);
    $dom = new DOMDocument();
    $dom->loadXML($xml);
    libxml_use_internal_errors(true);
    $dom->schemaValidate(base_path("vendor/nfephp-org/sped-nfe/schemes/{$leiaute}/nfe_v4.00.xsd"));
    $erros = array_values(array_filter(array_map(fn ($x) => trim($x->message), libxml_get_errors()), fn ($m) => ! str_contains($m, 'Signature')));
    libxml_clear_errors();
    libxml_use_internal_errors(false);
    expect($erros)->toBe([]);

    return $xml;
}

function snrNota(string $xml): SimpleXMLElement
{
    return simplexml_load_string(str_replace(' xmlns="http://www.portalfiscal.inf.br/nfe"', '', $xml))->infNFe;
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: business e nfe_business_configs completos.');
    }
    DB::beginTransaction();
    DB::table('nfe_business_configs')->where('business_id', snrBiz())->delete();
});

afterEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        DB::rollBack();
    }
    Mockery::close();
});

it('UC-NFTR-101 · Simples em 01/03/2027: a nota mostra a parte do IBS e da CBS do DAS, e o total não muda', function () {
    // Receita de 500.000 no Anexo I: (500.000 × 9,50% − 13.860) ÷ 500.000 = 6,728%. CBS 15,33% e IBS 0,17% do DAS:
    // 6,728 × 0,1533 = 1,0314% e 6,728 × 0,0017 = 0,0114%. Item 1: 1.000,00 → 10,31 e 0,11. Item 2: 200,00 − 50,00 → 1,55 e 0,02.
    FuncoesDoFiscal::definir(snrBiz(), ['simples_2027'], ['simples_rbt12' => 500000.0]);
    $n = snrNota(snrXml('2027-03-01', [[], ['cprod' => 'T2', 'vuncom' => 200.0, 'vuntrib' => 200.0, 'vprod' => 200.0, 'vdesc' => 50.0]]));

    $g = $n->det[0]->imposto->IBSCBS;
    expect((string) $n->det[0]->prod->cAtivSN)->toBe('01')
        ->and([(string) $g->CST, (string) $g->cClassTrib])->toBe(['000', '000001'])
        ->and(isset($g->gIBSCBS))->toBeFalse()->and(isset($n->emit->tpRegimeIBSCBS))->toBeFalse()
        ->and([(string) $g->gTribSN->gIBSSN->pIBSSN, (string) $g->gTribSN->gIBSSN->vIBSSN])->toBe(['0.0114', '0.11'])
        ->and([(string) $g->gTribSN->gCBSSN->pCBSSN, (string) $g->gTribSN->gCBSSN->vCBSSN])->toBe(['1.0314', '10.31'])
        ->and((string) $n->det[1]->imposto->IBSCBS->gTribSN->gCBSSN->vCBSSN)->toBe('1.55')
        ->and([(string) $n->total->IBSCBSTot->gTribSN->vIBSSN, (string) $n->total->IBSCBSTot->gTribSN->vCBSSN])->toBe(['0.13', '11.86'])
        ->and((string) $n->total->ICMSTot->vNF)->toBe('1150.00')->and((string) $n->pag->detPag->vPag)->toBe('1150.00');
});

it('UC-NFTR-101 · desligada, antes da data ou fora da venda, a nota do Simples sai como sempre', function () {
    $sem = fn (string $xml) => ! str_contains($xml, 'IBSCBS') && ! str_contains($xml, 'cAtivSN');
    expect($sem(snrXml('2027-03-01')))->toBeTrue();
    FuncoesDoFiscal::definir(snrBiz(), ['simples_2027'], ['simples_rbt12' => 500000.0]);
    expect($sem(snrXml('2027-02-28')))->toBeTrue()
        ->and($sem(snrXml('2027-03-01', [['cfop' => '5915']], ['nat_op' => 'REMESSA PARA CONSERTO'])))->toBeTrue()
        ->and($sem(snrXml('2027-03-01', [['cfop' => '5152']], ['nat_op' => 'TRANSFERENCIA'])))->toBeTrue()
        ->and($sem(snrXml('2027-03-01', [[]], [], 2)))->toBeTrue(); // excesso de sublimite: a conta é outra
});

it('UC-NFTR-101 · sem a receita ou acima do sublimite não inventa percentual: a nota sai sem os campos e a venda avisa', function () {
    $dia = CarbonImmutable::parse('2027-03-01');
    FuncoesDoFiscal::definir(snrBiz(), ['simples_2027'], ['simples_rbt12' => 3600000.01]);
    expect(SimplesNaReforma::aliquotas(snrBiz(), $dia))->toBeNull()
        ->and(SimplesNaReforma::aviso(snrBiz(), $dia))->toContain('Peça ao contador')
        ->and(snrXml('2027-03-01'))->not->toContain('IBSCBS');
    FuncoesDoFiscal::definir(snrBiz(), ['simples_2027'], ['simples_rbt12' => 180000.0, 'simples_anexo' => 'II']);
    // Anexo II, 1ª faixa: 4,50% × 13,85% = 0,6233% (0,62325) e 4,50% × 0,15% = 0,0068% (0,00675).
    expect(SimplesNaReforma::aliquotas(snrBiz(), $dia))->toMatchArray(['cbs' => 0.6233, 'ibs' => 0.0068, 'anexo' => 'II'])
        ->and(SimplesNaReforma::aviso(snrBiz(), $dia))->toBeNull();
});

it('UC-NFTR-102 · Simples que optou por pagar por fora: a nota destaca o imposto cheio e diz o regime', function () {
    FuncoesDoFiscal::definir(snrBiz(), ['simples_por_fora']);
    $n = snrNota(snrXml('2027-03-01'));
    $g = $n->det[0]->imposto->IBSCBS;

    // Padrão de 2027: CBS 10,4% e IBS 0,05% + 0,05% sobre 1.000,00.
    expect((string) $n->emit->CRT)->toBe('1')->and((string) $n->emit->tpRegimeIBSCBS)->toBe('1')
        ->and((string) $n->det[0]->prod->cAtivSN)->toBe('01')->and(isset($g->gTribSN))->toBeFalse()
        ->and([(string) $g->gIBSCBS->vBC, (string) $g->gIBSCBS->gCBS->vCBS, (string) $g->gIBSCBS->vIBS])->toBe(['1000.00', '104.00', '1.00'])
        ->and((string) $n->total->IBSCBSTot->gCBS->vCBS)->toBe('104.00')
        ->and((string) $n->total->ICMSTot->vNF)->toBe('1000.00');
});

it('UC-NFTR-102 · dentro e por fora ao mesmo tempo é recusado', function () {
    expect(fn () => FuncoesDoFiscal::definir(snrBiz(), ['simples_2027', 'simples_por_fora']))->toThrow(InvalidArgumentException::class, 'Escolha uma das duas');
});

it('UC-DAS-06 · em 2027 a receita dos 12 meses para um mês antes, e a 6ª faixa é a da lei nova', function () {
    $das = new ApuracaoDasService();
    // Anexo I, 4.000.000: (4.000.000 × 18,90% − 378.000) ÷ 4.000.000 = 9,45%; até 2026, 19,00% → 9,55%.
    expect($das->calcular('I', 4000000, 100000, 2027)['das'])->toBe(9450.0)->and($das->calcular('I', 4000000, 100000, 2026)['das'])->toBe(9550.0)
        ->and($das->calcular('I', 500000, 50000, 2027))->toEqual($das->calcular('I', 500000, 50000));
    $janela = fn (string $mes) => array_intersect_key($das->apurar(snrBiz(), CarbonImmutable::parse($mes), 'I'), ['rbt12_de' => 1, 'rbt12_ate' => 1]);
    expect($janela('2026-12-01'))->toBe(['rbt12_de' => '2025-12-01', 'rbt12_ate' => '2026-11-30'])
        ->and($janela('2027-03-01'))->toBe(['rbt12_de' => '2026-02-01', 'rbt12_ate' => '2027-01-31']);
});
