<?php

declare(strict_types=1);

// Onda 6 do roteiro Devolução V3.2 · NF-e de devolução de COMPRA (saída ao fornecedor, finNFe 4).
// Casos c1..c5 do protótipo devolucao-v3-2.html (ramo compra), UC-01..12 de compra.

use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\DevolucaoCompraService;
use Modules\NfeBrasil\Services\NfeService;

uses(Tests\TestCase::class);

/**
 * A devolução de compra é lida da NOTA DO FORNECEDOR (o XML da entrada): base, alíquotas e
 * valores proporcionais à quantidade devolvida, pela fração ACUMULADA em centavos (o que já voltou
 * em outra NF-e entra no "já"). Os valores esperados têm a conta à mão ao lado (REGRA MESTRE, 2º
 * caminho): parte = round(c × (já+agora)/q) − round(c × já/q).
 *
 * `montarDevolucaoCompra` não usa banco: os casos de conta rodam em qualquer driver. O caso que
 * monta o XML de saída (buildXml) lê `nfe_business_configs`: MySQL-only, como o NfeDevolucaoTest.
 */

const DC6_CNPJ_EMPRESA = '11222333000181'; // pii-allowlist (CNPJ fictício de documentação)
const DC6_CNPJ_FORNECEDOR = '11444777000161'; // pii-allowlist (CNPJ fictício de documentação)

/** Chave de 44 dígitos com a UF, o CNPJ do fornecedor e o número da nota nas posições do leiaute. */
function dc6Chave(string $cuf, int $nNF): string
{
    return $cuf . '2612' . DC6_CNPJ_FORNECEDOR . '55' . '001' . str_pad((string) $nNF, 9, '0', STR_PAD_LEFT) . '1' . '12345678' . '0';
}

/**
 * XML da nota do fornecedor (o que chega na entrada). Cada item:
 *   ['q', 'vun', 'vprod', 'vfrete'?, 'icms' => [grupo, [tag => valor]], 'ipi' => [vBC,pIPI,vIPI]?, 'pis' => [vBC,p,v]?, 'cofins' => [vBC,p,v]?]
 */
function dc6Xml(string $ufFornecedor, string $ufEmpresa, int $nNF, array $itens, string $ieFornecedor = '254998772'): string
{
    $cuf = ['SC' => '42', 'PR' => '41', 'SP' => '35'][$ufFornecedor] ?? '42';
    [$cMun, $xMun] = ['PR' => ['4106902', 'CURITIBA'], 'SP' => ['3550308', 'SAO PAULO']][$ufFornecedor] ?? ['4205407', 'FLORIANOPOLIS'];
    $chave = dc6Chave($cuf, $nNF);
    $dets = '';
    $vNF = 0.0;
    foreach (array_values($itens) as $i => $it) {
        $n = $i + 1;
        [$grupo, $campos] = $it['icms'];
        $icms = '';
        foreach ($campos as $tag => $valor) {
            $icms .= "<{$tag}>{$valor}</{$tag}>";
        }
        $frete = isset($it['vfrete']) ? '<vFrete>' . number_format($it['vfrete'], 2, '.', '') . '</vFrete>' : '';
        $ipi = isset($it['ipi'])
            ? '<IPI><cEnq>999</cEnq><IPITrib><CST>50</CST><vBC>' . $it['ipi'][0] . '</vBC><pIPI>' . $it['ipi'][1] . '</pIPI><vIPI>' . $it['ipi'][2] . '</vIPI></IPITrib></IPI>'
            : '';
        $pis = isset($it['pis'])
            ? '<PIS><PISAliq><CST>01</CST><vBC>' . $it['pis'][0] . '</vBC><pPIS>' . $it['pis'][1] . '</pPIS><vPIS>' . $it['pis'][2] . '</vPIS></PISAliq></PIS>'
            : '';
        $cofins = isset($it['cofins'])
            ? '<COFINS><COFINSAliq><CST>01</CST><vBC>' . $it['cofins'][0] . '</vBC><pCOFINS>' . $it['cofins'][1] . '</pCOFINS><vCOFINS>' . $it['cofins'][2] . '</vCOFINS></COFINSAliq></COFINS>'
            : '';
        $q = number_format($it['q'], 4, '.', '');
        $vun = number_format($it['vun'], 10, '.', '');
        $vprod = number_format($it['vprod'], 2, '.', '');
        $dets .= "<det nItem=\"{$n}\"><prod><cProd>F{$n}</cProd><cEAN>SEM GTIN</cEAN><xProd>INSUMO {$n}</xProd><NCM>39269090</NCM><CFOP>5101</CFOP>"
            . "<uCom>UN</uCom><qCom>{$q}</qCom><vUnCom>{$vun}</vUnCom><vProd>{$vprod}</vProd><cEANTrib>SEM GTIN</cEANTrib><uTrib>UN</uTrib>"
            . "<qTrib>{$q}</qTrib><vUnTrib>{$vun}</vUnTrib>{$frete}<indTot>1</indTot></prod>"
            . "<imposto><ICMS><{$grupo}>{$icms}</{$grupo}></ICMS>{$ipi}{$pis}{$cofins}</imposto></det>";
        $vNF += $it['vprod'] + ($it['vfrete'] ?? 0) + (float) ($it['ipi'][2] ?? 0);
    }

    return '<?xml version="1.0" encoding="UTF-8"?><nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><NFe><infNFe Id="NFe' . $chave . '" versao="4.00">'
        . "<ide><cUF>{$cuf}</cUF><natOp>VENDA</natOp><mod>55</mod><serie>1</serie><nNF>{$nNF}</nNF><dhEmi>2026-11-20T10:00:00-03:00</dhEmi><tpNF>1</tpNF></ide>"
        . '<emit><CNPJ>' . DC6_CNPJ_FORNECEDOR . '</CNPJ><xNome>FORNECEDOR TESTE LTDA</xNome><enderEmit><xLgr>RUA DO FORNECEDOR</xLgr><nro>10</nro><xBairro>CENTRO</xBairro>'
        . "<cMun>{$cMun}</cMun><xMun>{$xMun}</xMun><UF>{$ufFornecedor}</UF><CEP>88010000</CEP></enderEmit><IE>{$ieFornecedor}</IE><CRT>3</CRT></emit>"
        . '<dest><CNPJ>' . DC6_CNPJ_EMPRESA . "</CNPJ><xNome>EMPRESA TESTE</xNome><enderDest><UF>{$ufEmpresa}</UF></enderDest></dest>"
        . $dets
        . '<total><ICMSTot><vNF>' . number_format($vNF, 2, '.', '') . '</vNF></ICMSTot></total>'
        . '</infNFe></NFe><protNFe versao="4.00"><infProt><chNFe>' . $chave . '</chNFe><cStat>100</cStat></infProt></protNFe></nfeProc>';
}

