<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;
use Tests\Support\NotaDoFornecedorFicticia as Nota;

/**
 * Entrada pelo XML da nota (chave `entrada_xml`), pelas rotas da tela /loja/entrada-xml.
 *
 * CONTA À MÃO da nota 501
 *   cinto    4 un = 100,00 (25,00 cada, já existe)      vestido  12 un = 600,00 (50,00 cada, peça nova)
 *   produtos 700,00 − desconto 35,00 + frete 20,00 + IPI 15,00 = 700,00
 *   vestido aberto: P/Preto 2 · M/Preto 4 · G/Preto 2 · P/Vinho 1 · M/Vinho 2 · G/Vinho 1 = 12
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    Nota::preparar($this->biz);
    $this->loja = EstoqueFixture::locationId($this->biz, '-XML');
    $this->compradora = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.view', 'purchase.delete', 'product.create', 'supplier.create'], $empresa);
    $this->cinto = EstoqueFixture::singleProduct($this->biz);
    $this->ean = '789'.random_int(1000000000, 9999999999);
    DB::table('variations')->where('id', $this->cinto->variationId())->update(['sub_sku' => $this->ean]);
    Colecao::ligar($this->biz, ['entrada_xml']);
    Lojas::entrar($this, $this->compradora);

    $this->itens = [['CT-9', $this->ean, 'CINTO COURO', 4, 100.0], ['VF-1', null, 'VESTIDO MIDI', 12, 600.0]];
    $this->grade = ['P/Preto' => 2, 'M/Preto' => 4, 'G/Preto' => 2, 'P/Vinho' => 1, 'M/Vinho' => 2, 'G/Vinho' => 1];
    $this->enviar = fn (string $xml) => $this->postJson('/loja/entrada-xml', ['xml' => $xml]);
    $this->conferir = fn (int $nota) => Colecao::props($this, "/loja/entrada-xml?nota={$nota}", 'Loja/EntradaXml/Index')['conferencia'];
    $this->nova = fn (string $nome, array $grade, array $extra = []) => ['nova' => $extra + ['nome' => $nome, 'preco' => 0, 'grade' => array_map(fn ($g, $q) => ['nome' => (string) $g, 'quantidade' => $q], array_keys($grade), array_values($grade))]];
    $this->existe = fn (int $variacao, float $qtd) => ['pecas' => [['variation_id' => $variacao, 'quantidade' => $qtd]]];
    /** `$porLinha` segue a ordem das linhas da conferência. */
    $this->gerar = function (int $nota, array $porLinha, array $extra = []) {
        $linhas = ($this->conferir)($nota)['linhas'] ?? DB::table('nfe_dfe_itens')->where('dfe_recebido_id', $nota)->orderBy('id')->get(['id as item_id'])->map(fn ($i) => (array) $i)->all();

        return $this->postJson("/loja/entrada-xml/{$nota}/compra", $extra + ['location_id' => $this->loja, 'chegou' => true, 'parcelas' => false,
            'linhas' => array_map(fn ($l, $p) => ['item_id' => $l['item_id']] + $p, $linhas, $porLinha)]);
    };
    $this->saldo = fn (int $variacao, ?int $loja = null) => (float) DB::table('variation_location_details')->where('variation_id', $variacao)->where('location_id', $loja ?? $this->loja)->value('qty_available');
    $this->variacoes = fn (string $nome) => DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $this->biz)->where('p.name', $nome)->pluck('v.id', 'v.name')->map(fn ($id) => (int) $id)->all();
});

