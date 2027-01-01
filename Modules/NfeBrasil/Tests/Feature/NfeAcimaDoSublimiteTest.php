<?php

declare(strict_types=1);

// @covers-us US-NFE-002 — a empresa do Simples acima do sublimite (CRT 2) emite com CST também na nota que não é venda comum.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeOperacaoFiscal;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\DevolucaoCompraService;
use Modules\NfeBrasil\Services\DevolucaoService;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Operacoes\NotaDeOperacao;
use Modules\NfeBrasil\Services\Tributacao\ProdutoFiscalContext;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Empresa fictícia 98, valores redondos. O XML é conferido no esquema oficial; nada é assinado nem enviado. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: a configuração fiscal vem do schema real.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    foreach (['nfe_icms_uf', 'nfe_fiscal_rules', 'nfe_operacoes_fiscais', 'nfe_business_configs'] as $tabela) {
        DB::table($tabela)->where('business_id', $this->biz)->delete();
    }
    DB::table('nfe_business_configs')->insert(['business_id' => $this->biz, 'regime' => 'simples', 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5101', 'cst' => '00', 'aliquota_icms' => 0.17])]);
    $cidade = (int) (DB::table('cities')->value('id') ?? DB::table('cities')->insertGetId(['nome' => 'Tubarao', 'uf' => 'SC']));
    DB::table('cidades')->updateOrInsert(['id' => $cidade], ['descricao' => 'Tubarao', 'uf' => 'SC', 'officeimpresso_codigo' => 4218707, 'business_id' => $this->biz]);
    DB::table('business')->where('id', $this->biz)->update(['regime' => 2, 'cidade_id' => $cidade, 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA', // pii-allowlist (documento fictício)
        'ie' => '251040852', 'rua' => 'RUA B', 'numero' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000']);
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'SC']);
});

/** @return array{0:SimpleXMLElement,1:list<string>} */
function nasLer(string $xml): array
{
    $dom = new DOMDocument();
    $dom->loadXML($xml);
    libxml_use_internal_errors(true);
    $dom->schemaValidate(base_path('vendor/nfephp-org/sped-nfe/schemes/' . (str_contains($xml, 'DFeReferenciado') ? 'PL_010_V1' : 'PL_009_V4') . '/nfe_v4.00.xsd'));
    $erros = array_values(array_filter(array_map(fn ($e) => trim($e->message), libxml_get_errors()), fn ($e) => ! str_contains($e, 'Signature')));
    libxml_clear_errors();
    libxml_use_internal_errors(false);

    return [simplexml_load_string(str_replace(' xmlns="http://www.portalfiscal.inf.br/nfe"', '', $xml))->infNFe, $erros];
}

/** Nota do fornecedor com um item. @param array<string,string|int> $icms */
function nasFornecedor(string $grupo, array $icms, float $quantidade, float $unitario): string
{
    $tags = '';
    foreach ($icms as $tag => $valor) {
        $tags .= "<{$tag}>{$valor}</{$tag}>";
    }
    $chave = '42' . '2612' . '11444777000161' . '55' . '001' . '000001001' . '1' . '12345678' . '0'; // pii-allowlist (documento fictício)
    $total = number_format($quantidade * $unitario, 2, '.', '');

    return '<?xml version="1.0" encoding="UTF-8"?><nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><NFe><infNFe Id="NFe' . $chave . '" versao="4.00">'
        . '<ide><cUF>42</cUF><natOp>VENDA</natOp><mod>55</mod><serie>1</serie><nNF>1001</nNF><dhEmi>2026-11-20T10:00:00-03:00</dhEmi><tpNF>1</tpNF></ide>'
        . '<emit><CNPJ>11444777000161</CNPJ><xNome>FORNECEDOR TESTE LTDA</xNome><enderEmit><xLgr>RUA A</xLgr><nro>10</nro><xBairro>CENTRO</xBairro><cMun>4205407</cMun>' // pii-allowlist (documento fictício)
        . '<xMun>FLORIANOPOLIS</xMun><UF>SC</UF><CEP>88010000</CEP></enderEmit><IE>254998772</IE><CRT>3</CRT></emit>'
        . '<dest><CNPJ>11222333000181</CNPJ><xNome>EMPRESA TESTE</xNome><enderDest><UF>SC</UF></enderDest></dest>' // pii-allowlist (documento fictício)
        . "<det nItem=\"1\"><prod><cProd>F1</cProd><cEAN>SEM GTIN</cEAN><xProd>INSUMO</xProd><NCM>39269090</NCM><CFOP>5102</CFOP><uCom>UN</uCom><qCom>{$quantidade}</qCom>"
        . "<vUnCom>{$unitario}</vUnCom><vProd>{$total}</vProd><cEANTrib>SEM GTIN</cEANTrib><uTrib>UN</uTrib><qTrib>{$quantidade}</qTrib><vUnTrib>{$unitario}</vUnTrib><indTot>1</indTot></prod>"
        . "<imposto><ICMS><{$grupo}>{$tags}</{$grupo}></ICMS></imposto></det><total><ICMSTot><vNF>{$total}</vNF></ICMSTot></total></infNFe></NFe>"
        . "<protNFe versao=\"4.00\"><infProt><chNFe>{$chave}</chNFe><cStat>100</cStat></infProt></protNFe></nfeProc>";
}