function dc6Svc(): DevolucaoCompraService
{
    return new DevolucaoCompraService(new NfeService(\Mockery::mock(CertificadoService::class)));
}

function dc6Simples(): array
{
    return ['crt' => 1, 'simples' => true, 'lucro_real' => false, 'mei' => false, 'rotulo' => 'Simples Nacional'];
}

function dc6Presumido(): array
{
    return ['crt' => 3, 'simples' => false, 'lucro_real' => false, 'mei' => false, 'rotulo' => 'Lucro Presumido'];
}

function dc6Real(): array
{
    return ['crt' => 3, 'simples' => false, 'lucro_real' => true, 'mei' => false, 'rotulo' => 'Lucro Real'];
}

/** c1 · Simples, industrialização, não contribuinte do IPI, frete, SC→SC. */
function dc6C1Xml(): string
{
    return dc6Xml('SC', 'SC', 1001, [
        // 10 × 480,00 = 4.800,00 + frete 60,00 → base 4.860,00 × 17% = 826,20 · IPI 5% de 4.860 = 243,00
        ['q' => 10, 'vun' => 480, 'vprod' => 4800, 'vfrete' => 60,
            'icms' => ['ICMS00', ['orig' => 0, 'CST' => '00', 'modBC' => 3, 'vBC' => '4860.00', 'pICMS' => '17.00', 'vICMS' => '826.20']],
            'ipi' => ['4860.00', '5.00', '243.00']],
        // 8 × 90,00 = 720,00 (não volta)
        ['q' => 8, 'vun' => 90, 'vprod' => 720,
            'icms' => ['ICMS00', ['orig' => 0, 'CST' => '00', 'modBC' => 3, 'vBC' => '720.00', 'pICMS' => '17.00', 'vICMS' => '122.40']]],
        // 12 × 65,00 = 780,00 + frete 6,00 → base 786,00 × 17% = 133,62 · IPI 10% = 78,60
        ['q' => 12, 'vun' => 65, 'vprod' => 780, 'vfrete' => 6,
            'icms' => ['ICMS00', ['orig' => 0, 'CST' => '00', 'modBC' => 3, 'vBC' => '786.00', 'pICMS' => '17.00', 'vICMS' => '133.62']],
            'ipi' => ['786.00', '10.00', '78.60']],
    ]);
}

afterEach(function () {
    \Mockery::close();
});

// ── Regras puras ───────────────────────────────────────────────────────────────────────────────

