<?php

declare(strict_types=1);

use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture as S;

/**
 * Cotação entre fornecedores (US-COM-036) e conferência da mercadoria (tela da US-COM-034), desligadas por empresa.
 *
 * Contrato: resources/js/Pages/Compras/Cotacoes.casos.md (UC-COTA-01 a 04) e Conferencia.casos.md (UC-CONF-01 a 03).
 *
 * @covers-us US-COM-036
 * @covers-us US-COM-034
 * @covers-us US-ESTOQUE-012
 */
uses(DatabaseTransactions::class);

const COTA_PERMISSOES = ['purchase_order.create', 'purchase_order.view_all', 'purchase.update', 'superadmin'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    foreach (['cotacao_de_compra', 'conferencia_no_recebimento'] as $r) {
        app(RegrasDeSuprimentos::class)->definir(S::BIZ, $r, true);
    }
});

it('UC-COTA-01 · compara preço, prazo e frete, e fechar gera um pedido por fornecedor com o frete dele', function () {
    S::entrar($this, COTA_PERMISSOES);
    $local = S::local();
    [$a, $b] = [S::fornecedor(), S::fornecedor()];
    [$lona, $tinta] = [EstoqueFixture::singleProduct(S::BIZ), EstoqueFixture::singleProduct(S::BIZ)];
    $c = $this->postJson('/compras/cotacoes', ['location_id' => $local, 'fornecedores' => [$a, $b], 'itens' => [
        ['variation_id' => $lona->variationId(), 'quantidade' => 10], ['variation_id' => $tinta->variationId(), 'quantidade' => 2.5],
    ]])->assertOk()->json('cotacao');
    [$i1, $i2] = array_column($c['itens'], 'id');
    $responder = fn (int $f, $frete, $p1, $p2) => $this->postJson("/compras/cotacoes/{$c['id']}/responder", ['fornecedor_id' => $f, 'frete' => $frete,
        'itens' => [['id' => $i1, 'preco' => $p1, 'prazo' => 5], ['id' => $i2, 'preco' => $p2, 'prazo' => 9]]])->assertOk()->json('cotacao');
    $responder($a, 30, 9.5, 20.125);
    $c = $responder($b, null, 10, 18);
    expect(array_column($c['itens'], 'melhor'))->toBe([$a, $b])->and(array_column($c['fornecedores'], 'frete'))->toEqual([30, null]);

    // A pessoa troca o vencedor do segundo item: tudo com A. 10 × 9,50 + 2,5 × 20,125 = 145,3125 + 30 de frete.
    $c = $this->postJson("/compras/cotacoes/{$c['id']}/fechar", ['escolhas' => [$i2 => $a]])->assertOk()->json('cotacao');
    expect($c['status'])->toBe('fechada')->and($c['pedidos'])->toHaveCount(1);
    $pedido = DB::table('transactions')->find($c['pedidos'][0]['id']);
    expect([(int) $pedido->contact_id, $pedido->status, (float) $pedido->total_before_tax, (float) $pedido->shipping_charges, (float) $pedido->final_total])
        ->toBe([$a, 'ordered', 145.3125, 30.0, 175.3125]);
    $this->postJson("/compras/cotacoes/{$c['id']}/fechar")->assertStatus(422);
});