/** Devolve o item inteiro ao fornecedor, até o XML. @return array{0:SimpleXMLElement,1:list<string>} */
function nasDevolver(int $biz, string $xml, float $quantidade, string $finalidade): array
{
    $nfe = new NfeService(\Mockery::mock(CertificadoService::class));
    $svc = new DevolucaoCompraService($nfe);
    $m = $svc->montarDevolucaoCompra($xml, [1 => $quantidade], [], DevolucaoCompraService::parametros(['finalidade' => $finalidade]), $svc->regimeDaEmpresa($biz, null));

    return nasLer($nfe->previaXml($biz, ['modelo' => '55', 'nat_op' => $m['nat_op'], 'fin_nfe' => 4, 'tp_nf' => 1, 'id_dest' => $m['id_dest'], 'dest' => $m['dest'], 'dets' => $m['dets'],
        'total' => $m['total'], 'pag' => [['tpag' => '90', 'vpag' => 0]], 'inf_cpl' => $m['inf_cpl']]));
}

it('UC-FNFE-139 · a devolução ao fornecedor repete o CST e o ICMS da nota dele, com e sem ST', function () {
    // 10 × 100,00 = 1.000,00 × 17% = 170,00
    [$n, $erros] = nasDevolver($this->biz, nasFornecedor('ICMS00', ['orig' => 0, 'CST' => '00', 'modBC' => 3, 'vBC' => '1000.00', 'pICMS' => '17.00', 'vICMS' => '170.00'], 10, 100), 10, 'ativo');
    expect($erros)->toBe([])
        ->and((string) $n->emit->CRT)->toBe('2')
        ->and((string) $n->det->prod->CFOP)->toBe('5553')
        ->and((string) $n->det->imposto->ICMS->ICMS00->vICMS)->toBe('170.00')
        ->and((string) $n->total->ICMSTot->vNF)->toBe('1000.00');

    // Com ST de 100,00 no preço do fornecedor: o CST 10 volta inteiro e a nota soma 1.100,00.
    [$n, $erros] = nasDevolver($this->biz, nasFornecedor('ICMS10', ['orig' => 0, 'CST' => '10', 'modBC' => 3, 'vBC' => '1000.00', 'pICMS' => '17.00', 'vICMS' => '170.00',
        'modBCST' => 4, 'vBCST' => '1588.24', 'pICMSST' => '17.00', 'vICMSST' => '100.00'], 10, 100), 10, 'comercializacao');
    expect($erros)->toBe([])
        ->and((string) $n->det->imposto->ICMS->ICMS10->vICMSST)->toBe('100.00')
        ->and((string) $n->total->ICMSTot->vST)->toBe('100.00')
        ->and((string) $n->total->ICMSTot->vNF)->toBe('1100.00');

    // No Simples comum (CRT 1) segue o CSOSN 900, como antes.
    DB::table('business')->where('id', $this->biz)->update(['regime' => 1]);
    [$n] = nasDevolver($this->biz, nasFornecedor('ICMS00', ['orig' => 0, 'CST' => '00', 'modBC' => 3, 'vBC' => '1000.00', 'pICMS' => '17.00', 'vICMS' => '170.00'], 10, 100), 10, 'ativo');
    expect((string) $n->det->imposto->ICMS->ICMSSN900->vICMS)->toBe('170.00');
});

