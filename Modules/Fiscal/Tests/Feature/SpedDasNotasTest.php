<?php

declare(strict_types=1);

// @covers-us US-FISCAL-016 · US-FISCAL-017 — EFD-ICMS/IPI lida das notas autorizadas.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Fiscal\Services\ConferenciaSpedService;
use Modules\Fiscal\Services\SpedDasNotasService;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** REGRA MESTRE DE VALOR: cada linha do arquivo é conferida com a conta à mão escrita ao lado. Empresa fictícia 98. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: notas, compras e produtos vêm do schema real.');
    }
    Storage::fake('local');
    Storage::fake('nfe_fiscal');
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    $this->travelTo('2026-12-10 10:00:00');
    DB::table('nfe_emissoes')->where('business_id', $this->biz)->delete();
    DB::table('nfe_dfe_recebidos')->where('business_id', $this->biz)->delete();
    DB::table('transactions')->where('business_id', $this->biz)->where('type', 'purchase')->delete();
    $cidade = (int) (DB::table('cities')->value('id') ?? DB::table('cities')->insertGetId(['nome' => 'Tubarao', 'uf' => 'SC']));
    DB::table('cidades')->updateOrInsert(['id' => $cidade], ['descricao' => 'Tubarao', 'uf' => 'SC', 'officeimpresso_codigo' => 4218707, 'business_id' => $this->biz]);
    DB::table('business')->where('id', $this->biz)->update(['cnpj' => '11222333000181', 'ie' => '251040852', 'razao_social' => 'EMPRESA DE TESTE LTDA', // pii-allowlist (documento fictício)
        'cidade_id' => $cidade, 'rua' => 'RUA B', 'numero' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000']);
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'SC']);
    DB::table('nfe_business_configs')->updateOrInsert(['business_id' => $this->biz], ['regime' => 'lucro_presumido', 'tributacao_default' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    FuncoesDoFiscal::definir($this->biz, ['sped_das_notas'], ['sped_cod_receita' => '1449']);
});