it('Onda 6 · CFOP da devolução de compra pela finalidade, com e sem ST (protótipo cfopDev)', function () {
    expect(DevolucaoCompraService::cfopDevolucao('comercializacao', false, 1))->toBe('5202')
        ->and(DevolucaoCompraService::cfopDevolucao('comercializacao', true, 2))->toBe('6411')
        ->and(DevolucaoCompraService::cfopDevolucao('industrializacao', false, 2))->toBe('6201')
        ->and(DevolucaoCompraService::cfopDevolucao('industrializacao', true, 1))->toBe('5410')
        ->and(DevolucaoCompraService::cfopDevolucao('uso', false, 2))->toBe('6556')
        ->and(DevolucaoCompraService::cfopDevolucao('uso', true, 1))->toBe('5413')
        ->and(DevolucaoCompraService::cfopDevolucao('ativo', false, 1))->toBe('5553')
        ->and(DevolucaoCompraService::cfopDevolucao('servico', false, 1))->toBe('5210')
        ->and(DevolucaoCompraService::cfopDevolucao('comercializacao', false, 3))->toBe('7202')
        ->and(DevolucaoCompraService::cfopDevolucao('industrializacao', true, 3))->toBe('7201');
})->group('nfe', 'onda6-devolucao-compra');

it('Onda 6 · parâmetros fora da lista voltam ao padrão; itens_nota só com números válidos', function () {
    $p = DevolucaoCompraService::parametros(['finalidade' => 'hackeada', 'st_modo' => 'x', 'itens_nota' => ['12' => '3', 'a' => 2, '7' => 0]]);

    expect($p['finalidade'])->toBe('comercializacao')
        ->and($p['st_modo'])->toBe('outro')
        ->and($p['acessorios'])->toBeTrue()
        ->and($p['itens_nota'])->toBe([12 => 3])
        ->and($p['salvo'])->toBeTrue()
        ->and(DevolucaoCompraService::parametros(null)['salvo'])->toBeFalse();
})->group('nfe', 'onda6-devolucao-compra');

it('Onda 6 · regime: CRT 3 com config Lucro Real libera o estorno; CRT 1 é Simples', function () {
    expect(DevolucaoCompraService::regimeDe(3, 'lucro_real'))->toMatchArray(['simples' => false, 'lucro_real' => true, 'rotulo' => 'Lucro Real'])
        ->and(DevolucaoCompraService::regimeDe(3, ''))->toMatchArray(['simples' => false, 'lucro_real' => false, 'rotulo' => 'Lucro Presumido'])
        ->and(DevolucaoCompraService::regimeDe(1, 'lucro_real'))->toMatchArray(['simples' => true, 'lucro_real' => false]);
})->group('nfe', 'onda6-devolucao-compra');

// ── c1..c5 · a prévia bate com a conta à mão ───────────────────────────────────────────────────

it('UC-01 UC-05 UC-07 · c1 Simples, industrialização, IPI em impostoDevol, frete proporcional, já devolvido antes', function () {
    $m = dc6Svc()->montarDevolucaoCompra(
        dc6C1Xml(),
        [1 => 3, 3 => 4],
        [1 => 2],
        DevolucaoCompraService::parametros(['finalidade' => 'industrializacao', 'contribuinte_ipi' => false, 'acessorios' => true, 'motivo' => 'Mercadoria com defeito']),
        dc6Simples(),
        ['referencia' => 'item', 'ocorrencia_numero' => 'DC-0001'],
    );

    [$d1, $d3] = $m['dets'];
    // Item 1: já voltaram 2 de 10, agora 3 (acumulado 5).
    //   vProd  480000×5/10 − 480000×2/10 = 240000 − 96000 = 144000 → 1.440,00
    //   vFrete   6000×5/10 −   6000×2/10 =   3000 −  1200 =   1800 →    18,00
    //   vBC    486000 → 243000 − 97200 = 145800 → 1.458,00 · vICMS 82620 → 41310 − 16524 = 24786 → 247,86
    //   IPI    24300 → 12150 − 4860 = 7290 → 72,90 em impostoDevol, pDevol 3/10 = 30,00%
    expect($d1['cfop'])->toBe('5201')
        ->and($d1['icms']['cst_csosn'])->toBe('900')
        ->and($d1['vprod'])->toBe(1440.0)
        ->and($d1['vfrete'])->toBe(18.0)
        ->and($d1['icms']['vbc'])->toBe(1458.0)
        ->and($d1['icms']['vicms'])->toBe(247.86)
        ->and($d1['ipi_devol'])->toBe(['p_devol' => 30.0, 'v_ipi_devol' => 72.9])
        ->and($d1)->not->toHaveKey('ipi')
        ->and($d1['dfe_referenciado'])->toBe(['chave' => dc6Chave('42', 1001), 'n_item' => 1])
        ->and($d1['pis'])->toMatchArray(['cst' => '49', 'vpis' => 0.0]);
    // Item 3: 4 de 12 → vProd 260,00 · frete 600×4/12 = 200 → 2,00 · vBC 78600×4/12 = 26200 → 262,00
    //   vICMS 13362×4/12 = 4454 → 44,54 · IPI 7860×4/12 = 2620 → 26,20, pDevol 33,33%
    expect($d3['vprod'])->toBe(260.0)
        ->and($d3['vfrete'])->toBe(2.0)
        ->and($d3['icms']['vbc'])->toBe(262.0)
        ->and($d3['icms']['vicms'])->toBe(44.54)
        ->and($d3['ipi_devol'])->toBe(['p_devol' => 33.33, 'v_ipi_devol' => 26.2]);
    // Totais: vProd 1.700,00 · frete 20,00 · vBC 1.720,00 · ICMS 292,40 · IPI devolvido 99,10
    //   vNF = 1.700 + 20 + 99,10 = 1.819,10
    expect($m['total'])->toMatchArray(['v_prod' => 1700.0, 'v_frete' => 20.0, 'v_bc_icms' => 1720.0, 'v_icms' => 292.4, 'v_ipi_devol' => 99.1, 'v_ipi' => 0.0, 'v_nf' => 1819.1])
        ->and($m['id_dest'])->toBe(1)
        ->and($m['ind_final'])->toBe(0)
        ->and($m['nat_op'])->toBe('DEVOLUCAO DE COMPRA PARA INDUSTRIALIZACAO')
        ->and($m['devolucao_total'])->toBeFalse()
        ->and($m['ucs'])->toContain('UC-01', 'UC-05', 'UC-07')
        ->and($m['dest'])->toMatchArray(['cnpj' => DC6_CNPJ_FORNECEDOR, 'uf' => 'SC', 'ind_ie_dest' => '1'])
        ->and($m['inf_cpl'])->toContain('Devolucao parcial (ocorrencia DC-0001) referente a NF-e n 1001, serie 1, emitida em 20/11/2026')
        ->and($m['inf_cpl'])->toContain('Motivo: Mercadoria com defeito.')
        ->and($m['inf_cpl'])->toContain('optante pelo Simples Nacional')
        ->and($m['inf_cpl'])->toContain('ICMS destacado de R$ 292,40 sobre base de R$ 1.720,00')
        ->and($m['inf_cpl'])->toContain('IPI devolvido (vIPIDevol): R$ 99,10');
})->group('nfe', 'onda6-devolucao-compra');