it('UC-FNFE-139 · remessa sem venda sai com o CST da operação e o PIS do Simples', function () {
    FuncoesDoFiscal::definir($this->biz, ['operacoes']);
    $produto = EstoqueFixture::singleProduct($this->biz, false)->productId;
    DB::table('products')->where('id', $produto)->update(['ncm' => '49111090']);
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'created_by' => EstoqueFixture::userId($this->biz), 'type' => 'customer', 'name' => 'Oficina de Teste Ltda',
        'is_default' => 0, 'tax_number' => '99.888.777/0001-99', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', 'address_line_1' => 'Rua D', 'numero' => '5', // pii-allowlist (documento fictício)
        'neighborhood' => 'Centro', 'zip_code' => '88701000', 'created_at' => now(), 'updated_at' => now()]);
    $previa = fn () => nasLer(app(NotaDeOperacao::class)->previa($this->biz, ['pedido' => 'teste', 'operacao' => 'conserto_ida', 'contact_id' => $contato,
        'itens' => [['product_id' => $produto, 'quantidade' => 2, 'valor' => 50]]]));

    [$n, $erros] = $previa();
    expect($erros)->toBe([])
        ->and((string) $n->det->imposto->ICMS->ICMS40->CST)->toBe('50')
        ->and((string) $n->det->imposto->PIS->PISOutr->CST)->toBe('49')
        ->and((string) $n->total->ICMSTot->vNF)->toBe('100.00');

    DB::table('business')->where('id', $this->biz)->update(['regime' => 1]);
    [$n] = $previa();
    expect((string) $n->det->imposto->ICMS->ICMSSN102->CSOSN)->toBe('400');
});

it('UC-FNFE-139 · natureza com base reduzida calcula sobre a base reduzida', function () {
    // Venda de imobilizado: 10.000,00 com 80% de redução = base 2.000,00 × 12% = 240,00. Antes saía 1.200,00, sem base.
    $id = NfeOperacaoFiscal::withoutGlobalScopes()->insertGetId(['business_id' => $this->biz, 'slug' => 'tela-nas', 'nome' => 'Venda de imobilizado', 'finalidade' => 1, 'tipo' => 'saida',
        'ativa' => true, 'pede_nota_referenciada' => false, 'cfop' => '5551', 'cfop_interestadual' => '6551', 'padrao' => false, 'created_at' => now(), 'updated_at' => now(),
        'config_tela' => json_encode(['icms' => ['cst' => '20', 'csosn' => '900', 'origem' => 'fixa', 'p' => 12, 'red' => 80], 'pis' => ['cst' => '49', 'cstSN' => '49'], 'cofins' => ['cst' => '49', 'cstSN' => '49'], 'conferida_para' => ['SE']])]);

    $itens = (new NfeService(\Mockery::mock(CertificadoService::class)))->montarItensNfe(
        linhas: [['sell_line_id' => null, 'product_id' => null, 'cprod' => 'X', 'xprod' => 'VEICULO USADO', 'ncm' => '87038000', 'unidade' => 'UN', 'quantidade' => 1.0, 'valor_unitario' => 10000.0]],
        valorNota: 10000.0, frete: 0.0, ncmDefault: '49111090', motor: app(MotorTributarioService::class), businessId: $this->biz, ufOrigem: 'SC', ufDestino: 'SC', operacaoId: (int) $id, crtDaNota: 2,
    );
    expect($itens['dets'][0]['cfop'])->toBe('5551')
        ->and($itens['dets'][0]['icms']['cst_csosn'])->toBe('20')
        ->and($itens['total']['v_bc_icms'])->toBe(2000.0)
        ->and($itens['total']['v_icms'])->toBe(240.0)
        ->and($itens['total']['v_nf'])->toBe(10000.0);
});