it('UC-VLOJ-300 · a nota vira compra: casa o cinto pelo código de barras, cria o vestido com a grade, e estoque, custo e conta a pagar batem com a nota', function () {
    $nota = ($this->enviar)(Nota::xml(501, $this->itens, ['vDesc' => 35, 'vFrete' => 20, 'vIPI' => 15]))->assertOk()->json('id');
    $c = ($this->conferir)($nota);
    expect($c['linhas'][0]['sugestao'])->toMatchArray(['motivo' => 'ean', 'variation_id' => $this->cinto->variationId()])->and($c['linhas'][1]['sugestao'])->toBeNull();
    expect($c['conta'])->toEqual(['produtos' => 700, 'desconto' => 35, 'frete' => 20, 'outras' => 15, 'parcelas' => [], 'erro' => null])
        ->and($c['fornecedor']['cadastrado'])->toBeNull();

    $r = ($this->gerar)($nota, [($this->existe)($this->cinto->variationId(), 4), ($this->nova)('Vestido Midi', $this->grade, ['preco' => 119.9])])->assertOk();
    $compra = DB::table('transactions')->where('id', $r->json('compra_id'))->first();
    expect([(int) $compra->business_id, $compra->type, $compra->status, (int) $compra->location_id, (int) $compra->numero_nfe_entrada])->toBe([$this->biz, 'purchase', 'received', $this->loja, 501])
        ->and([(float) $compra->total_before_tax, (float) $compra->discount_amount, (float) $compra->shipping_charges, (float) $compra->additional_expense_value_1, (float) $compra->final_total])->toBe([700.0, 35.0, 20.0, 15.0, 700.0]);

    $v = ($this->variacoes)('Vestido Midi');
    expect(array_map(fn ($id) => ($this->saldo)($id), $v))->toEqual($this->grade)->and(($this->saldo)($this->cinto->variationId()))->toBe(4.0);
    // Segundo caminho: a soma das linhas é o total de produtos da nota, e as peças são as 16 dela.
    $linhas = DB::table('purchase_lines')->where('transaction_id', $compra->id)->get();
    expect(round((float) $linhas->sum(fn ($l) => $l->quantity * $l->purchase_price_inc_tax), 2))->toBe(700.0)->and((float) $linhas->sum('quantity'))->toBe(16.0);
    $m = DB::table('variations')->where('id', $v['M/Preto'])->first();
    expect([(float) $m->dpp_inc_tax, (float) $m->sell_price_inc_tax])->toBe([50.0, 119.9]);

    $titulos = DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'compra')->where('origem_id', $compra->id)->where('status', '!=', 'cancelado')->get();
    expect($titulos->map(fn ($t) => [$t->tipo, (float) $t->valor_aberto])->all())->toBe([['pagar', 700.0]]);
    $forn = DB::table('contacts')->where('id', $compra->contact_id)->first();
    expect([$forn->name, $forn->type, $forn->tax_number])->toBe(['Confecções Modelo Ltda', 'supplier', Nota::CNPJ_FORNECEDOR]);
});

