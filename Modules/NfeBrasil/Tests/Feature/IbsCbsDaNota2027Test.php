<?php

declare(strict_types=1);

// @covers-us US-FISCAL-021 — alíquota do ano, parte do município, base e redução do IBS/CBS na nota do regime normal.

use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Exceptions\TributacaoNaoConfiguradaException;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeFiscalRule;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Tributacao\IbsCbsDoItem;

uses(Tests\TestCase::class);

/**
 * REGRA MESTRE DE VALOR: cada valor tem dois caminhos, a emissão (motor, item e XML) e a conta à mão
 * escrita ao lado. Nada vai à SEFAZ: o XML é montado e conferido no esquema oficial. Empresa fictícia 98,
 * regime normal, item de 1.000,00 (fictício). Fontes em IbsCbsDoItem e em Config/config.php.
 */

const IBS27_NCM = '77071027';

function ibs27Biz(): int
{
    return test()->seededTenant()->id;
}

/** Item calculado pela regra por NCM, como na emissão da venda. */
function ibs27Itens(array $regra, string $dia, string $ufDestino = 'SC', ?float $interna = null, ?bool $contribuinte = null): array
{
    test()->travelTo($dia . ' 10:00:00');
    DB::table('nfe_fiscal_rules')->where('business_id', ibs27Biz())->where('ncm', IBS27_NCM)->delete();
    DB::table('nfe_fiscal_rules')->insert(array_merge([
        'business_id' => ibs27Biz(), 'ncm' => IBS27_NCM, 'uf_origem' => 'SC', 'uf_destino' => null, 'cfop' => '5102',
        'cst' => '00', 'aliquota_icms' => 0.17, 'aliquota_pis' => 0.0065, 'aliquota_cofins' => 0.03, 'aliquota_ipi' => 0,
        'cst_pis' => '01', 'cst_cofins' => '01', 'cst_ibs' => '000', 'cst_cbs' => '000', 'c_class_trib' => '000001',
        'aliquota_ibs' => 0.001, 'aliquota_cbs' => 0.009, 'created_at' => now(), 'updated_at' => now(),
    ], $regra));

    return ibs27Servico()->montarItensNfe(
        linhas: [['sell_line_id' => null, 'product_id' => 1, 'cprod' => 'T1', 'xprod' => 'PRODUTO DE TESTE', 'ncm' => IBS27_NCM,
            'unidade' => 'UN', 'quantidade' => 1, 'valor_unitario' => 1000.0]],
        valorNota: 1000.0, frete: 0.0, ncmDefault: IBS27_NCM, motor: new MotorTributarioService(), businessId: ibs27Biz(),
        ufOrigem: 'SC', ufDestino: $ufDestino, internaDestino: $interna, destinatarioContribuinte: $contribuinte, crtEmitente: 3,
    );
}

function ibs27Servico(): NfeService
{
    return new NfeService(\Mockery::mock(CertificadoService::class));
}

function ibs27Xml(array $itens): string
{
    $nota = new NfeEmissao();
    $nota->forceFill(['business_id' => ibs27Biz(), 'modelo' => '55', 'serie' => '1', 'numero' => 1]);
    $m = new ReflectionMethod(NfeService::class, 'buildXml');

    return (string) $m->invoke(ibs27Servico(), (object) [
        'id' => ibs27Biz(), 'cidade_id' => 0, 'regime' => 3, 'ambiente' => 2, 'numero_serie_nfe' => '1', 'ncm_padrao' => IBS27_NCM,
    ], $nota, [
        'transaction_id' => null, 'nat_op' => 'VENDA DE MERCADORIA',
        'dest' => ['nome' => 'CLIENTE DE TESTE LTDA', 'cnpj' => '99888777000199', 'ind_ie_dest' => '9', 'logradouro' => 'RUA A',
            'numero' => '2', 'bairro' => 'CENTRO', 'municipio' => 'TUBARAO', 'cod_municipio' => '4218707', 'uf' => 'SC', 'cep' => '88701000'],
        'dets' => $itens['dets'], 'total' => $itens['total'], 'pag' => [['tpag' => '01', 'vpag' => 1000.0]],
        'valor_total' => 1000.0, 'inf_cpl' => 'Teste.',
    ], [
        'uf' => 'SC', 'cod_municipio' => '4218707', 'municipio' => 'TUBARAO', 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA',
        'nome_fantasia' => 'TESTE', 'ie' => '251040852', 'crt' => 3, 'logradouro' => 'RUA B', 'numero_end' => '1', 'bairro' => 'CENTRO',
        'cep' => '88701000', 'ambiente' => 2,
    ]);
}