/** @param list<array<string,mixed>> $itens @param array<string,mixed> $o */
function sdnXml(int $n, array $itens, array $o = []): string
{
    $o += ['mod' => '55', 'tpNF' => '1', 'uf' => 'SC', 'emit' => '11222333000181', 'dest' => '99888777000199', 'amb' => '1', 'data' => '2026-11-15']; // pii-allowlist (CNPJ fictício)
    $m = fn (float $v): string => number_format($v, 2, '.', '');
    $t = array_fill_keys(['vBC', 'vICMS', 'vBCST', 'vST', 'vFCPST', 'vProd', 'vFrete', 'vSeg', 'vDesc', 'vOutro', 'vIPI', 'vPIS', 'vCOFINS', 'vICMSUFDest', 'vICMSUFRemet', 'vFCPUFDest'], 0.0);
    $det = '';
    foreach ($itens as $k => $i) {
        $i += ['cfop' => '5102', 'cst' => '00', 'vProd' => 0, 'vDesc' => 0, 'vFrete' => 0, 'vBC' => 0, 'pICMS' => 0, 'vICMS' => 0, 'vBCST' => 0, 'vICMSST' => 0, 'vIPI' => 0, 'difal' => 0, 'pis' => 0, 'cofins' => 0];
        $icms = isset($i['csosn']) ? "<ICMSSN102><orig>0</orig><CSOSN>{$i['csosn']}</CSOSN></ICMSSN102>"
            : "<ICMS{$i['cst']}><orig>0</orig><CST>{$i['cst']}</CST><vBC>{$m($i['vBC'])}</vBC><pICMS>{$m($i['pICMS'])}</pICMS><vICMS>{$m($i['vICMS'])}</vICMS>"
                . ($i['vICMSST'] > 0 ? "<vBCST>{$m($i['vBCST'])}</vBCST><pICMSST>17.00</pICMSST><vICMSST>{$m($i['vICMSST'])}</vICMSST>" : '') . "</ICMS{$i['cst']}>";
        $ipi = $i['vIPI'] > 0 ? "<IPI><IPITrib><CST>50</CST><vBC>{$m($i['vProd'])}</vBC><pIPI>5.00</pIPI><vIPI>{$m($i['vIPI'])}</vIPI></IPITrib></IPI>" : '';
        $det .= '<det nItem="' . ($k + 1) . "\"><prod><cProd>F{$k}</cProd><xProd>Item de teste | {$k}</xProd><NCM>39206219</NCM><CFOP>{$i['cfop']}</CFOP><uCom>un</uCom><qCom>2.0000</qCom>"
            . "<vProd>{$m($i['vProd'])}</vProd><vFrete>{$m($i['vFrete'])}</vFrete><vDesc>{$m($i['vDesc'])}</vDesc></prod><imposto><ICMS>{$icms}</ICMS>{$ipi}</imposto></det>";
        foreach (['vProd', 'vDesc', 'vFrete', 'vBC', 'vICMS', 'vBCST', 'vIPI'] as $c) {
            $t[$c] += $i[$c];
        }
        $t['vST'] += $i['vICMSST'];
        $t['vICMSUFDest'] += $i['difal'];
        $t['vPIS'] += $i['pis'];
        $t['vCOFINS'] += $i['cofins'];
    }
    $t['vNF'] = $t['vProd'] - $t['vDesc'] + $t['vFrete'] + $t['vST'] + $t['vIPI'];
    $tot = implode('', array_map(fn ($c, $v) => "<{$c}>{$m($v)}</{$c}>", array_keys($t), $t));
    $chave = sdnChave($n);

    return "<nfeProc xmlns=\"http://www.portalfiscal.inf.br/nfe\"><NFe><infNFe Id=\"NFe{$chave}\"><ide><mod>{$o['mod']}</mod><serie>1</serie><nNF>{$n}</nNF><dhEmi>{$o['data']}T10:00:00-03:00</dhEmi>"
        . "<tpNF>{$o['tpNF']}</tpNF><tpAmb>{$o['amb']}</tpAmb></ide><emit><CNPJ>{$o['emit']}</CNPJ><xNome>FORNECEDOR DE TESTE</xNome><enderEmit><xLgr>RUA F</xLgr><nro>9</nro><xBairro>CENTRO</xBairro><cMun>4218707</cMun><UF>SC</UF></enderEmit><IE>111222333</IE></emit>"
        . "<dest><CNPJ>{$o['dest']}</CNPJ><xNome>CLIENTE DE TESTE</xNome><enderDest><xLgr>RUA A</xLgr><nro>2</nro><xBairro>CENTRO</xBairro><cMun>4218707</cMun><UF>{$o['uf']}</UF></enderDest></dest>"
        . "{$det}<total><ICMSTot>{$tot}</ICMSTot></total><transp><modFrete>0</modFrete></transp><pag><detPag><indPag>1</indPag></detPag></pag></infNFe></NFe></nfeProc>";
}

function sdnChave(int $n): string
{
    return str_pad((string) $n, 44, '4', STR_PAD_LEFT);
}

/** @param list<array<string,mixed>> $itens @param array<string,mixed> $o */
function sdnNota(int $biz, int $n, array $itens, array $o = [], string $status = 'autorizada'): void
{
    Storage::disk('nfe_fiscal')->put("sdn/{$biz}-{$n}.xml", sdnXml($n, $itens, $o));
    NfeEmissao::withoutGlobalScopes()->create(['business_id' => $biz, 'modelo' => $o['mod'] ?? '55', 'serie' => '1', 'numero' => $n, 'status' => $status, 'chave_44' => sdnChave($n),
        'valor_total' => 1, 'emitido_em' => '2026-11-15 10:00:00', 'xml_path' => "sdn/{$biz}-{$n}.xml"]);
}