it('UC-VLOJ-813 · IPI e ST da linha entram no custo da peça, o que a empresa recupera fica fora, e a compra segue com o total da nota', function () {
    DB::table('business')->where('id', $this->biz)->update(['enable_editing_product_from_purchase' => 1]);
    // Cinto: 4 un = 100,00, com IPI 8, ST 4, PIS 2 e Cofins 6. Nota: 700 − 35 + 20 + 8 + 4 = 697.
    $doCinto = '<ICMS><ICMSSN202><orig>0</orig><CSOSN>202</CSOSN><vICMSST>4.00</vICMSST></ICMSSN202></ICMS><IPI><IPITrib><vIPI>8.00</vIPI></IPITrib></IPI>'
        .'<PIS><PISAliq><vPIS>2.00</vPIS></PISAliq></PIS><COFINS><COFINSAliq><vCOFINS>6.00</vCOFINS></COFINSAliq></COFINS></imposto>';
    $gerar = function (int $numero, ?int $fora) use ($doCinto): array {
        app(App\Services\Suprimentos\RegrasDeSuprimentos::class)->definir($this->biz, 'impostos_fora_do_custo', $fora);
        $xml = preg_replace('#<ICMS>.*?</imposto>#s', $doCinto, Nota::xml($numero, $this->itens, ['vDesc' => 35, 'vFrete' => 20, 'vIPI' => 8, 'vST' => 4]), 1);
        $id = ($this->gerar)(($this->enviar)($xml)->assertOk()->json('id'), [($this->existe)($this->cinto->variationId(), 4), ($this->nova)("Vestido {$numero}", $this->grade)])->assertOk()->json('compra_id');
        $t = DB::table('transactions')->where('id', $id)->first();
        $l = DB::table('purchase_lines')->where('transaction_id', $id)->where('variation_id', $this->cinto->variationId())->first();
        // Segundo caminho: linhas − desconto + frete + o que ficou fora delas = total da nota.
        $soma = DB::table('purchase_lines')->where('transaction_id', $id)->get()->sum(fn ($x) => $x->quantity * $x->purchase_price_inc_tax);
        expect(round($soma - $t->discount_amount + $t->shipping_charges + $t->additional_expense_value_1, 2))->toBe(697.0)
            ->and(round($soma, 2))->toBe((float) $t->total_before_tax)->and((float) $t->final_total)->toBe(697.0);

        return [(float) $l->purchase_price_inc_tax, (float) $l->item_tax, (float) $t->additional_expense_value_1,
            (float) DB::table('variations')->where('id', $this->cinto->variationId())->value('default_purchase_price')];
    };
    // Sem recuperar nada: (100 + 8 + 4) ÷ 4 = 28, sendo 3 de imposto; nada fica fora das linhas.
    expect($gerar(514, null))->toBe([28.0, 3.0, 0.0, 28.0]);
    // Recupera PIS, Cofins e IPI (2 + 4): (112 − 8 − 8) ÷ 4 = 24, sendo 1 de ST; os 16 a recuperar ficam no valor a pagar.
    expect($gerar(515, 6))->toBe([24.0, 1.0, 16.0, 24.0]);
});

it('UC-VLOJ-301 · a mesma nota não entra duas vezes, nem pelo arquivo nem pela compra; excluir a compra solta a nota', function () {
    $xml = Nota::xml(502, [['CT-9', $this->ean, 'CINTO COURO', 4, 100.0]]);
    $nota = ($this->enviar)($xml)->assertOk()->json('id');
    $linha = [($this->existe)($this->cinto->variationId(), 4)];
    $compra = ($this->gerar)($nota, $linha)->assertOk()->json('compra_id');

    ($this->enviar)($xml)->assertStatus(422)->assertJsonFragment(['message' => 'Esta nota já foi importada.']);
    ($this->gerar)($nota, $linha)->assertStatus(422)->assertJsonValidationErrors('geral');
    expect(($this->saldo)($this->cinto->variationId()))->toBe(4.0)->and(($this->conferir)($nota))->toBeNull();
    $lista = collect(Colecao::props($this, '/loja/entrada-xml')['notas'])->firstWhere('id', $nota);
    expect($lista['compra']['id'])->toBe($compra)->and($lista['numero'])->toBe('502');

    $this->deleteJson("/purchases/{$compra}", [], ['X-Requested-With' => 'XMLHttpRequest'])->assertJson(['success' => true]);
    expect(($this->saldo)($this->cinto->variationId()))->toBe(0.0);
    ($this->gerar)($nota, $linha)->assertOk();
    expect(($this->saldo)($this->cinto->variationId()))->toBe(4.0);

    // Compra lançada antes com a chave desta nota (sem passar por aqui) também trava.
    $outra = ($this->enviar)(Nota::xml(503, [['CT-9', $this->ean, 'CINTO COURO', 1, 25.0]]))->json('id');
    DB::table('transactions')->where('id', DB::table('nfe_dfe_recebidos')->where('id', $nota)->value('transaction_id'))->update(['chave_entrada' => DB::table('nfe_dfe_recebidos')->where('id', $outra)->value('chave_44')]);
    ($this->gerar)($outra, [($this->existe)($this->cinto->variationId(), 1)])->assertStatus(422);
});