it('UC-02 · c2 regime normal devolvendo compra do Simples: CSOSN 101 destaca o crédito, 102 sai sem valor', function () {
    $xml = dc6Xml('SC', 'SC', 1002, [
        // 40 × 22,90 = 916,00 · crédito 3,95% = 36,18
        ['q' => 40, 'vun' => 22.9, 'vprod' => 916, 'icms' => ['ICMSSN101', ['orig' => 0, 'CSOSN' => '101', 'pCredSN' => '3.95', 'vCredICMSSN' => '36.18']]],
        // 30 × 12,40 = 372,00 sem destaque
        ['q' => 30, 'vun' => 12.4, 'vprod' => 372, 'icms' => ['ICMSSN102', ['orig' => 0, 'CSOSN' => '102']]],
    ]);
    $m = dc6Svc()->montarDevolucaoCompra($xml, [1 => 20, 2 => 5], [], DevolucaoCompraService::parametros(['finalidade' => 'comercializacao']), dc6Presumido());

    [$d1, $d2] = $m['dets'];
    // Item 1: 20 de 40 → vProd 458,00 = vBC · vICMS 3618×20/40 = 1809 → 18,09 com pCredSN 3,95
    expect($d1['cfop'])->toBe('5202')
        ->and($d1['icms'])->toMatchArray(['cst_csosn' => '90', 'vbc' => 458.0, 'picms' => 3.95, 'vicms' => 18.09])
        // Item 2: 5 de 30 → 372×5/30 = 62,00, ICMS 90 sem base nem valor
        ->and($d2['vprod'])->toBe(62.0)
        ->and($d2['icms'])->toMatchArray(['cst_csosn' => '90', 'vbc' => 0.0, 'vicms' => 0.0]);
    expect($m['total'])->toMatchArray(['v_prod' => 520.0, 'v_bc_icms' => 458.0, 'v_icms' => 18.09, 'v_nf' => 520.0])
        ->and($m['ucs'])->toContain('UC-02')
        ->and($m['inf_cpl'])->not->toContain('Simples Nacional');
})->group('nfe', 'onda6-devolucao-compra');

