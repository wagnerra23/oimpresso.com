<?php

declare(strict_types=1);

// @covers-us US-NFE-002 · US-FISCAL-008 — guia do ICMS de outro estado e nota do fornecedor contra o pedido.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Fiscal\Services\GuiaDeOutroEstado;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Empresas fictícias 98 (a da sessão) e 99 (a vizinha). Nada é pago, transmitido nem recebido. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: notas, pedidos e contatos vêm do schema real.');
    }
    Storage::fake('local');
    Storage::fake('nfe_fiscal');
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    $this->travelTo('2026-12-10 10:00:00');
});

/** @param array<string,string> $imposto campos do ICMSTot */
function gepNota(int $biz, int $n, string $uf, array $imposto, string $tpNF = '1'): NfeEmissao
{
    $t = '';
    foreach ($imposto + ['vNF' => '1000.00'] as $c => $v) {
        $t .= "<{$c}>{$v}</{$c}>";
    }
    $chave = str_pad((string) $n, 44, '4', STR_PAD_LEFT);
    Storage::disk('nfe_fiscal')->put("gep/{$n}.xml", "<nfeProc xmlns=\"http://www.portalfiscal.inf.br/nfe\"><NFe><infNFe Id=\"NFe{$chave}\"><ide><mod>55</mod><serie>1</serie><nNF>{$n}</nNF><dhEmi>2026-12-08T10:00:00-03:00</dhEmi><tpNF>{$tpNF}</tpNF></ide>"
        . '<emit><CNPJ>11222333000181</CNPJ><xNome>EMPRESA DE TESTE &amp; FILHOS</xNome><enderEmit><xLgr>RUA B</xLgr><nro>1</nro><cMun>4218707</cMun><UF>SC</UF><CEP>88701000</CEP></enderEmit></emit>' // pii-allowlist (documento fictício)
        . "<dest><CPF>52998224725</CPF><xNome>PESSOA DE TESTE</xNome><enderDest><cMun>2927408</cMun><UF>{$uf}</UF></enderDest></dest>" // pii-allowlist (documento fictício)
        . "<det nItem=\"1\"><prod><cProd>1</cProd><xProd>X</xProd><CFOP>6108</CFOP></prod><imposto/></det><total><ICMSTot>{$t}</ICMSTot></total></infNFe></NFe></nfeProc>");

    return NfeEmissao::withoutGlobalScopes()->create(['business_id' => $biz, 'modelo' => '55', 'serie' => '1', 'numero' => $n, 'status' => 'autorizada', 'chave_44' => $chave, 'valor_total' => 1000,
        'emitido_em' => '2026-12-08 10:00:00', 'xml_path' => "gep/{$n}.xml"]);
}

it('UC-FNFE-132 · a guia sai com o imposto que a nota destacou, e o fundo de pobreza vai junto ou à parte conforme o estado', function () {
    $g = app(GuiaDeOutroEstado::class);
    $resumo = fn (NfeEmissao $n) => array_map(fn ($x) => [$x['receita'], $x['centavos'], $x['fundo']], $g->daNota($n));
    expect($resumo(gepNota($this->biz, 71, 'PE', ['vICMSUFDest' => '85.00', 'vFCPUFDest' => '20.00'])))->toBe([['100102', 8500, 2000]])
        ->and($resumo($ba = gepNota($this->biz, 72, 'BA', ['vICMSUFDest' => '85.00', 'vFCPUFDest' => '20.00'])))->toBe([['100102', 8500, 0], ['100129', 2000, 0]])
        ->and($resumo(gepNota($this->biz, 73, 'PR', ['vST' => '33.10', 'vFCPST' => '0.00'])))->toBe([['100099', 3310, 0]])
        ->and($resumo(gepNota($this->biz, 74, 'SC', ['vST' => '33.10'])))->toBe([])
        ->and($resumo(gepNota($this->biz, 75, 'PR', ['vICMSUFDest' => '10.00'], '0')))->toBe([]); // devolução

    $x = simplexml_load_string(str_replace(' xmlns="http://www.gnre.pe.gov.br"', '', $g->arquivo($ba)));
    $d = $x->guias->TDadosGNRE[0];
    expect((string) $x['versao'])->toBe('2.00')->and(count($x->guias->TDadosGNRE))->toBe(2)
        ->and(array_map(fn ($n) => $n->getName(), iterator_to_array($d->children(), false)))->toBe(['ufFavorecida', 'tipoGnre', 'contribuinteEmitente', 'itensGNRE', 'valorGNRE', 'dataPagamento'])
        ->and((string) $d->contribuinteEmitente->razaoSocial)->toBe('EMPRESA DE TESTE & FILHOS')->and((string) $d->contribuinteEmitente->municipio)->toBe('18707')
        ->and((string) $d->itensGNRE->item->documentoOrigem)->toBe($ba->chave_44)->and((string) $d->itensGNRE->item->documentoOrigem['tipo'])->toBe('22')
        ->and((string) $d->itensGNRE->item->contribuinteDestinatario->municipio)->toBe('27408')->and((string) $d->valorGNRE)->toBe('85.00')
        ->and((string) $d->itensGNRE->item->dataVencimento)->toBe('2026-12-08')->and((string) $d->dataPagamento)->toBe('2026-12-10')->and((string) $x->guias->TDadosGNRE[1]->valorGNRE)->toBe('20.00');
    expect(fn () => $g->arquivo(gepNota($this->biz, 76, 'ES', ['vICMSUFDest' => '10.00'])))->toThrow(RuntimeException::class, 'portal do próprio estado');
});