it('UC-COTA-02 · a cotação nasce da requisição, com os itens dela', function () {
    S::entrar($this, COTA_PERMISSOES);
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $req = DB::table('transactions')->insertGetId(['business_id' => S::BIZ, 'location_id' => $local, 'type' => 'purchase_requisition', 'status' => 'ordered', 'ref_no' => 'RQ1',
        'transaction_date' => now(), 'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('purchase_lines')->insert(['transaction_id' => $req, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 7, 'purchase_price' => 0, 'purchase_price_inc_tax' => 0, 'item_tax' => 0]);
    $c = $this->postJson('/compras/cotacoes', ['requisicao_id' => $req, 'fornecedores' => [S::fornecedor()]])->assertOk()->json('cotacao');
    expect(array_map(fn ($i) => [$i['variation_id'], (float) $i['quantidade']], $c['itens']))->toBe([[$p->variationId(), 7.0]]);
    $this->postJson("/compras/cotacoes/{$c['id']}/fechar")->assertStatus(422);
    expect(DB::table('compras_cotacoes')->where('id', $c['id'])->value('status'))->toBe('aberta');
});

it('UC-COTA-03 · cada item mostra o que já foi pago, por fornecedor: último, menor e quantas compras', function () {
    S::entrar($this, COTA_PERMISSOES);
    $local = S::local();
    [$a, $b] = [S::fornecedor(), S::fornecedor()];
    $p = EstoqueFixture::singleProduct(S::BIZ);
    foreach ([[$a, 9, 40], [$a, 11, 10], [$b, 8, 20], [$b, 0, 5]] as [$f, $custo, $dias]) {
        $linha = S::lote($p, $local, 1, $custo, [], $dias);
        DB::table('transactions')->where('id', DB::table('purchase_lines')->where('id', $linha)->value('transaction_id'))->update(['contact_id' => $f]);
    }
    $c = $this->postJson('/compras/cotacoes', ['location_id' => $local, 'fornecedores' => [$a], 'itens' => [['variation_id' => $p->variationId(), 'quantidade' => 1]]])->json('cotacao');
    expect(array_map(fn ($x) => [$x['fornecedor_id'], (float) $x['ultimo'], (float) $x['menor'], $x['compras']], $c['itens'][0]['ja_pago']))
        ->toBe([[$a, 11.0, 9.0, 2], [$b, 8.0, 8.0, 1]]);
});

it('UC-COTA-04 [T0] · fornecedor, produto, filial ou cotação de fora: nada abre nem grava', function () {
    S::entrar($this, COTA_PERMISSOES);
    [$local, $f] = [S::local(), S::fornecedor()];
    [$p, $vizinho] = [EstoqueFixture::singleProduct(S::BIZ), EstoqueFixture::singleProduct(S::VIZINHA)];
    $corpo = fn (array $x = []) => array_merge(['location_id' => $local, 'fornecedores' => [$f], 'itens' => [['variation_id' => $p->variationId(), 'quantidade' => 1]]], $x);
    $this->postJson('/compras/cotacoes', $corpo(['fornecedores' => [S::fornecedor(S::VIZINHA)]]))->assertStatus(422);
    $this->postJson('/compras/cotacoes', $corpo(['itens' => [['variation_id' => $vizinho->variationId(), 'quantidade' => 1]]]))->assertStatus(422);
    $id = $this->postJson('/compras/cotacoes', $corpo())->json('cotacao.id');
    $this->get("/compras/cotacoes?cotacao={$id}")->assertInertia(fn (AssertableInertia $i) => $i->component('Compras/Cotacoes', false)->where('cotacao.id', $id));
    DB::table('compras_cotacoes')->where('id', $id)->update(['business_id' => S::VIZINHA]);
    $this->postJson("/compras/cotacoes/{$id}/cancelar")->assertNotFound();
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'cotacao_de_compra', null);
    $this->get('/compras/cotacoes')->assertNotFound();
});

/** Compra recebida de 10 a 12,50, lançada pela rota. */
function confCompra(object $test, int $local, &$p): object
{
    $p = EstoqueFixture::singleProduct(S::BIZ);
    S::entrar($test, [...COTA_PERMISSOES, 'purchase.create', 'purchase.view']);

    return S::comprar($test, $local, S::fornecedor(), [S::item($p, '10', '12,5')], '125');
}

it('UC-CONF-01 · o que faltou e o que veio com defeito saem do saldo como devolução, uma vez só', function () {
    $local = S::local();
    $compra = confCompra($this, $local, $p);
    $linha = (int) DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('id');
    $enviar = fn (array $l) => $this->post("/compras/{$compra->id}/conferencia", ['linhas' => [['id' => $linha] + $l]]);
    $enviar(['boa' => 7, 'defeito' => 1])->assertSessionHasErrors('linhas.0.motivo');
    $enviar(['boa' => 11, 'defeito' => 0])->assertSessionHasErrors('linhas.0.boa');
    expect(S::saldo($p, $local))->toBe(10.0);

    $enviar(['boa' => 7, 'defeito' => 1, 'motivo' => 'amassado'])->assertSessionHasNoErrors();
    expect(S::saldo($p, $local))->toBe(7.0)
        ->and((float) DB::table('transactions')->where('return_parent_id', $compra->id)->value('final_total'))->toBe(37.5)
        ->and(DB::table('compras_inspecoes')->where('purchase_line_id', $linha)->value('motivo'))->toBe('1 com defeito: amassado; faltou 2');
    $enviar(['boa' => 7, 'defeito' => 0])->assertSessionHasErrors();
    expect(S::saldo($p, $local))->toBe(7.0);
});

it('UC-CONF-02 · na conferência cega a quantidade da compra não sai do servidor até conferir', function () {
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'conferencia_cega', true);
    $local = S::local();
    $compra = confCompra($this, $local, $p);
    $this->get("/compras/{$compra->id}/conferencia")->assertInertia(fn (AssertableInertia $i) => $i->component('Compras/Conferencia', false)->where('linhas.0.quantidade', null)->where('linhas.0.conferida', null));
    $linha = (int) DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('id');
    $this->post("/compras/{$compra->id}/conferencia", ['linhas' => [['id' => $linha, 'boa' => 10, 'defeito' => 0]]]);
    $this->get("/compras/{$compra->id}/conferencia")->assertInertia(fn (AssertableInertia $i) => $i->where('linhas.0.quantidade', fn ($q) => (float) $q === 10.0)->where('linhas.0.conferida.resultado', 'aprovado'));
});