/** O grupo IBSCBS do 1º item, já conferido no esquema oficial (só a assinatura pode faltar). */
function ibs27Grupo(string $xml): SimpleXMLElement
{
    $dom = new DOMDocument();
    $dom->loadXML($xml);
    libxml_use_internal_errors(true);
    $dom->schemaValidate(base_path('vendor/nfephp-org/sped-nfe/schemes/PL_010_V1/nfe_v4.00.xsd'));
    $erros = array_values(array_filter(array_map(fn ($e) => trim($e->message), libxml_get_errors()), fn ($e) => ! str_contains($e, 'Signature')));
    libxml_clear_errors();
    libxml_use_internal_errors(false);
    expect($erros)->toBe([]);

    return simplexml_load_string(str_replace(' xmlns="http://www.portalfiscal.inf.br/nfe"', '', $xml))->xpath('//det/imposto/IBSCBS')[0];
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: nfe_fiscal_rules e nfe_business_configs vêm de migrations do módulo.');
    }
    NfeFiscalRule::esquecerVersionamento();
    DB::beginTransaction();
    DB::table('nfe_business_configs')->where('business_id', ibs27Biz())->delete();
    DB::table('nfe_business_configs')->insert([
        'business_id' => ibs27Biz(), 'regime' => 'lucro_presumido', 'tributacao_default' => json_encode(['cfop' => '5102', 'cst' => '00']),
        'created_at' => now(), 'updated_at' => now(),
    ]);
});

afterEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        DB::rollBack();
    }
    \Mockery::close();
});

it('UC-NFTR-91 · em 2027 a nota leva a CBS do ano e o IBS dividido entre estado e município, sobre a base sem ICMS, PIS e COFINS', function () {
    // À mão, base: 1.000 − ICMS 170,00 − PIS 6,50 − COFINS 30,00 = 793,50.
    $g = ibs27Grupo(ibs27Xml($itens = ibs27Itens([], '2027-01-04')))->gIBSCBS;
    expect((string) $g->vBC)->toBe('793.50')
        ->and((float) $g->gIBSUF->pIBSUF)->toBe(0.05)
        ->and((string) $g->gIBSUF->vIBSUF)->toBe('0.40')      // 793,50 × 0,05% = 0,39675
        ->and((float) $g->gIBSMun->pIBSMun)->toBe(0.05)
        ->and((string) $g->gIBSMun->vIBSMun)->toBe('0.40')
        ->and((string) $g->vIBS)->toBe('0.80')                 // soma das duas partes
        ->and((float) $g->gCBS->pCBS)->toBe(10.4)
        ->and((string) $g->gCBS->vCBS)->toBe('82.52');         // 793,50 × 10,4% = 82,524
    expect($itens['total']['v_ibs'])->toBe(0.80)->and($itens['total']['v_cbs'])->toBe(82.52);

    // A mesma regra em 2026, ano de teste, não muda: base cheia e IBS só do estado.
    $g = ibs27Grupo(ibs27Xml(ibs27Itens([], '2026-12-28')))->gIBSCBS;
    expect((string) $g->vBC)->toBe('1000.00')
        ->and((float) $g->gIBSUF->pIBSUF)->toBe(0.1)
        ->and((string) $g->vIBS)->toBe('1.00')                 // 1.000 × 0,1%
        ->and((float) $g->gIBSMun->pIBSMun)->toBe(0.0)
        ->and((string) $g->gCBS->vCBS)->toBe('9.00');          // 1.000 × 0,9%
});