it('UC-FNFE-133 · a gaveta mostra a guia e entrega o arquivo só com a função ligada, e só da própria empresa', function () {
    $minha = gepNota($this->biz, 77, 'PE', ['vICMSUFDest' => '85.00', 'vFCPUFDest' => '20.00']);
    $alheia = gepNota($this->outra, 78, 'PE', ['vICMSUFDest' => '85.00']);
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    FuncoesDoFiscal::definir($this->biz, []);
    $this->get("/fiscal/nfe/{$minha->id}/gnre")->assertNotFound();
    expect($this->getJson("/fiscal/nfe/{$minha->id}/detalhe")->json('guias'))->toBe([]);

    FuncoesDoFiscal::definir($this->biz, ['gnre']);
    expect($this->getJson("/fiscal/nfe/{$minha->id}/detalhe")->json('guias'))->toEqual([['nome' => 'DIFAL de PE', 'valor' => 105, 'vencimento' => '08/12/2026', 'href' => "/fiscal/nfe/{$minha->id}/gnre"]]);
    expect($this->get("/fiscal/nfe/{$minha->id}/gnre")->assertOk()->getContent())->toContain('<valorGNRE>105.00</valorGNRE>');
    $this->get("/fiscal/nfe/{$alheia->id}/gnre")->assertNotFound();
});