it('UC-CONF-03 [T0] · compra de fora, sem permissão ou desligada: não abre', function () {
    $local = S::local();
    $compra = confCompra($this, $local, $p);
    $url = "/compras/{$compra->id}/conferencia";
    $this->get($url)->assertOk();
    DB::table('transactions')->where('id', $compra->id)->update(['business_id' => S::VIZINHA]);
    $this->get($url)->assertNotFound();
    DB::table('transactions')->where('id', $compra->id)->update(['business_id' => S::BIZ]);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'conferencia_no_recebimento', null);
    $this->get($url)->assertNotFound();
});

it('UC-SUPRI-09 · o fornecedor responde pelo link, sem login, e só vê o que é dele', function () {
    S::entrar($this, ['purchase_order.create', 'superadmin']);
    [$a, $b] = [S::fornecedor(), S::fornecedor()];
    DB::table('contacts')->where('id', $b)->update(['supplier_business_name' => 'Concorrente Secreto']);
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $q = EstoqueFixture::singleProduct(S::BIZ);
    $c = $this->postJson('/compras/cotacoes', ['location_id' => S::local(), 'fornecedores' => [$a, $b], 'itens' => [['variation_id' => $p->variationId(), 'quantidade' => 10], ['variation_id' => $q->variationId(), 'quantidade' => 4]]])->json('cotacao');
    $pedirLink = fn (int $f) => $this->postJson("/compras/cotacoes/{$c['id']}/link", ['fornecedor_id' => $f]);
    $pedirLink($a)->assertNotFound(); // desligado
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'cotacao_pelo_link', true);
    $pedirLink(S::fornecedor())->assertStatus(422);
    $url = $pedirLink($a)->assertOk()->json('link');
    expect($pedirLink($a)->json('link'))->toBe($url)->and($pedirLink($b)->json('link'))->not->toBe($url)
        ->and(DB::table('compras_cotacao_links')->where('cotacao_id', $c['id'])->pluck('chave')->contains(basename($url)))->toBeFalse();
    $this->postJson("/compras/cotacoes/{$c['id']}/responder", ['fornecedor_id' => $b, 'frete' => 77.31, 'itens' => [['id' => $c['itens'][0]['id'], 'preco' => 41.57, 'prazo' => 2]]])->assertOk();

    $caminho = parse_url($url, PHP_URL_PATH);
    auth()->logout();
    $this->flushSession();
    $this->get($caminho)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee($c['ref'])->assertDontSee('Concorrente Secreto')->assertDontSee('41,57')->assertDontSee('77,31');
    [$i1, $i2] = [$c['itens'][0]['id'], $c['itens'][1]['id']];
    $this->post($caminho, ['itens' => [$i1 => ['preco' => 'abc']]])->assertSessionHasErrors('itens');
    $this->post($caminho, ['itens' => [$i1 => ['preco' => '1.234,56', 'prazo' => '7'], $i2 => ['preco' => '9,5']], 'frete' => '80'])->assertRedirect();
    $gravado = fn () => DB::table('compras_cotacao_respostas')->where('cotacao_id', $c['id'])->where('contact_id', $a)->orderBy('item_id')->get()->map(fn ($r) => [(float) $r->preco_unitario, $r->prazo_dias])->all();
    expect($gravado())->toBe([[1234.56, 7], [9.5, null]])
        ->and((float) DB::table('compras_cotacao_fornecedores')->where('cotacao_id', $c['id'])->where('contact_id', $a)->value('frete'))->toBe(80.0)
        ->and((float) DB::table('compras_cotacao_respostas')->where('cotacao_id', $c['id'])->where('contact_id', $b)->value('preco_unitario'))->toBe(41.57);
    // Apagou o segundo item: a resposta antiga dele não vale mais.
    $this->post($caminho, ['itens' => [$i1 => ['preco' => '12,00'], $i2 => ['preco' => '']]])->assertRedirect();
    expect($gravado())->toBe([[12.0, null]]);

    DB::table('compras_cotacoes')->where('id', $c['id'])->update(['status' => 'fechada']);
    $this->get($caminho)->assertNotFound()->assertSee('não está mais aberta');
    $this->post($caminho, ['itens' => [$i1 => ['preco' => '1,00']]]);
    expect($gravado())->toBe([[12.0, null]]);
    $this->get('/cotacao/'.str_repeat('a', 64))->assertNotFound();
});