/** Nota de venda da própria empresa, do tempo em que saía com CSOSN: um item por grupo, cada um com 2 × 50,00. @param list<string> $grupos */
function nasVendaDoSimples(int $biz, array $grupos, string $cfop = '5102'): NfeEmissao
{
    Storage::fake();
    Storage::fake('nfe_fiscal');
    $chave = '42' . '2612' . '11222333000181' . '55' . '001' . '000000123' . '1' . '00000123' . '0'; // pii-allowlist (documento fictício)
    $itens = '';
    foreach ($grupos as $i => $grupo) {
        $n = $i + 1;
        $itens .= "<det nItem=\"{$n}\"><prod><cProd>V{$n}</cProd><cEAN>SEM GTIN</cEAN><xProd>BANNER {$n}</xProd><NCM>49111090</NCM><CFOP>{$cfop}</CFOP><uCom>UN</uCom><qCom>2.0000</qCom>"
            . "<vUnCom>50.0000000000</vUnCom><vProd>100.00</vProd><cEANTrib>SEM GTIN</cEANTrib><uTrib>UN</uTrib><qTrib>2.0000</qTrib><vUnTrib>50.0000000000</vUnTrib><indTot>1</indTot></prod>"
            . "<imposto><ICMS>{$grupo}</ICMS><PIS><PISOutr><CST>49</CST><vBC>0.00</vBC><pPIS>0.0000</pPIS><vPIS>0.00</vPIS></PISOutr></PIS>"
            . '<COFINS><COFINSOutr><CST>49</CST><vBC>0.00</vBC><pCOFINS>0.0000</pCOFINS><vCOFINS>0.00</vCOFINS></COFINSOutr></COFINS></imposto></det>';
    }
    Storage::put('nfe-brasil/nas/origem.xml', '<?xml version="1.0" encoding="UTF-8"?><NFe xmlns="http://www.portalfiscal.inf.br/nfe"><infNFe Id="NFe' . $chave . '" versao="4.00">'
        . '<ide><mod>55</mod><serie>1</serie><nNF>123</nNF><dhEmi>2026-12-10T10:00:00-03:00</dhEmi></ide>'
        . '<emit><CNPJ>11222333000181</CNPJ><xNome>EMPRESA DE TESTE LTDA</xNome><enderEmit><UF>SC</UF></enderEmit><CRT>1</CRT></emit>' // pii-allowlist (documento fictício)
        . '<dest><CNPJ>99888777000199</CNPJ><xNome>CLIENTE TESTE</xNome><enderDest><xLgr>RUA C</xLgr><nro>3</nro><xBairro>CENTRO</xBairro><cMun>4218707</cMun><xMun>TUBARAO</xMun><UF>SC</UF>' // pii-allowlist (documento fictício)
        . '<CEP>88701000</CEP></enderDest><indIEDest>9</indIEDest></dest>' . $itens . '<total><ICMSTot><vNF>' . number_format(100 * count($grupos), 2, '.', '') . '</vNF></ICMSTot></total></infNFe></NFe>');

    return NfeEmissao::create(['business_id' => $biz, 'modelo' => '55', 'serie' => '1', 'numero' => 993001, 'chave_44' => $chave, 'status' => 'autorizada',
        'xml_path' => 'nfe-brasil/nas/origem.xml', 'valor_total' => 100 * count($grupos)]);
}

/** @param array<int,float> $quantidades @return array{0:SimpleXMLElement,1:list<string>} */
function nasDevolucaoDoCliente(int $biz, NfeEmissao $origem, array $quantidades): array
{
    $nfe = new NfeService(\Mockery::mock(CertificadoService::class));

    return nasLer($nfe->previaXml($biz, (new DevolucaoService($nfe))->dadosDaDevolucao($biz, (int) $origem->id, $quantidades)));
}

const NAS_SN102 = '<ICMSSN102><orig>0</orig><CSOSN>102</CSOSN></ICMSSN102>';

it('UC-FNFE-150 · o cliente devolve venda de antes do sublimite: sai com CST, sem ICMS que a venda não teve', function () {
    $origem = nasVendaDoSimples($this->biz, [
        NAS_SN102,
        '<ICMSSN102><orig>0</orig><CSOSN>400</CSOSN></ICMSSN102>',
        '<ICMSSN102><orig>0</orig><CSOSN>103</CSOSN></ICMSSN102>',
        '<ICMSSN101><orig>0</orig><CSOSN>101</CSOSN><pCredSN>2.5000</pCredSN><vCredICMSSN>2.50</vCredICMSSN></ICMSSN101>',
    ]);
    [$n, $erros] = nasDevolucaoDoCliente($this->biz, $origem, [1 => 1.0, 2 => 2.0, 3 => 2.0, 4 => 1.0]);

    expect($erros)->toBe([])
        ->and((string) $n->emit->CRT)->toBe('2')
        ->and($n->xpath('//CSOSN'))->toBe([])
        ->and((string) $n->det[0]->imposto->ICMS->ICMS90->CST)->toBe('90')
        ->and((float) $n->det[0]->imposto->ICMS->ICMS90->vICMS)->toBe(0.0)
        ->and((string) $n->det[1]->imposto->ICMS->ICMS40->CST)->toBe('41')
        ->and((string) $n->det[2]->imposto->ICMS->ICMS40->CST)->toBe('40')
        ->and((string) $n->det[3]->imposto->ICMS->ICMS90->CST)->toBe('90')
        // 50 + 100 + 100 + 50, sem imposto somado
        ->and((string) $n->total->ICMSTot->vBC)->toBe('0.00')
        ->and((string) $n->total->ICMSTot->vICMS)->toBe('0.00')
        ->and((string) $n->total->ICMSTot->vNF)->toBe('300.00')
        // metade dos 2,50 de crédito que a venda informou ao cliente
        ->and((string) $n->infAdic->infCpl)->toContain('CSOSN; ICMS informado com CST')->toContain('parte devolvida: 1,25.');
});