/** Compra recebida, com a nota do fornecedor e o item ligado ao produto da empresa. @param list<array<string,mixed>> $itens */
function sdnCompra(int $biz, int $n, array $itens, bool $ligada = true): void
{
    Storage::disk('nfe_fiscal')->put("sdn/c{$biz}-{$n}.xml", sdnXml($n, $itens, ['emit' => '99888777000199', 'dest' => '11222333000181'])); // pii-allowlist (CNPJ fictício)
    $compra = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => DB::table('business_locations')->where('business_id', $biz)->value('id'), 'type' => 'purchase',
        'status' => 'received', 'payment_status' => 'due', 'transaction_date' => '2026-11-20 08:00:00', 'total_before_tax' => 1, 'final_total' => 1, 'created_by' => EstoqueFixture::userId($biz),
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $dfe = (int) DB::table('nfe_dfe_recebidos')->insertGetId(['business_id' => $biz, 'chave_44' => sdnChave($n), 'cnpj_emitente' => '99888777000199', 'nome_emitente' => 'FORNECEDOR DE TESTE', // pii-allowlist (CNPJ fictício)
        'valor_total' => 1, 'data_emissao' => '2026-11-15 10:00:00', 'xml_path' => "sdn/c{$biz}-{$n}.xml", 'transaction_id' => $compra, 'origem' => 'upload', 'status_manifestacao' => 'pendente',
        'created_at' => now(), 'updated_at' => now()]);
    foreach ($itens as $k => $i) {
        $variacao = null;
        if ($ligada) {
            $p = EstoqueFixture::singleProduct($biz, false);
            DB::table('variations')->where('id', $p->variationId())->update(['sub_sku' => "MEU-{$n}-{$k}"]);
            DB::table('products')->where('id', $p->productId)->update(['unit_id' => sdnUnidade($biz, 'un'), 'sku' => "MEU-{$n}-{$k}", 'name' => 'Vinil de Teste', 'ncm' => '39199090']);
            $variacao = $p->variationId();
        }
        DB::table('nfe_dfe_itens')->insert(['business_id' => $biz, 'dfe_recebido_id' => $dfe, 'codigo_fornecedor' => "F{$k}", 'descricao' => 'x', 'quantidade' => 2, 'valor_unitario' => 1, 'valor_total' => 1,
            'variation_id' => $variacao, 'created_at' => now(), 'updated_at' => now()]);
    }
}