it('UC-VLOJ-302 · nota que não fecha a conta não vira compra; as parcelas da nota viram as contas a pagar', function () {
    $torta = ($this->enviar)(Nota::xml(504, [['CT-9', $this->ean, 'CINTO COURO', 4, 100.0]], ['vFrete' => 10], [], 125.0))->json('id');
    expect(($this->conferir)($torta)['conta']['erro'])->toContain('não somam o total');
    ($this->gerar)($torta, [($this->existe)($this->cinto->variationId(), 4)])->assertStatus(422);
    expect(DB::table('nfe_dfe_recebidos')->where('id', $torta)->value('transaction_id'))->toBeNull()->and(($this->saldo)($this->cinto->variationId()))->toBe(0.0);

    // 100,00 em duas: 60,00 e 40,00, nas datas da nota.
    Colecao::ligar($this->biz, ['parcelas_na_compra']);
    $datas = [now()->addDays(30)->toDateString(), now()->addDays(60)->toDateString()];
    $nota = ($this->enviar)(Nota::xml(505, [['CT-9', $this->ean, 'CINTO COURO', 4, 100.0]], [], [[$datas[0], 60], [$datas[1], 40]]))->json('id');
    $compra = ($this->gerar)($nota, [($this->existe)($this->cinto->variationId(), 4)], ['parcelas' => true])->assertOk()->json('compra_id');
    expect(DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'compra')->where('origem_id', $compra)->where('status', '!=', 'cancelado')->orderBy('vencimento')->get()
        ->map(fn ($t) => [substr((string) $t->vencimento, 0, 10), (float) $t->valor_aberto])->all())->toBe([[$datas[0], 60.0], [$datas[1], 40.0]]);
});

it('UC-VLOJ-303 · linha única de 12 peças só entra quando a soma por cor e tamanho dá 12; nada é gravado pela metade', function () {
    $nota = ($this->enviar)(Nota::xml(506, [['VF-1', null, 'VESTIDO MIDI', 12, 600.0]]))->json('id');
    $antes = [DB::table('products')->where('business_id', $this->biz)->count(), DB::table('transactions')->where('business_id', $this->biz)->count()];
    foreach ([['P/Preto' => 5, 'M/Preto' => 6], ['P/Preto' => 7, 'M/Preto' => 6], ['P/Preto' => 0]] as $errada) {
        $erro = ($this->gerar)($nota, [($this->nova)('Vestido Midi', $errada)])->assertStatus(422)->json('errors.geral.0');
        expect($erro)->toContain('a nota traz 12');
    }
    expect([DB::table('products')->where('business_id', $this->biz)->count(), DB::table('transactions')->where('business_id', $this->biz)->count()])->toBe($antes);

    ($this->gerar)($nota, [($this->nova)('Vestido Midi', $this->grade)])->assertOk();
    expect(array_map(fn ($id) => ($this->saldo)($id), ($this->variacoes)('Vestido Midi')))->toEqual($this->grade);
    // Sem preço de venda, nasce fora de venda.
    expect((int) DB::table('products')->where('business_id', $this->biz)->where('name', 'Vestido Midi')->value('not_for_selling'))->toBe(1);
});

it('UC-VLOJ-304 · a próxima nota do mesmo fornecedor já vem casada: o cinto direto, o vestido pedindo os tamanhos', function () {
    $linhas = [($this->existe)($this->cinto->variationId(), 4), ($this->nova)('Vestido Midi', $this->grade)];
    ($this->gerar)(($this->enviar)(Nota::xml(507, $this->itens))->json('id'), $linhas)->assertOk();
    DB::table('variations')->where('id', $this->cinto->variationId())->update(['sub_sku' => 'OUTRO']); // sem o código de barras, só a memória casa

    $nota = ($this->enviar)(Nota::xml(508, $this->itens))->json('id');
    $c = ($this->conferir)($nota);
    $v = ($this->variacoes)('Vestido Midi');
    expect($c['linhas'][0]['sugestao'])->toMatchArray(['motivo' => 'lembrada', 'variation_id' => $this->cinto->variationId()])
        ->and($c['linhas'][1]['sugestao'])->toMatchArray(['motivo' => 'lembrada', 'produto' => 'Vestido Midi', 'variation_id' => null])
        ->and($c['fornecedor']['cadastrado']['nome'])->toBe('Confecções Modelo Ltda');
    ($this->gerar)($nota, [($this->existe)($this->cinto->variationId(), 4), ['pecas' => [['variation_id' => $v['P/Preto'], 'quantidade' => 5], ['variation_id' => $v['G/Vinho'], 'quantidade' => 7]]]])->assertOk();
    expect([($this->saldo)($v['P/Preto']), ($this->saldo)($v['G/Vinho']), ($this->saldo)($this->cinto->variationId())])->toBe([7.0, 8.0, 8.0])
        ->and(DB::table('contacts')->where('business_id', $this->biz)->where('tax_number', Nota::CNPJ_FORNECEDOR)->count())->toBe(1);
});