/** Pedido de compra aberto. @param list<array{0:int,1:float,2:float}> $linhas variação, quantidade, preço */
function gepPedido(int $biz, int $fornecedor, string $ref, array $linhas, string $status = 'ordered'): void
{
    $t = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => DB::table('business_locations')->where('business_id', $biz)->value('id'), 'type' => 'purchase_order', 'status' => $status, 'ref_no' => $ref,
        'contact_id' => $fornecedor, 'payment_status' => 'due', 'transaction_date' => '2026-12-01 08:00:00', 'total_before_tax' => 1, 'final_total' => 1, 'created_by' => EstoqueFixture::userId($biz),
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    foreach ($linhas as [$v, $q, $preco]) {
        DB::table('purchase_lines')->insert(['transaction_id' => $t, 'product_id' => DB::table('variations')->where('id', $v)->value('product_id'), 'variation_id' => $v, 'quantity' => $q, 'purchase_price' => $preco,
            'purchase_price_inc_tax' => $preco, 'pp_without_discount' => $preco, 'item_tax' => 0, 'po_quantity_purchased' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }
}

it('UC-FDFE-22 · a nota do fornecedor é conferida com o pedido: quantidade, preço, o que ninguém pediu e o que não veio', function () {
    $v = [];
    foreach (['VINIL', 'TINTA', 'LONA', 'EXTRA'] as $sku) {
        $p = EstoqueFixture::singleProduct($this->biz, false);
        $v[$sku] = $p->variationId();
        DB::table('variations')->where('id', $v[$sku])->update(['sub_sku' => "GEP-{$sku}"]);
        DB::table('products')->where('id', $p->productId)->update(['name' => $sku]);
    }
    $fornecedor = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'created_by' => EstoqueFixture::userId($this->biz), 'type' => 'supplier', 'name' => 'Fornecedor de Teste', 'is_default' => 0,
        'tax_number' => '99.888.777/0001-99', 'created_at' => now(), 'updated_at' => now()]); // pii-allowlist (CNPJ fictício)
    gepPedido($this->biz, $fornecedor, 'PC-1', [[$v['VINIL'], 10, 20.0], [$v['TINTA'], 5, 40.0], [$v['LONA'], 3, 15.0]]);
    gepPedido($this->biz, $fornecedor, 'PC-VELHO', [[$v['EXTRA'], 9, 1.0]], 'completed');

    // Vinil: 12 a 20,00 (2 a mais). Tinta: 5 a 42,00 (2,00 a mais em cada). Extra: 1 a 7,00, sem pedido. Sobra: sem ligação. Lona não veio.
    $det = '';
    foreach ([['GEP-VINIL', 12, 240], ['COD-DELE', 5, 210], ['GEP-EXTRA', 1, 7], ['XYZ', 1, 9]] as $k => [$cod, $q, $total]) {
        $det .= '<det nItem="' . ($k + 1) . "\"><prod><cProd>{$cod}</cProd><xProd>Item {$cod}</xProd><CFOP>5102</CFOP><uCom>UN</uCom><qCom>{$q}</qCom><vProd>{$total}.00</vProd></prod><imposto/></det>";
    }
    Storage::disk('nfe_fiscal')->put('gep/f.xml', "<nfeProc><NFe><infNFe Id=\"NFe1\"><ide><dhEmi>2026-12-08</dhEmi></ide><emit><CNPJ>99888777000199</CNPJ></emit>{$det}<total><ICMSTot><vNF>466.00</vNF></ICMSTot></total></infNFe></NFe></nfeProc>"); // pii-allowlist (CNPJ fictício)
    $dfe = fn (int $biz) => (int) DB::table('nfe_dfe_recebidos')->insertGetId(['business_id' => $biz, 'chave_44' => str_pad((string) $biz, 44, '7'), 'cnpj_emitente' => '99888777000199', 'nome_emitente' => 'FORNECEDOR DE TESTE', // pii-allowlist (CNPJ fictício)
        'valor_total' => 466, 'data_emissao' => '2026-12-08 10:00:00', 'xml_path' => 'gep/f.xml', 'origem' => 'upload', 'status_manifestacao' => 'pendente', 'created_at' => now(), 'updated_at' => now()]);
    $minha = $dfe($this->biz);
    $alheia = $dfe($this->outra);
    foreach ([null, $v['TINTA'], null, null] as $k => $variacao) { // a tinta já foi ligada pelo código do fornecedor
        DB::table('nfe_dfe_itens')->insert(['business_id' => $this->biz, 'dfe_recebido_id' => $minha, 'codigo_fornecedor' => (string) $k, 'descricao' => 'x', 'quantidade' => 1, 'valor_unitario' => 1, 'valor_total' => 1,
            'variation_id' => $variacao, 'created_at' => now(), 'updated_at' => now()]);
    }

    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.dfe.manage', 'purchase_order.view_all']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    FuncoesDoFiscal::definir($this->biz, []);
    $this->getJson("/fiscal/dfe/{$minha}/pedido")->assertNotFound();
    FuncoesDoFiscal::definir($this->biz, ['nota_com_pedido']);
    $r = $this->getJson("/fiscal/dfe/{$minha}/pedido")->assertOk()->json();

    expect($r['pedidos'])->toBe(['PC-1'])->and(array_column($r['itens'], 'situacao', 'nome'))->toBe([
        'Item XYZ' => 'sem_ligacao', 'VINIL' => 'quantidade_maior', 'TINTA' => 'preco_maior', 'Item GEP-EXTRA' => 'nao_pedido', 'LONA' => 'nao_veio']);
    // 2 × 20,00 + 5 × 2,00 + 7,00 do que ninguém pediu = 57,00.
    expect($r['a_mais'])->toEqual(57);
    $this->getJson("/fiscal/dfe/{$alheia}/pedido")->assertNotFound();
    DB::table('transactions')->where('business_id', $this->biz)->where('ref_no', 'PC-1')->update(['status' => 'completed']);
    $this->getJson("/fiscal/dfe/{$minha}/pedido")->assertStatus(422)->assertJson(['message' => 'Não há pedido de compra aberto deste fornecedor.']);

    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.dfe.manage']));
    $this->getJson("/fiscal/dfe/{$minha}/pedido")->assertForbidden();
});