it('UC-03 UC-07 · c3 contribuinte do IPI: grupo IPI proporcional, interestadual PR→SC', function () {
    $xml = dc6Xml('PR', 'SC', 1003, [
        // 12 × 189,00 = 2.268,00 + frete 36,00 → base 2.304,00 × 12% = 276,48 · IPI 9,75% = 224,64
        ['q' => 12, 'vun' => 189, 'vprod' => 2268, 'vfrete' => 36,
            'icms' => ['ICMS00', ['orig' => 0, 'CST' => '00', 'modBC' => 3, 'vBC' => '2304.00', 'pICMS' => '12.00', 'vICMS' => '276.48']],
            'ipi' => ['2304.00', '9.75', '224.64']],
    ]);
    $m = dc6Svc()->montarDevolucaoCompra($xml, [1 => 4], [], DevolucaoCompraService::parametros(['finalidade' => 'industrializacao', 'contribuinte_ipi' => true]), dc6Presumido());

    $d1 = $m['dets'][0];
    // 4 de 12: vProd 756,00 · frete 12,00 · vBC 768,00 · ICMS 27648×4/12 = 9216 → 92,16
    //   IPI vBC 768,00 · 22464×4/12 = 7488 → 74,88 · vNF 756 + 12 + 74,88 = 842,88
    expect($d1['cfop'])->toBe('6201')
        ->and($d1['icms'])->toMatchArray(['cst_csosn' => '00', 'vbc' => 768.0, 'picms' => 12.0, 'vicms' => 92.16])
        ->and($d1['ipi'])->toMatchArray(['cst' => '50', 'vbc' => 768.0, 'pipi' => 9.75, 'vipi' => 74.88])
        ->and($d1)->not->toHaveKey('ipi_devol');
    expect($m['total'])->toMatchArray(['v_prod' => 756.0, 'v_frete' => 12.0, 'v_ipi' => 74.88, 'v_ipi_devol' => 0.0, 'v_nf' => 842.88])
        ->and($m['id_dest'])->toBe(2)
        ->and($m['ucs'])->toContain('UC-03', 'UC-07');
})->group('nfe', 'onda6-devolucao-compra');

it('UC-04 UC-09 UC-10 · c4 Lucro Real com estorno de PIS/COFINS, ST destacado e ST retido em outras despesas', function () {
    $xml = dc6Xml('PR', 'SC', 1004, [
        // 50 × 14,80 = 740,00 · ICMS 12% = 88,80 · ST MVA 71,6% base 1.269,84 × 17% − 88,80 = 127,07 · PIS 12,21 · COFINS 56,24
        ['q' => 50, 'vun' => 14.8, 'vprod' => 740,
            'icms' => ['ICMS10', ['orig' => 0, 'CST' => '10', 'modBC' => 3, 'vBC' => '740.00', 'pICMS' => '12.00', 'vICMS' => '88.80',
                'modBCST' => 4, 'pMVAST' => '71.60', 'vBCST' => '1269.84', 'pICMSST' => '17.00', 'vICMSST' => '127.07']],
            'pis' => ['740.00', '1.65', '12.21'], 'cofins' => ['740.00', '7.60', '56.24']],
        // 20 × 54,00 = 1.080,00 · ST retido: base 1.620,00 × 17% = 275,40 − 129,60 = 145,80 · PIS 17,82 · COFINS 82,08
        ['q' => 20, 'vun' => 54, 'vprod' => 1080,
            'icms' => ['ICMS60', ['orig' => 0, 'CST' => '60', 'vBCSTRet' => '1620.00', 'pST' => '17.00', 'vICMSSubstituto' => '129.60', 'vICMSSTRet' => '145.80']],
            'pis' => ['1080.00', '1.65', '17.82'], 'cofins' => ['1080.00', '7.60', '82.08']],
    ]);
    $m = dc6Svc()->montarDevolucaoCompra($xml, [1 => 10, 2 => 6], [], DevolucaoCompraService::parametros(['finalidade' => 'comercializacao', 'st_modo' => 'outro', 'estorno_pis_cofins' => true]), dc6Real());

    [$d1, $d2] = $m['dets'];
    // Item 1: 10 de 50 (1/5): vProd 148,00 · vBC 148,00 · ICMS 17,76 · vBCST 126984/5 = 25396,8 → 253,97
    //   vICMSST 12707/5 = 2541,4 → 25,41 · PIS 1221/5 = 244,2 → 2,44 (base 148,00) · COFINS 5624/5 = 1124,8 → 11,25
    expect($d1['cfop'])->toBe('6411')
        ->and($d1['icms'])->toMatchArray(['cst_csosn' => '10', 'vbc' => 148.0, 'vicms' => 17.76, 'st_total' => 25.41])
        ->and($d1['icms']['xml'])->toMatchArray(['vBCST' => '253.97', 'vICMSST' => '25.41', 'pMVAST' => '71.60'])
        ->and($d1['pis'])->toBe(['cst' => '49', 'vbc' => 148.0, 'ppis' => 1.65, 'vpis' => 2.44])
        ->and($d1['cofins'])->toBe(['cst' => '49', 'vbc' => 148.0, 'pcofins' => 7.6, 'vcofins' => 11.25]);
    // Item 2: 6 de 20 (3/10): vProd 324,00 · vBCSTRet 486,00 · vICMSSubstituto 38,88 · vICMSSTRet 43,74 → vOutro 43,74
    //   PIS 1782×6/20 = 534,6 → 5,35 · COFINS 8208×6/20 = 2462,4 → 24,62
    expect($d2['cfop'])->toBe('6411')
        ->and($d2['icms']['cst_csosn'])->toBe('60')
        ->and($d2['icms']['xml'])->toMatchArray(['vBCSTRet' => '486.00', 'vICMSSubstituto' => '38.88', 'vICMSSTRet' => '43.74'])
        ->and($d2['voutro'])->toBe(43.74)
        ->and($d2['pis']['vpis'])->toBe(5.35)
        ->and($d2['cofins']['vcofins'])->toBe(24.62);
    // Totais: vProd 472,00 · vBC 148,00 · ICMS 17,76 · vBCST 253,97 · ST 25,41 · outras 43,74 · PIS 7,79 · COFINS 35,87
    //   vNF = 472 + 25,41 + 43,74 = 541,15
    expect($m['total'])->toMatchArray(['v_prod' => 472.0, 'v_bc_icms' => 148.0, 'v_icms' => 17.76, 'v_bc_st' => 253.97, 'v_st' => 25.41,
        'v_outro' => 43.74, 'st_ret_outras' => 43.74, 'v_pis' => 7.79, 'v_cofins' => 35.87, 'v_nf' => 541.15])
        ->and($m['ucs'])->toContain('UC-04', 'UC-09', 'UC-10')
        ->and($m['inf_cpl'])->toContain('ICMS-ST retido anteriormente de R$ 43,74 lancado em outras despesas')
        ->and($m['inf_cpl'])->toContain('Estorno de credito: PIS R$ 7,79 e COFINS R$ 35,87')
        ->and(array_column($m['alertas'], 'uc'))->toContain('UC-10');
})->group('nfe', 'onda6-devolucao-compra');