it('UC-FNFE-150 · o que a venda destacou volta pela fração: ST, ST retido e CSOSN 900, em duas devoluções que fecham a venda', function () {
    // Item 1, CSOSN 202: ST 13,61. Item 2, CSOSN 500: retido 7,01. Item 3, CSOSN 900: 100,00 × 17% = 17,00.
    $origem = nasVendaDoSimples($this->biz, [
        '<ICMSSN202><orig>0</orig><CSOSN>202</CSOSN><modBCST>4</modBCST><pMVAST>40.0000</pMVAST><vBCST>140.00</vBCST><pICMSST>17.0000</pICMSST><vICMSST>13.61</vICMSST></ICMSSN202>',
        '<ICMSSN500><orig>0</orig><CSOSN>500</CSOSN><vBCSTRet>140.00</vBCSTRet><pST>17.0000</pST><vICMSSubstituto>10.00</vICMSSubstituto><vICMSSTRet>7.01</vICMSSTRet></ICMSSN500>',
        '<ICMSSN900><orig>0</orig><CSOSN>900</CSOSN><modBC>3</modBC><vBC>100.00</vBC><pICMS>17.0000</pICMS><vICMS>17.00</vICMS></ICMSSN900>',
    ], '5403');
    $nfe = new NfeService(\Mockery::mock(CertificadoService::class));
    $svc = new DevolucaoService($nfe);

    [$a, $erros] = nasDevolucaoDoCliente($this->biz, $origem, [1 => 1.0, 2 => 1.0, 3 => 1.0]);
    NfeEmissao::create(['business_id' => $this->biz, 'modelo' => '55', 'serie' => '1', 'numero' => 993002, 'chave_44' => str_repeat('4', 44), 'status' => 'autorizada', 'valor_total' => 1,
        'metadata' => ['devolucao' => ['origem_id' => $origem->id, 'itens' => [1 => 1.0, 2 => 1.0, 3 => 1.0]]]]);
    [$b, $erros2] = nasLer($nfe->previaXml($this->biz, $svc->dadosDaDevolucao($this->biz, (int) $origem->id, [1 => 1.0, 2 => 1.0, 3 => 1.0])));

    expect([$erros, $erros2])->toBe([[], []])
        ->and((string) $a->det[1]->imposto->ICMS->ICMS60->CST)->toBe('60')
        ->and((string) $a->det[2]->imposto->ICMS->ICMS90->vICMS)->toBe('8.50')
        // 50 + 50 + 50 + ST 6,81 (metade de 13,61, arredondada)
        ->and((string) $a->total->ICMSTot->vST)->toBe('6.81')
        ->and((string) $a->total->ICMSTot->vNF)->toBe('156.81');

    // Segundo caminho: a soma das duas notas é a venda, centavo por centavo.
    $soma = fn (callable $campo) => round((float) $campo($a) + (float) $campo($b), 2);
    expect($soma(fn ($n) => $n->det[0]->imposto->ICMS->ICMS90->vICMSST))->toBe(13.61)
        ->and($soma(fn ($n) => $n->det[1]->imposto->ICMS->ICMS60->vICMSSTRet))->toBe(7.01)
        ->and($soma(fn ($n) => $n->total->ICMSTot->vICMS))->toBe(17.00)
        ->and($soma(fn ($n) => $n->total->ICMSTot->vNF))->toBe(313.61);
});

it('UC-FNFE-150 · no Simples comum e no regime normal nada muda', function () {
    $origem = nasVendaDoSimples($this->biz, [NAS_SN102]);

    DB::table('business')->where('id', $this->biz)->update(['regime' => 1]);
    [$n, $erros] = nasDevolucaoDoCliente($this->biz, $origem, [1 => 1.0]);
    expect($erros)->toBe([])
        ->and((string) $n->det->imposto->ICMS->ICMSSN102->CSOSN)->toBe('102')
        ->and((string) $n->infAdic->infCpl)->not->toContain('CSOSN');

    DB::table('business')->where('id', $this->biz)->update(['regime' => 3]);
    expect(fn () => nasDevolucaoDoCliente($this->biz, $origem, [1 => 1.0]))->toThrow(RuntimeException::class, 'o regime mudou');
});