it('UC-SUPRI-41 · o PDF do pedido sai para quem pode vê-lo, e não para outra empresa', function () {
    $quem = S::entrar($this, ['purchase_order.view_own', 'superadmin']);
    $local = S::local();
    $pedido = fn (int $biz, int $dono, int $onde) => (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => $onde, 'contact_id' => S::fornecedor($biz), 'type' => 'purchase_order', 'status' => 'ordered', 'payment_status' => 'due', 'ref_no' => 'PO2026/0001',
        'transaction_date' => now(), 'total_before_tax' => 30, 'final_total' => 30, 'created_by' => $dono, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $meu = $pedido(S::BIZ, $quem->id, $local);
    $p = EstoqueFixture::singleProduct(S::BIZ);
    DB::table('purchase_lines')->insert(['transaction_id' => $meu, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 3, 'pp_without_discount' => 10, 'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $r = $this->get("/download-purchase-order/{$meu}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr((string) $r->getContent(), 0, 5))->toBe('%PDF-')->and($r->headers->get('Content-Disposition'))->toContain('PO-PO2026-0001.pdf');
    $this->get('/download-purchase-order/'.$pedido(S::BIZ, EstoqueFixture::userId(S::BIZ), $local).'/pdf')->assertNotFound();
    $this->get('/download-purchase-order/'.$pedido(S::VIZINHA, $quem->id, S::local(S::VIZINHA)).'/pdf')->assertNotFound();
});

it('UC-COTA-05 · sem ver preço de compra, a cotação não conta o que já foi pago; quem só acompanha não vê valor nenhum', function () {
    S::entrar($this, [...COTA_PERMISSOES, 'view_purchase_price']);
    $local = S::local();
    $f = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    DB::table('transactions')->where('id', DB::table('purchase_lines')->where('id', S::lote($p, $local, 5, 7.77))->value('transaction_id'))->update(['contact_id' => $f]);
    $id = $this->postJson('/compras/cotacoes', ['location_id' => $local, 'fornecedores' => [$f], 'itens' => [['variation_id' => $p->variationId(), 'quantidade' => 2]]])->assertOk()->json('cotacao.id');
    $item = DB::table('compras_cotacao_itens')->where('cotacao_id', $id)->value('id');
    $responder = fn () => $this->postJson("/compras/cotacoes/{$id}/responder", ['fornecedor_id' => $f, 'frete' => 3, 'itens' => [['id' => $item, 'preco' => 8.88, 'prazo' => 2]]])->assertOk()->json('cotacao.itens.0');
    expect($responder())->toMatchArray(['ja_pago' => [['ultimo' => 7.77] + $responder()['ja_pago'][0]]]);

    S::entrar($this, COTA_PERMISSOES);
    expect($responder()['ja_pago'])->toHaveCount(1); // sem a regra, como sempre foi
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'custo_so_para_quem_ve', true);
    expect($responder())->toMatchArray(['ja_pago' => [], 'melhor' => $f]);

    S::entrar($this, ['purchase_order.view_all']);
    $this->get("/compras/cotacoes?cotacao={$id}")->assertInertia(fn (AssertableInertia $i) => $i->component('Compras/Cotacoes', false)
        ->where('cotacao.ve_preco', false)->where('cotacao.itens.0.ja_pago', [])->where('cotacao.itens.0.respostas.0.preco', null)->where('cotacao.fornecedores.0.frete', null));
});