it('UC-04 · Lucro Real sem o estorno: PIS/COFINS CST 49 sem valor e o alerta da EFD', function () {
    $xml = dc6Xml('SC', 'SC', 1006, [
        ['q' => 10, 'vun' => 10, 'vprod' => 100, 'icms' => ['ICMS00', ['orig' => 0, 'CST' => '00', 'modBC' => 3, 'vBC' => '100.00', 'pICMS' => '17.00', 'vICMS' => '17.00']],
            'pis' => ['100.00', '1.65', '1.65'], 'cofins' => ['100.00', '7.60', '7.60']],
    ]);
    $m = dc6Svc()->montarDevolucaoCompra($xml, [1 => 10], [], DevolucaoCompraService::parametros(['estorno_pis_cofins' => false]), dc6Real());

    expect($m['dets'][0]['pis'])->toMatchArray(['cst' => '49', 'vpis' => 0.0])
        ->and($m['total']['v_pis'])->toBe(0.0)
        ->and($m['devolucao_total'])->toBeTrue()
        ->and($m['inf_cpl'])->toContain('Devolucao total')
        ->and(array_column($m['alertas'], 'titulo'))->toContain('Estorno de PIS/COFINS fora do documento.');
})->group('nfe', 'onda6-devolucao-compra');

it('UC-01 UC-05 UC-07 UC-12 · c5 uso e consumo SP→SC: indFinal 1, DIFAL da entrada só no texto', function () {
    $xml = dc6Xml('SP', 'SC', 1005, [
        // 6 × 142,00 = 852,00 + frete 24,00 · IPI 6,5% de 876 = 56,94 · ICMS 12% sobre 852 + 24 + 56,94 = 932,94 → 111,95
        ['q' => 6, 'vun' => 142, 'vprod' => 852, 'vfrete' => 24,
            'icms' => ['ICMS00', ['orig' => 0, 'CST' => '00', 'modBC' => 3, 'vBC' => '932.94', 'pICMS' => '12.00', 'vICMS' => '111.95']],
            'ipi' => ['876.00', '6.50', '56.94']],
    ]);
    $m = dc6Svc()->montarDevolucaoCompra($xml, [1 => 2], [], DevolucaoCompraService::parametros(['finalidade' => 'uso']), dc6Simples(), ['aliquota_interna' => 17.0]);

    $d1 = $m['dets'][0];
    // 2 de 6: vProd 284,00 · frete 8,00 · vBC 93294×2/6 = 31098 → 310,98 · ICMS 11195×2/6 = 3731,67 → 37,32
    //   IPI 5694×2/6 = 1898 → 18,98 em impostoDevol (33,33%) · vNF 284 + 8 + 18,98 = 310,98
    //   DIFAL da entrada: 93294 × (17 − 12)% = 4664,7 → 4665 → ×2/6 = 1555 → 15,55 (só no texto)
    expect($d1['cfop'])->toBe('6556')
        ->and($d1['icms'])->toMatchArray(['cst_csosn' => '900', 'vbc' => 310.98, 'vicms' => 37.32])
        ->and($d1['ipi_devol'])->toBe(['p_devol' => 33.33, 'v_ipi_devol' => 18.98]);
    expect($m['total'])->toMatchArray(['v_prod' => 284.0, 'v_frete' => 8.0, 'v_ipi_devol' => 18.98, 'difal' => 15.55, 'v_nf' => 310.98])
        ->and($m['ind_final'])->toBe(1)
        ->and($m['id_dest'])->toBe(2)
        ->and($m['ucs'])->toContain('UC-01', 'UC-05', 'UC-07', 'UC-12')
        ->and($m['inf_cpl'])->toContain('DIFAL recolhido na entrada, proporcional aos itens devolvidos: R$ 15,55');
})->group('nfe', 'onda6-devolucao-compra');