it('UC-NFTR-86 · com redução, a nota leva a alíquota cheia e a redução no grupo próprio', function () {
    // 0,04% e 0,36% digitados em 2026 = o padrão de 2026 com 60% de redução.
    $regra = ['cst_ibs' => '200', 'cst_cbs' => '200', 'c_class_trib' => '200032', 'aliquota_ibs' => 0.0004, 'aliquota_cbs' => 0.0036];
    $g = ibs27Grupo(ibs27Xml(ibs27Itens($regra, '2027-01-04')))->gIBSCBS;
    foreach (['gIBSUF' => ['pIBSUF', 0.05, 0.02, 'vIBSUF', '0.16'], 'gIBSMun' => ['pIBSMun', 0.05, 0.02, 'vIBSMun', '0.16'],
        'gCBS' => ['pCBS', 10.4, 4.16, 'vCBS', '33.01']] as $grupo => [$p, $cheia, $efetiva, $v, $valor]) {
        // À mão: 793,50 × 0,02% = 0,1587 · 793,50 × 4,16% = 33,0096
        expect((float) $g->{$grupo}->{$p})->toBe($cheia)
            ->and((float) $g->{$grupo}->gRed->pRedAliq)->toBe(60.0)
            ->and((float) $g->{$grupo}->gRed->pAliqEfet)->toBe($efetiva)
            ->and((string) $g->{$grupo}->{$v})->toBe($valor);
    }
});

it('UC-NFTR-87 · imunidade e isenção vão só com o código, sem base nem valor', function (string $cst, string $classe) {
    $itens = ibs27Itens(['cst_ibs' => $cst, 'cst_cbs' => $cst, 'c_class_trib' => $classe, 'aliquota_ibs' => 0, 'aliquota_cbs' => 0], '2027-01-04');
    $g = ibs27Grupo(ibs27Xml($itens));
    expect((string) $g->CST)->toBe($cst)
        ->and((string) $g->cClassTrib)->toBe($classe)
        ->and(isset($g->gIBSCBS))->toBeFalse()
        ->and($itens['total']['v_cbs'])->toBe(0.0);
})->with([['410', '410004'], ['400', '400001']]);

it('UC-NFTR-88 · só o padrão de um ano acompanha o ano da nota; alíquota própria fica como digitada e ano sem CBS recusa', function () {
    // 0,1% e 8,8% não é o padrão de ano nenhum: fica, com o IBS dividido na proporção do ano.
    $g = ibs27Grupo(ibs27Xml(ibs27Itens(['aliquota_cbs' => 0.088], '2027-01-04')))->gIBSCBS;
    expect((float) $g->gCBS->pCBS)->toBe(8.8)
        ->and((string) $g->gCBS->vCBS)->toBe('69.83')           // 793,50 × 8,8% = 69,828
        ->and((float) $g->gIBSUF->pIBSUF)->toBe(0.05);

    // Metade do padrão com CST 000 não é redução: também fica como digitada.
    expect(IbsCbsDoItem::digitada('000', 0.0005, 0.0045, 2027, fn ($m) => new RuntimeException($m)))
        ->toBe(['uf' => 0.00025, 'mun' => 0.00025, 'cbs' => 0.0045, 'red' => 0.0]);

    // 2028 ainda não tem CBS: a nota para com o motivo, em vez de sair com alíquota errada.
    expect(fn () => ibs27Itens([], '2028-01-03'))->toThrow(TributacaoNaoConfiguradaException::class, 'a CBS de 2028 ainda não tem alíquota');
});

it('UC-NFTR-89 · a base tira só o que a nota destaca: DIFAL e FCP saem, ICMS de item isento e PIS sem tributo não', function () {
    // Venda SC→PR a não contribuinte: ICMS 12% = 120,00 · DIFAL 1.000 × (19,5% − 12%) = 75,00 · FCP 2% = 20,00 · PIS 6,50 · COFINS 30,00.
    $i = ibs27Itens(['cfop' => '6102', 'aliquota_icms' => 0.12, 'fcp' => 0.02], '2027-01-04', 'PR', 0.195, false);
    expect($i['dets'][0]['ibscbs']['vbc'])->toBe(748.5);         // 1.000 − 120 − 75 − 20 − 6,50 − 30

    // CST 40 (isento) e PIS/COFINS 06 (alíquota zero): nada destacado, base cheia mesmo com alíquota escrita na regra.
    $i = ibs27Itens(['cst' => '40', 'cst_pis' => '06', 'cst_cofins' => '06'], '2027-01-04');
    expect($i['dets'][0]['ibscbs']['vbc'])->toBe(1000.0);
});