it('UC-VLOJ-305 · nota com uma linha por tamanho cria uma peça só, com o código de barras de cada tamanho; caixa de 6 conta 6 peças', function () {
    $eans = ['7890000000'.random_int(100, 499), '7890000000'.random_int(500, 999)];
    $nota = ($this->enviar)(Nota::xml(509, [['B-P', $eans[0], 'BLUSA P', 3, 90.0], ['B-M', $eans[1], 'BLUSA M', 2, 60.0], ['MEIA', null, 'MEIA CX', 2, 60.0, 'CX']]))->json('id');
    ($this->gerar)($nota, [($this->nova)('Blusa', ['36' => 3]), ($this->nova)('blusa ', ['38' => 2]), ['por_unidade' => 6] + ($this->nova)('Meia', ['' => 12])])->assertOk();

    $v = ($this->variacoes)('Blusa');
    expect(array_map(fn ($id) => ($this->saldo)($id), $v))->toEqual(['36' => 3.0, '38' => 2.0])
        ->and(DB::table('variations')->whereIn('id', $v)->orderBy('id')->pluck('sub_sku')->all())->toBe($eans);
    $meia = ($this->variacoes)('Meia')['DUMMY'];
    // 2 caixas de 6 por 60,00: 12 meias a 5,00.
    expect(($this->saldo)($meia))->toBe(12.0)->and((float) DB::table('purchase_lines')->where('variation_id', $meia)->value('purchase_price_inc_tax'))->toBe(5.0);

    // Criar de novo com um código que já tem dono é recusado, e o motivo diz de quem é.
    $outra = ($this->enviar)(Nota::xml(510, [['B-X', $eans[0], 'OUTRA COISA', 1, 30.0]]))->json('id');
    expect(($this->gerar)($outra, [($this->nova)('Outra', ['' => 1])])->assertStatus(422)->json('errors.geral.0'))->toContain('já é da peça Blusa');
});

it('UC-VLOJ-306 · só com a chave, a permissão e na loja da pessoa; peça, nota e memória da empresa vizinha ficam fora', function () {
    $nota = ($this->enviar)(Nota::xml(511, [['CT-9', $this->ean, 'CINTO COURO', 4, 100.0]]))->json('id');
    $alheia = EstoqueFixture::singleProduct((int) $this->vizinha->id);
    $lojaAlheia = EstoqueFixture::locationId((int) $this->vizinha->id, '-XML-V');
    ($this->gerar)($nota, [($this->existe)($alheia->variationId(), 4)])->assertStatus(422);
    ($this->gerar)($nota, [($this->existe)($this->cinto->variationId(), 4)], ['location_id' => $lojaAlheia])->assertStatus(422);

    $semCadastro = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create'], $this->seededTenant());
    Lojas::entrar($this, $semCadastro);
    ($this->gerar)($nota, [($this->nova)('Peça', ['' => 4])])->assertForbidden();
    ($this->gerar)($nota, [($this->existe)($this->cinto->variationId(), 4)])->assertStatus(422); // fornecedor novo sem permissão de cadastrar

    Colecao::ligar((int) $this->vizinha->id, ['entrada_xml']);
    Lojas::entrar($this, $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'product.create'], $this->vizinha));
    expect(($this->conferir)($nota))->toBeNull()->and(array_column(Colecao::props($this, '/loja/entrada-xml')['notas'], 'id'))->not->toContain($nota);
    $this->postJson("/loja/entrada-xml/{$nota}/compra", ['location_id' => $lojaAlheia, 'chegou' => true, 'parcelas' => false, 'linhas' => [['item_id' => 1, 'pecas' => []]]])->assertNotFound();

    Lojas::entrar($this, $this->usuarioComPermissoes(['purchase.view'], $this->seededTenant()));
    $this->get('/loja/entrada-xml')->assertForbidden();
    Colecao::ligar($this->biz, ['entrada_xml'], false);
    Lojas::entrar($this, $this->compradora);
    $this->get('/loja/entrada-xml')->assertNotFound();
    ($this->enviar)('<x/>')->assertNotFound();
});