// ── Travas ─────────────────────────────────────────────────────────────────────────────────────

it('Onda 6 · recusa devolver mais do que a nota do fornecedor tem (com o que já voltou)', function () {
    dc6Svc()->montarDevolucaoCompra(dc6C1Xml(), [1 => 9], [1 => 2], DevolucaoCompraService::parametros(null), dc6Simples());
})->throws(RuntimeException::class, 'passa da quantidade da nota do fornecedor')->group('nfe', 'onda6-devolucao-compra');

it('Onda 6 · recusa item que não existe na nota do fornecedor', function () {
    dc6Svc()->montarDevolucaoCompra(dc6C1Xml(), [7 => 1], [], DevolucaoCompraService::parametros(null), dc6Simples());
})->throws(RuntimeException::class)->group('nfe', 'onda6-devolucao-compra');

it('UC-14 · exterior: CFOP 7202 e o UC marcado (a emissão recusa no plano)', function () {
    $xml = dc6Xml('EX', 'SC', 1007, [
        ['q' => 2, 'vun' => 100, 'vprod' => 200, 'icms' => ['ICMS41', ['orig' => 1, 'CST' => '41']]],
    ], '');
    $m = dc6Svc()->montarDevolucaoCompra($xml, [1 => 1], [], DevolucaoCompraService::parametros(null), dc6Presumido());

    expect($m['id_dest'])->toBe(3)
        ->and($m['dets'][0]['cfop'])->toBe('7202')
        ->and($m['ucs'])->toContain('UC-14', 'UC-06');
})->group('nfe', 'onda6-devolucao-compra');

it('UC-19 · ICMS desonerado na nota original volta proporcional com alerta', function () {
    $xml = dc6Xml('SC', 'SC', 1008, [
        ['q' => 4, 'vun' => 50, 'vprod' => 200, 'icms' => ['ICMS40', ['orig' => 0, 'CST' => '40', 'vICMSDeson' => '34.00', 'motDesICMS' => '9']]],
    ]);
    $m = dc6Svc()->montarDevolucaoCompra($xml, [1 => 1], [], DevolucaoCompraService::parametros(null), dc6Presumido());

    // 3400 × 1/4 = 850 → 8,50
    expect($m['dets'][0]['icms']['xml'])->toMatchArray(['vICMSDeson' => '8.50', 'motDesICMS' => '9'])
        ->and($m['ucs'])->toContain('UC-19', 'UC-06')
        ->and($m['total']['v_nf'])->toBe(50.0);
})->group('nfe', 'onda6-devolucao-compra');

// ── O XML de saída (buildXml real) ─────────────────────────────────────────────────────────────