it('UC-NFTR-90 · a devolução lê da nota de origem as duas partes do IBS, a alíquota cheia e a redução', function () {
    $regra = ['cst_ibs' => '200', 'cst_cbs' => '200', 'c_class_trib' => '200032', 'aliquota_ibs' => 0.0004, 'aliquota_cbs' => 0.0036];
    $dom = new DOMDocument();
    $dom->loadXML(ibs27Xml(ibs27Itens($regra, '2027-01-04')));
    $grupo = $dom->getElementsByTagName('IBSCBS')->item(0);
    // Devolve metade: a proporção vai nos valores, nunca nas alíquotas.
    $metade = fn (string $v): int => (int) round((float) $v * 100 / 2);
    expect(IbsCbsDoItem::doXml($grupo, $metade))->toBe([
        'base' => 396.75, 'p_uf' => 0.0005, 'p_mun' => 0.0005, 'p_cbs' => 0.104, 'red' => 0.6, 'v_uf' => 0.08, 'v_mun' => 0.08,
    ]);
});

it('UC-NFTR-99 · PIS e Cofins saem até 28/02/2027 e somem em 01/03/2027, sem mexer na regra gravada', function () {
    // À mão, item de 1.000,00 com ICMS de 17%, PIS 0,65% e Cofins 3%:
    //   até 28/02: PIS 6,50 e Cofins 30,00; base do IBS e da CBS = 1.000 - 170 - 6,50 - 30 = 793,50.
    //   de 01/03:  PIS e Cofins zero;       base = 1.000 - 170 = 830,00; CBS 10,4% = 86,32; IBS 0,05% + 0,05% = 0,42 e 0,42 (0,415 arredondado).
    $total = fn (string $dia) => ibs27Itens([], $dia)['total'];
    $det = fn (string $dia) => ibs27Itens([], $dia)['dets'][0];

    $antes = $det('2027-02-28');
    expect($antes['pis'])->toMatchArray(['cst' => '01', 'vpis' => 6.5])->and($antes['cofins'])->toMatchArray(['cst' => '01', 'vcofins' => 30.0])
        ->and((float) $antes['ibscbs']['vbc'])->toBe(793.5);

    $depois = $det('2027-03-01');
    expect($depois['pis'])->toMatchArray(['cst' => '08', 'vbc' => 0.0, 'ppis' => 0.0, 'vpis' => 0.0])
        ->and($depois['cofins'])->toMatchArray(['cst' => '08', 'vbc' => 0.0, 'pcofins' => 0.0, 'vcofins' => 0.0])
        ->and((float) $depois['ibscbs']['vbc'])->toBe(830.0)
        ->and((float) $depois['ibscbs']['valor_cbs'])->toBe(86.32)
        ->and($total('2027-03-01'))->toMatchArray(['v_pis' => 0.0, 'v_cofins' => 0.0, 'v_icms' => 170.0]);

    // CST que já não tributava fica como o cadastro diz; a regra gravada não muda.
    expect(ibs27Itens(['cst_pis' => '06', 'cst_cofins' => '06', 'aliquota_pis' => 0, 'aliquota_cofins' => 0], '2027-03-01')['dets'][0]['pis']['cst'])->toBe('06');
    $xml = ibs27Xml(ibs27Itens([], '2027-03-01'));
    expect($xml)->toContain('<PISNT><CST>08</CST></PISNT>')->toContain('<COFINSNT><CST>08</CST></COFINSNT>')
        ->and((float) DB::table('nfe_fiscal_rules')->where('business_id', ibs27Biz())->where('ncm', IBS27_NCM)->value('aliquota_cofins'))->toBe(0.03);
});

it('UC-NFTR-100 · em janeiro e fevereiro a CBS e o IBS aparecem na nota e não entram em nenhum total', function (string $dia) {
    $xml = ibs27Xml(ibs27Itens([], $dia));
    expect((string) ibs27Grupo($xml)->gIBSCBS->gCBS->vCBS)->toBe('82.52'); // destacada, e o XML passa no esquema oficial
    $n = simplexml_load_string(str_replace(' xmlns="http://www.portalfiscal.inf.br/nfe"', '', $xml))->infNFe;

    // À mão: item de 1.000,00, sem frete, desconto, ST ou IPI. O total é 1.000,00 com ou sem o destaque.
    expect((string) $n->total->ICMSTot->vNF)->toBe('1000.00')
        ->and((string) $n->pag->detPag->vPag)->toBe('1000.00')
        ->and((string) $n->total->IBSCBSTot->gCBS->vCBS)->toBe('82.52')
        ->and($xml)->not->toContain('<vNFTot>')->not->toContain('<vItem>');
})->with(['2027-01-01', '2027-01-15', '2027-02-28']);