it('UC-VLOJ-534 · a mesma nota pelo XML e pela foto, em qualquer ordem, só entra de novo se a pessoa confirmar', function () {
    Colecao::ligar($this->biz, ['entrada_xml', 'compra_pela_foto']);
    // CONTA À MÃO: 4 cintos a 25,00 = 100,00. O XML põe 4 no estoque; confirmar a segunda nota põe mais 4.
    $cinto = $this->cinto->variationId();
    $fornecedor = Lojas::contato($this->biz, (int) $this->compradora->id, 'supplier');
    DB::table('contacts')->where('id', $fornecedor)->update(['tax_number' => Nota::CNPJ_FORNECEDOR]);
    $foto = fn (?string $numero, array $mais = [], ?int $de = null) => $this->postJson('/loja/ia/compra/gravar', $mais + ['contact_id' => $de ?? $fornecedor, 'location_id' => $this->loja, 'numero' => $numero,
        'itens' => [['variation_id' => $cinto, 'quantidade' => 4, 'custo' => 25]]]);
    $compras = fn () => DB::table('transactions')->where('business_id', $this->biz)->where('type', 'purchase')->where('contact_id', $fornecedor)->count();
    $xml = fn (int $n) => (int) ($this->enviar)(Nota::xml($n, [['CT-9', $this->ean, 'CINTO COURO', 4, 100.0]]))->assertOk()->json('id');
    $linha = [($this->existe)($cinto, 4)];

    // XML primeiro, foto depois.
    ($this->gerar)($xml(511), $linha)->assertOk();
    foreach (['511', 'NF 000.511', '511-1'] as $escrito) {
        $foto($escrito)->assertStatus(422)->assertJsonValidationErrors('repetida');
    }
    expect($compras())->toBe(1);
    $foto('5110')->assertOk(); // outra nota
    $outro = Lojas::contato($this->biz, (int) $this->compradora->id, 'supplier');
    $foto('511', [], $outro)->assertOk(); // mesmo número, outro fornecedor
    $foto('511', ['confirmar_repetida' => true])->assertOk();
    expect($compras())->toBe(3)->and(($this->saldo)($cinto))->toBe(4.0); // a da foto nasce pendente

    // Foto (ou digitada) primeiro, XML depois.
    $foto('NF-512')->assertOk();
    $nota = $xml(512);
    ($this->gerar)($nota, $linha)->assertStatus(422)->assertJsonValidationErrors('repetida')->assertJsonPath('message', 'A compra NF-512 deste fornecedor já foi lançada.');
    expect(($this->saldo)($cinto))->toBe(4.0)->and(DB::table('nfe_dfe_recebidos')->where('id', $nota)->value('transaction_id'))->toBeNull();
    ($this->gerar)($nota, $linha, ['confirmar_repetida' => true])->assertOk();
    expect(($this->saldo)($cinto))->toBe(8.0)->and($compras())->toBe(5);
    // [T0] a compra da vizinha com o mesmo número não conta.
    $dela = Lojas::contato((int) $this->vizinha->id, EstoqueFixture::userId((int) $this->vizinha->id), 'supplier');
    DB::table('transactions')->insert(['business_id' => $this->vizinha->id, 'type' => 'purchase', 'status' => 'received', 'contact_id' => $dela, 'ref_no' => '513', 'transaction_date' => now(),
        'created_by' => EstoqueFixture::userId((int) $this->vizinha->id), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $foto('513')->assertOk();
});