it('UC-01 UC-05 · c1 no XML de saída: tpNF 1, finNFe 4, CFOP 5201, CSOSN 900, impostoDevol e DFeReferenciado', function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        test()->markTestSkipped('MySQL-only: buildXml lê nfe_business_configs.');
    }
    $biz = test()->seededTenant()->id;
    $m = dc6Svc()->montarDevolucaoCompra(dc6C1Xml(), [1 => 3, 3 => 4], [1 => 2],
        DevolucaoCompraService::parametros(['finalidade' => 'industrializacao']), dc6Simples(), ['referencia' => 'item', 'ocorrencia_numero' => 'DC-0001']);

    $svc = new NfeService(\Mockery::mock(CertificadoService::class));
    $business = (object) ['id' => $biz, 'cidade_id' => 0, 'regime' => 1, 'ambiente' => 2, 'numero_serie_nfe' => '1'];
    $emit = [
        'uf' => 'SC', 'cod_municipio' => '4205407', 'municipio' => 'FLORIANOPOLIS',
        'cnpj' => DC6_CNPJ_EMPRESA, 'razao_social' => 'EMPRESA TESTE DEVOLUCAO LTDA',
        'nome_fantasia' => 'TESTE', 'ie' => '255555555', 'crt' => 1,
        'logradouro' => 'RUA DE TESTE', 'numero_end' => '100', 'bairro' => 'CENTRO', 'cep' => '88010000', 'ambiente' => 2,
    ];
    $emissao = new NfeEmissao();
    $emissao->business_id = $biz;
    $emissao->modelo = '55';
    $emissao->serie = '1';
    $emissao->numero = 1;
    $dados = [
        'modelo' => '55', 'nat_op' => $m['nat_op'], 'fin_nfe' => 4, 'tp_nf' => 1, 'id_dest' => $m['id_dest'],
        'dest' => $m['dest'], 'dets' => $m['dets'], 'total' => $m['total'],
        'pag' => [['tpag' => '90', 'vpag' => 0]], 'inf_cpl' => $m['inf_cpl'],
    ];
    $rm = new ReflectionMethod(NfeService::class, 'buildXml');
    $rm->setAccessible(true);
    $xml = (string) $rm->invoke($svc, $business, $emissao, $dados, $emit);

    expect($xml)->toContain('<tpNF>1</tpNF>')
        ->and($xml)->toContain('<finNFe>4</finNFe>')
        ->and($xml)->toContain('<idDest>1</idDest>')
        ->and(substr_count($xml, '<CFOP>5201</CFOP>'))->toBe(2)
        ->and(substr_count($xml, '<CSOSN>900</CSOSN>'))->toBe(2)
        ->and($xml)->toContain('<pDevol>30.00</pDevol>')
        ->and($xml)->toContain('<vIPIDevol>72.90</vIPIDevol>')
        ->and($xml)->toContain('<DFeReferenciado>')
        ->and($xml)->toContain('<chaveAcesso>' . dc6Chave('42', 1001) . '</chaveAcesso>')
        ->and($xml)->toContain('<nItem>3</nItem>')
        ->and($xml)->toContain('<vICMS>292.40</vICMS>')
        ->and($xml)->toContain('<vIPIDevol>99.10</vIPIDevol>')
        ->and($xml)->toContain('<vNF>1819.10</vNF>')
        ->and($xml)->toContain('<CNPJ>' . DC6_CNPJ_FORNECEDOR . '</CNPJ>');
})->group('nfe', 'onda6-devolucao-compra');

it('UC-12 · c5 no XML de saída: indFinal 1 (uso e consumo) e CFOP 6556', function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        test()->markTestSkipped('MySQL-only: buildXml lê nfe_business_configs.');
    }
    $biz = test()->seededTenant()->id;
    $xmlFornecedor = dc6Xml('SP', 'SC', 1005, [
        ['q' => 6, 'vun' => 142, 'vprod' => 852, 'vfrete' => 24,
            'icms' => ['ICMS00', ['orig' => 0, 'CST' => '00', 'modBC' => 3, 'vBC' => '932.94', 'pICMS' => '12.00', 'vICMS' => '111.95']],
            'ipi' => ['876.00', '6.50', '56.94']],
    ]);
    $m = dc6Svc()->montarDevolucaoCompra($xmlFornecedor, [1 => 2], [], DevolucaoCompraService::parametros(['finalidade' => 'uso']), dc6Simples(), ['aliquota_interna' => 17.0]);

    $svc = new NfeService(\Mockery::mock(CertificadoService::class));
    $business = (object) ['id' => $biz, 'cidade_id' => 0, 'regime' => 1, 'ambiente' => 2, 'numero_serie_nfe' => '1'];
    $emit = [
        'uf' => 'SC', 'cod_municipio' => '4205407', 'municipio' => 'FLORIANOPOLIS',
        'cnpj' => DC6_CNPJ_EMPRESA, 'razao_social' => 'EMPRESA TESTE DEVOLUCAO LTDA',
        'nome_fantasia' => 'TESTE', 'ie' => '255555555', 'crt' => 1,
        'logradouro' => 'RUA DE TESTE', 'numero_end' => '100', 'bairro' => 'CENTRO', 'cep' => '88010000', 'ambiente' => 2,
    ];
    $emissao = new NfeEmissao();
    $emissao->business_id = $biz;
    $emissao->modelo = '55';
    $emissao->serie = '1';
    $emissao->numero = 1;
    $dados = [
        'modelo' => '55', 'nat_op' => $m['nat_op'], 'fin_nfe' => 4, 'tp_nf' => 1, 'id_dest' => $m['id_dest'], 'ind_final' => $m['ind_final'],
        'dest' => $m['dest'], 'dets' => $m['dets'], 'total' => $m['total'],
        'pag' => [['tpag' => '90', 'vpag' => 0]], 'inf_cpl' => $m['inf_cpl'],
    ];
    $rm = new ReflectionMethod(NfeService::class, 'buildXml');
    $rm->setAccessible(true);
    $xml = (string) $rm->invoke($svc, $business, $emissao, $dados, $emit);

    expect($xml)->toContain('<indFinal>1</indFinal>')
        ->and($xml)->toContain('<idDest>2</idDest>')
        ->and($xml)->toContain('<CFOP>6556</CFOP>')
        ->and($xml)->toContain('<vNF>310.98</vNF>')
        ->and($xml)->toContain('<vIPIDevol>18.98</vIPIDevol>');
})->group('nfe', 'onda6-devolucao-compra');