it('UC-NFTR-100 · o total com IBS e CBS só vai na nota quando a SEFAZ passa a exigir, em cada ambiente', function () {
    // O que a biblioteca monta quando o relógio é 2027: 1.000,00 + 82,52 + 0,80 = 1.083,32. Com esse total e o
    // pagamento de 1.000,00 a SEFAZ recusa a NFC-e (865, regra YA03-10); sem o campo, a regra não se aplica.
    $nota = fn (string $dia, int $amb) => "<x><dhEmi>{$dia}T10:00:00-03:00</dhEmi><tpAmb>{$amb}</tpAmb><vItem>1083.32</vItem><vNF>1000.00</vNF><vNFTot>1083.32</vNFTot></x>";
    $m = new ReflectionMethod(NfeService::class, 'semTotalDaReforma');
    $sai = fn (string $dia, int $amb = 1) => ! str_contains((string) $m->invoke(null, $nota($dia, $amb)), '1083.32');
    expect(array_map($sai, ['2026-12-31', '2027-01-01', '2027-02-28', '2027-03-01', '2027-04-25', '2027-04-26']))->toBe([false, true, true, true, true, false])
        ->and([$sai('2027-03-28', 2), $sai('2027-03-29', 2)])->toBe([true, false])
        ->and($m->invoke(null, $nota('2027-01-01', 1)))->toContain('<vNF>1000.00</vNF>');
});

it('UC-NFTR-99 · a data da virada mora num lugar só', function () {
    config(['nfebrasil.pis_cofins_ate' => '2027-04-30']);
    expect(ibs27Itens([], '2027-04-30')['dets'][0]['pis']['vpis'])->toBe(6.5)
        ->and(ibs27Itens([], '2027-05-01')['dets'][0]['pis']['vpis'])->toBe(0.0);
});

it('UC-NFTR-100 · a venda a prazo de janeiro cobra o valor da venda, e o Financeiro não muda', function () {
    test()->travelTo('2027-01-15 10:00:00');
    $biz = ibs27Biz();
    $user = \Tests\Support\EstoqueFixture::userId($biz);
    \Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal::definir($biz, ['parcelas']);
    $itens = ibs27Itens([], '2027-01-15');
    $venda = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => DB::table('business_locations')->where('business_id', $biz)->value('id'),
        'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'invoice_no' => 'CBS-1', 'transaction_date' => now(), 'total_before_tax' => 1000,
        'final_total' => 1000, 'created_by' => $user, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    foreach ([1 => '2027-02-15', 2 => '2027-03-15'] as $n => $vence) {
        DB::table('fin_titulos')->insert(['business_id' => $biz, 'numero' => "CBS-{$n}", 'tipo' => 'receber', 'status' => 'aberto', 'valor_total' => 500,
            'valor_aberto' => 500, 'moeda' => 'BRL', 'emissao' => '2027-01-15', 'vencimento' => $vence, 'competencia_mes' => '2027-01', 'origem' => 'venda',
            'origem_id' => $venda, 'parcela_numero' => $n, 'parcela_total' => 2, 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
    }
    $retrato = fn () => [
        (float) DB::table('transactions')->where('id', $venda)->value('final_total'),
        DB::table('fin_titulos')->where('business_id', $biz)->orderBy('id')->get(['tipo', 'valor_total', 'valor_aberto'])->toArray(),
        DB::table('transactions')->where('business_id', $biz)->count(),
    ];
    $antes = $retrato();

    $cobranca = \Modules\NfeBrasil\Services\Venda\ComplementosDaNota::cobranca(DB::table('transactions')->find($venda), [['tpag' => '15', 'vpag' => 1000.0, 'indpag' => 1]]);
    ibs27Xml($itens);
    expect((float) $cobranca['total'])->toBe(1000.0)
        ->and(array_map(floatval(...), array_column($cobranca['parcelas'], 'valor')))->toBe([500.0, 500.0])
        ->and((float) $itens['total']['v_nf'])->toBe(1000.0)
        ->and($retrato())->toEqual($antes); // nem conta a pagar nova, nem valor da venda, nem parcela
});