function sdnUnidade(int $biz, string $sigla): int
{
    return (int) DB::table('units')->insertGetId(['business_id' => $biz, 'actual_name' => "Unidade {$sigla}", 'short_name' => $sigla, 'allow_decimal' => 1, 'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now()]);
}

/** Um movimento de estoque com uma linha. */
function sdnMovimento(int $biz, string $tipo, string $status, string $data, int $variacao, float $qtd, float $preco = 0): int
{
    $t = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => DB::table('business_locations')->where('business_id', $biz)->value('id'), 'type' => $tipo, 'status' => $status,
        'payment_status' => 'due', 'transaction_date' => $data, 'total_before_tax' => 1, 'final_total' => 1, 'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $linha = ['transaction_id' => $t, 'product_id' => DB::table('variations')->where('id', $variacao)->value('product_id'), 'variation_id' => $variacao, 'quantity' => $qtd, 'created_at' => now(), 'updated_at' => now()];
    match ($tipo) {
        'sell' => DB::table('transaction_sell_lines')->insert($linha + ['unit_price' => 1, 'unit_price_inc_tax' => 1, 'item_tax' => 0]),
        'stock_adjustment' => DB::table('stock_adjustment_lines')->insert($linha + ['unit_price' => 1]),
        default => DB::table('purchase_lines')->insert($linha + ['purchase_price' => $preco, 'purchase_price_inc_tax' => $preco, 'pp_without_discount' => $preco, 'item_tax' => 0]),
    };

    return $t;
}

/** @return array<string,list<string>> registro => linhas sem o nome e sem as barras das pontas */
function sdnArquivo(int $biz, int $ano = 2026, int $mes = 11): array
{
    session(['business.id' => $biz, 'user.business_id' => $biz]);
    $txt = app(SpedDasNotasService::class)->gerar($biz, $ano, $mes);
    $r = ['_txt' => [$txt]];
    foreach (array_filter(explode("\r\n", $txt)) as $l) {
        expect($l)->toStartWith('|')->toEndWith('|');
        [, $reg, $resto] = explode('|', $l, 3);
        $r[$reg][] = substr($resto, 0, -1);
    }

    return $r;
}

it('UC-FSPED-19 · cada nota vai com o imposto do XML, um C190 por CST, CFOP e alíquota, e a apuração soma o que está neles', function () {
    // Nota 1: 1.000,00 a 17% (170,00) e 500,00 − 100,00 + frete 20,00 a 12% (base 420,00, ICMS 50,40).
    sdnNota($this->biz, 1, [['vProd' => 1000, 'vBC' => 1000, 'pICMS' => 17, 'vICMS' => 170, 'pis' => 6.5, 'cofins' => 30],
        ['vProd' => 500, 'vDesc' => 100, 'vFrete' => 20, 'vBC' => 420, 'pICMS' => 12, 'vICMS' => 50.4]]);
    sdnNota($this->biz, 2, [['vProd' => 80, 'vBC' => 80, 'pICMS' => 17, 'vICMS' => 13.6, 'pis' => 0.52]], ['mod' => '65']);
    sdnNota($this->biz, 3, [['vProd' => 999]], [], 'cancelada');
    sdnNota($this->biz, 4, [['cfop' => '1202', 'vProd' => 100, 'vBC' => 100, 'pICMS' => 17, 'vICMS' => 17]], ['tpNF' => '0']); // devolução do cliente
    sdnNota($this->biz, 5, [['vProd' => 7777]], ['amb' => '2']); // nota de teste
    sdnNota($this->outra, 6, [['vProd' => 5555]]);
    $r = sdnArquivo($this->biz);

    expect($r['0000'][0])->toBe('020|0|01112026|30112026|EMPRESA DE TESTE LTDA|11222333000181||SC|251040852|4218707|||A|1') // pii-allowlist (documento fictício)
        ->and($r['C100'])->toHaveCount(4)
        ->and($r['C100'][0])->toBe('1|0|P-99888777000199|55|00|1|1|' . sdnChave(1) . '|15112026|15112026|1420,00|1|100,00|0,00|1500,00|0|20,00|0,00|0,00|1420,00|220,40|0,00|0,00|0,00|6,50|30,00|0,00|0,00') // pii-allowlist (CNPJ fictício)
        ->and($r['C100'][1])->toBe('1|0||55|02|1|3|' . sdnChave(3) . str_repeat('|', 20))
        ->and($r['C100'][3])->toBe('1|0||65|00|1|2|' . sdnChave(2) . '|15112026|15112026|80,00|1|0,00|0,00|80,00|0|0,00|0,00|0,00|80,00|13,60|||||||')
        ->and($r['C190'])->toBe(['000|5102|12,00|420,00|420,00|50,40|0,00|0,00|0,00|0,00|', '000|5102|17,00|1000,00|1000,00|170,00|0,00|0,00|0,00|0,00|',
            '000|1202|17,00|100,00|100,00|17,00|0,00|0,00|0,00|0,00|', '000|5102|17,00|80,00|80,00|13,60|0,00|0,00|0,00|0,00|'])
        ->and(isset($r['C170']))->toBeFalse()->and(isset($r['0200']))->toBeFalse()->and($r['0150'])->toHaveCount(1)
        // Débito 170,00 + 50,40 + 13,60 = 234,00; crédito da devolução 17,00; a recolher 217,00.
        ->and($r['E110'][0])->toBe('234,00|0,00|0,00|0,00|17,00|0,00|0,00|0,00|0,00|217,00|0,00|217,00|0,00|0,00')
        ->and($r['E116'][0])->toBe('000|217,00|20122026|1449|||||112026')
        ->and($r['9999'][0])->toBe((string) substr_count($r['_txt'][0], "\r\n"));
    foreach (['0' => '0990', 'C' => 'C990', 'E' => 'E990'] as $bloco => $fim) {
        expect((int) $r[$fim][0])->toBe(preg_match_all('/^\|' . $bloco . '/m', $r['_txt'][0]));
    }
});

it('UC-FSPED-20 · a compra recebida entra com o meu produto, o CFOP de entrada e o crédito', function () {
    sdnNota($this->biz, 1, [['vProd' => 1000, 'vBC' => 1000, 'pICMS' => 17, 'vICMS' => 170]]);
    sdnCompra($this->biz, 21, [['cfop' => '6101', 'vProd' => 600, 'vBC' => 600, 'pICMS' => 12, 'vICMS' => 72], ['cfop' => '5405', 'cst' => '60', 'vProd' => 50]]);
    sdnCompra($this->outra, 22, [['vProd' => 900, 'vBC' => 900, 'pICMS' => 17, 'vICMS' => 153]]);
    $r = sdnArquivo($this->biz);

    expect($r['C100'][1])->toStartWith('0|1|P-99888777000199|55|00|1|21|' . sdnChave(21) . '|15112026|20112026|650,00|') // pii-allowlist (CNPJ fictício)
        ->and($r['0200'])->toBe(['MEU-21-0|Vinil de Teste|||UN|00|39199090||39|||', 'MEU-21-1|Vinil de Teste|||UN|00|39199090||39|||'])
        ->and($r['0190'])->toBe(['UN|UNIDADE UN'])
        ->and($r['C170'][0])->toStartWith('1|MEU-21-0||2,00000|UN|600,00|0,00|0|000|2102||600,00|12,00|72,00|')
        ->and($r['C170'][1])->toStartWith('2|MEU-21-1||2,00000|UN|50,00|0,00|0|060|1403||0,00|0,00|0,00|')
        ->and(substr_count($r['C170'][0], '|'))->toBe(36)
        ->and($r['E110'][0])->toBe('170,00|0,00|0,00|0,00|72,00|0,00|0,00|0,00|0,00|98,00|0,00|98,00|0,00|0,00');

    // Indústria: o mesmo item entra como matéria-prima. Simples: sem crédito, e o valor da operação segue inteiro.
    FuncoesDoFiscal::definir($this->biz, ['sped_das_notas'], ['sped_atividade' => 'industria', 'sped_saldo_credor' => 200.0]);
    $r = sdnArquivo($this->biz);
    expect($r['C170'][0])->toContain('|000|2101|')->and($r['E110'][0])->toBe('170,00|0,00|0,00|0,00|72,00|0,00|0,00|0,00|200,00|0,00|0,00|0,00|102,00|0,00')
        ->and(isset($r['E116']))->toBeFalse();
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->update(['regime' => 'simples']);
    $r = sdnArquivo($this->biz);
    expect($r['C190'])->toContain('090|2101|0,00|600,00|0,00|0,00|0,00|0,00|0,00|0,00|');
});

it('UC-FSPED-21 · ST, DIFAL e IPI abrem a apuração própria, por estado', function () {
    sdnNota($this->biz, 1, [['cfop' => '6102', 'vProd' => 1000, 'vBC' => 1000, 'pICMS' => 12, 'vICMS' => 120, 'difal' => 60]], ['uf' => 'PR']);
    sdnNota($this->biz, 2, [['cfop' => '5401', 'cst' => '10', 'vProd' => 200, 'vBC' => 200, 'pICMS' => 17, 'vICMS' => 34, 'vBCST' => 280, 'vICMSST' => 13.6, 'vIPI' => 10]]);
    $r = sdnArquivo($this->biz);

    expect($r['C101'][0])->toBe('0,00|60,00|0,00')
        ->and($r['E300'][0])->toBe('PR|01112026|30112026')->and($r['E310'][0])->toStartWith('1|0,00|60,00|')->and(substr_count($r['E310'][0], '|'))->toBe(20)
        ->and($r['E316'][0])->toStartWith('000|60,00|')
        // Operação: 200,00 + ST 13,60 + IPI 10,00 = 223,60.
        ->and($r['C190'][1])->toBe('010|5401|17,00|223,60|200,00|34,00|280,00|13,60|0,00|10,00|')
        ->and($r['E200'][0])->toBe('SC|01112026|30112026')->and($r['E250'][0])->toStartWith('002|13,60|')
        ->and($r['E510'][0])->toBe('5401|50|223,60|200,00|10,00')->and($r['E520'][0])->toBe('0,00|10,00|0,00|0,00|0,00|0,00|10,00')
        ->and($r['E110'][0])->toStartWith('154,00|');
});

it('UC-FSPED-22 · o que falta o contador decidir aparece, e nota sem XML para o arquivo com o motivo', function () {
    sdnNota($this->biz, 1, [['vProd' => 100, 'vBC' => 100, 'pICMS' => 17, 'vICMS' => 17]]);
    sdnCompra($this->biz, 21, [['csosn' => '101', 'vProd' => 60]], false);
    // CT-e de frete pago pela empresa no mês, um cancelado e um de quem recebeu: só o primeiro conta.
    foreach ([[true, null], [true, now()], [false, null]] as $k => [$nosso, $cancelado]) {
        DB::table('nfe_cte_recebidos')->insert(['business_id' => $this->biz, 'chave_44' => str_repeat((string) ($k + 1), 44), 'cnpj_emitente' => '99888777000199', 'pago_por_nos' => $nosso, // pii-allowlist (CNPJ fictício)
            'cancelado_em' => $cancelado, 'emitido_em' => '2026-11-10 10:00:00', 'created_at' => now(), 'updated_at' => now()]);
    }
    FuncoesDoFiscal::definir($this->biz, ['sped_das_notas'], ['sped_cod_receita' => '']);
    session(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $c = app(ConferenciaSpedService::class)->conferir($this->biz, 2026, 11);

    expect($c['diferencas'])->toBe([])->and($c['notas'])->toBe(1)->and($c['no_sped'])->toBe(1);
    $tudo = implode("\n", $c['pendencias']);
    foreach (['código de receita', 'não está ligado a um produto seu', 'é do Simples e destaca crédito', 'Falta o contador', 'Frete: 1 CT-e pago pela empresa'] as $trecho) {
        expect($tudo)->toContain($trecho);
    }
    Storage::disk('nfe_fiscal')->delete("sdn/{$this->biz}-1.xml");
    expect(fn () => sdnArquivo($this->biz))->toThrow(RuntimeException::class, 'A nota 1, série 1, não tem o XML');
});

it('UC-FSPED-23 · a trava segue como está; a saída por conferência nasce desligada e só vale com tudo batendo', function () {
    sdnNota($this->biz, 1, [['vProd' => 100, 'vBC' => 100, 'pICMS' => 17, 'vICMS' => 17]]);
    config(['fiscal.sped_simples_only_lock' => true]);
    expect((bool) config('fiscal.sped_liberar_conferido'))->toBeFalse();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.sped.export']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $this->get('/fiscal/sped/icms-ipi/2026/11')->assertStatus(503);

    config(['fiscal.sped_liberar_conferido' => true]);
    expect($this->get('/fiscal/sped/icms-ipi/2026/11')->assertOk()->getContent())->toContain('|C190|000|5102|17,00|100,00|');
    FuncoesDoFiscal::definir($this->biz, []); // o arquivo antigo continua na trava
    $this->get('/fiscal/sped/icms-ipi/2026/11')->assertStatus(503);
    FuncoesDoFiscal::definir($this->biz, ['sped_das_notas']);
    DB::table('nfe_emissoes')->where('business_id', $this->biz)->update(['xml_path' => 'sumiu.xml']);
    expect($this->get('/fiscal/sped/icms-ipi/2026/11')->assertStatus(422)->getContent())->toContain('não bate com o arquivo');
});

it('UC-FSPED-24 · em fevereiro vai o inventário de 31/12, com o saldo daquele dia e o custo das últimas entradas', function () {
    $this->travelTo('2027-03-05 10:00:00');
    DB::table('products')->where('business_id', $this->biz)->update(['enable_stock' => 0]);
    $vinil = EstoqueFixture::singleProduct($this->biz);
    $tinta = EstoqueFixture::singleProduct($this->biz);
    $furado = EstoqueFixture::singleProduct($this->biz);
    foreach ([[$vinil, 'VINIL', 'Vinil', 'm2', 65], [$tinta, 'TINTA', 'Tinta', 'lt', 7], [$furado, 'FURO', 'Furado', 'un', -2]] as [$p, $sku, $nome, $un, $saldo]) {
        DB::table('variations')->where('id', $p->variationId())->update(['sub_sku' => $sku, 'default_purchase_price' => 30]);
        DB::table('products')->where('id', $p->productId)->update(['name' => $nome, 'ncm' => '39199090', 'unit_id' => sdnUnidade($this->biz, $un)]);
        EstoqueFixture::setStock($p, 0, (int) DB::table('business_locations')->where('business_id', $this->biz)->value('id'), $saldo);
    }
    // Vinil: saldo de hoje 65. Depois de 31/12 entraram 40 e saíram 25 (20 vendidos e 5 de perda); em 31/12 havia 65 − 40 + 25 = 50.
    $v = $vinil->variationId();
    sdnMovimento($this->biz, 'purchase', 'received', '2026-10-05 08:00:00', $v, 100, 10);
    sdnMovimento($this->biz, 'purchase', 'received', '2026-12-20 08:00:00', $v, 30, 12.5);
    sdnMovimento($this->biz, 'purchase', 'pending', '2027-01-10 08:00:00', $v, 999, 1); // ainda não chegou
    sdnMovimento($this->biz, 'purchase', 'received', '2027-01-15 08:00:00', $v, 40, 99);
    sdnMovimento($this->biz, 'sell', 'final', '2027-01-20 08:00:00', $v, 20);
    sdnMovimento($this->biz, 'sell', 'draft', '2027-01-21 08:00:00', $v, 500); // orçamento
    sdnMovimento($this->biz, 'stock_adjustment', 'received', '2027-02-02 08:00:00', $v, 5);
    $r = sdnArquivo($this->biz, 2027, 2);

    // As 50 são as últimas: 30 a 12,50 e 20 a 10,00 = 375,00 + 200,00 = 575,00. A tinta não tem compra: 7 × 30,00 do cadastro.
    expect($r['H005'])->toBe(['31122026|785,00|01'])
        ->and($r['H010'])->toBe(['TINTA|LT|7,000|30,000000|210,00|0||||210,00', 'VINIL|M2|50,000|11,500000|575,00|0||||575,00'])
        ->and($r['0200'])->toHaveCount(2)->and($r['0190'])->toHaveCount(2)->and($r['H990'][0])->toBe('5');
    $faltas = implode("\n", app(SpedDasNotasService::class)->pendencias() ?: (function () {
        $s = app(SpedDasNotasService::class);
        $s->gerar($this->biz, 2027, 2);

        return $s->pendencias();
    })->call($this));
    expect($faltas)->toContain('"Furado" estava com saldo negativo em 31/12/2026')->toContain('"Tinta" foi, no todo ou em parte, pelo preço de compra do cadastro');

    $r = sdnArquivo($this->biz, 2027, 1);
    expect($r['H001'])->toBe(['1'])->and(isset($r['H005']))->toBeFalse();
});

it('UC-FSPED-25 · compra em caixa de um produto que eu controlo por unidade leva a conversão', function () {
    sdnCompra($this->biz, 21, [['vProd' => 600, 'vBC' => 600, 'pICMS' => 17, 'vICMS' => 102]]); // 2 na unidade do fornecedor
    $item = DB::table('nfe_dfe_itens')->where('business_id', $this->biz)->first();
    $compra = (int) DB::table('nfe_dfe_recebidos')->where('business_id', $this->biz)->value('transaction_id');
    $produto = (int) DB::table('variations')->where('id', $item->variation_id)->value('product_id');
    DB::table('products')->where('id', $produto)->update(['unit_id' => sdnUnidade($this->biz, 'pc')]);
    expect(sdnArquivo($this->biz)['0220'])->toBe(['UN|1,000000|']); // sem saber quantas entraram, pede conferência
    DB::table('purchase_lines')->insert(['transaction_id' => $compra, 'product_id' => $produto, 'variation_id' => $item->variation_id, 'quantity' => 24, 'purchase_price' => 25, 'purchase_price_inc_tax' => 25,
        'pp_without_discount' => 25, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $r = sdnArquivo($this->biz);
    expect($r['0220'])->toBe(['UN|12,000000|'])->and($r['0190'])->toHaveCount(2)->and($r['0200'][0])->toStartWith('MEU-21-0|Vinil de Teste|||PC|');
});

it('UC-FCFG-41 · o perfil escolhido pela empresa vai no 0000, e só ele muda no arquivo de NF-e e NFC-e', function () {
    sdnNota($this->biz, 1, [['vProd' => 1000, 'vBC' => 1000, 'pICMS' => 17, 'vICMS' => 170]]);
    sdnNota($this->biz, 2, [['vProd' => 80, 'vBC' => 80, 'pICMS' => 17, 'vICMS' => 13.6]], ['mod' => '65']);
    sdnCompra($this->biz, 21, [['cfop' => '6101', 'vProd' => 600, 'vBC' => 600, 'pICMS' => 12, 'vICMS' => 72]]);
    $semEscolha = sdnArquivo($this->biz)['_txt'][0];
    FuncoesDoFiscal::definir($this->outra, ['sped_das_notas'], ['sped_perfil' => 'B']);
    expect(sdnArquivo($this->biz)['_txt'][0])->toBe($semEscolha) // a escolha de outra empresa não vale aqui
        ->and($semEscolha)->toContain('|4218707|||A|1|');

    FuncoesDoFiscal::definir($this->biz, ['sped_das_notas'], ['sped_perfil' => 'B']);
    $b = sdnArquivo($this->biz);
    // NT EFD 2026.001, tabela 2.6.1.2: C100, C170 e C190 dos modelos 55 e 65 são pedidos igual nos perfis A e B.
    expect($b['_txt'][0])->toBe(str_replace('|4218707|||A|1|', '|4218707|||B|1|', $semEscolha))
        ->and($b['C170'])->toHaveCount(1)->and($b['C190'])->toHaveCount(3);
});

it('UC-FCFG-41 · a tela grava o perfil só na empresa da sessão, com permissão, e quem não manda o campo não o perde', function () {
    $sessao = ['business.id' => $this->biz, 'user.business_id' => $this->biz];
    $dados = ['ligadas' => ['sped_das_notas'], 'sped_perfil' => 'B', 'sped_cod_receita' => '1449', 'business_id' => $this->outra];
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access']))->withSession($sessao)->post('/fiscal/config/funcoes', $dados)->assertForbidden();
    expect(FuncoesDoFiscal::ajustes($this->biz)['sped_perfil'])->toBe('A');

    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.config.edit']))->withSession($sessao);
    $this->post('/fiscal/config/funcoes', $dados)->assertSessionHasNoErrors();
    expect(FuncoesDoFiscal::ajustes($this->biz)['sped_perfil'])->toBe('B')
        ->and(FuncoesDoFiscal::ajustes($this->outra)['sped_perfil'])->toBe('A');

    $this->post('/fiscal/config/funcoes', ['sped_perfil' => 'C'] + $dados)->assertSessionHasErrors('sped_perfil');
    $this->post('/fiscal/config/funcoes', array_diff_key($dados, ['sped_perfil' => 1]))->assertSessionHasNoErrors();
    expect(FuncoesDoFiscal::ajustes($this->biz)['sped_perfil'])->toBe('B');
});
