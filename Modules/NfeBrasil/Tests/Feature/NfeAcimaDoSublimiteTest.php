<?php

declare(strict_types=1);

// @covers-us US-NFE-002 — a empresa do Simples acima do sublimite (CRT 2) emite com CST também na nota que não é venda comum.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeOperacaoFiscal;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\DevolucaoCompraService;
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
