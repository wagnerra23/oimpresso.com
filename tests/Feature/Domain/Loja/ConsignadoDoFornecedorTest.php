<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Mercadoria consignada pelo fornecedor (chave `consignado_do_fornecedor`), pelas rotas de /loja/consignados.
 *
 * CONTA À MÃO: entram 10 bolsas a 40,00 (400,00 de mercadoria, dívida zero)
 *   vende 3                → a pagar 120,00; acerta 3 → conta a pagar de 120,00
 *   vende 2, cliente devolve 1 das já acertadas → vendidas 4, acertadas 3 → a pagar 40,00
 *   devolve 6 ao fornecedor → na loja 10 − 4 − 6 = 0; crédito nenhum
 *   total pago 160,00 = 4 vendidas × 40,00
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-CSF-'.uniqid());
    $this->dona = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.view', 'purchase.update', 'purchase.delete', 'sell.create', 'sell.view', 'direct_sell.access', 'access_sell_return'], $this->empresa);
    $this->bolsa = EstoqueFixture::singleProduct($this->biz);
    $this->fornecedor = Lojas::contato($this->biz, (int) $this->dona->id, 'supplier');
    $this->cliente = Lojas::contato($this->biz, (int) $this->dona->id, 'customer');
    Colecao::ligar($this->biz, ['consignado_do_fornecedor']);
    Lojas::entrar($this, $this->dona);

    $this->receber = fn (float $qtd = 10, array $extra = []) => $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/consignados', $extra + ['contact_id' => $this->fornecedor, 'location_id' => $this->loja, 'acertar_ate' => now()->addDays(30)->toDateString(),
        'pecas' => [['variation_id' => $this->bolsa->variationId(), 'quantidade' => $qtd, 'custo' => 40]]]);
    $this->vender = function (float $qtd): int {
        $this->post('/pos', Lojas::venda($this->bolsa, 0, $this->loja, $this->cliente, $qtd));

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->max('id');
    };
    $this->ver = fn (int $id) => Colecao::props($this, "/loja/consignados?ver={$id}", 'Loja/Consignado/Index')['aberto'];
    $this->linha = fn (int $id) => (int) DB::table('purchase_lines')->where('transaction_id', $id)->value('id');
    $this->acertar = fn (int $id, float $qtd) => $this->postJson("/loja/consignados/{$id}/acertar", ['linhas' => [['id' => ($this->linha)($id), 'quantidade' => $qtd]]]);
    $this->devolver = fn (int $id, float $qtd) => $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson("/loja/consignados/{$id}/devolver", ['linhas' => [['id' => ($this->linha)($id), 'quantidade' => $qtd]]]);
    $this->saldo = fn () => EstoqueFixture::currentStock($this->bolsa, 0, $this->loja);
    /** Em aberto nas contas a pagar deste fornecedor. */
    $this->deve = fn () => (float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_id', $this->fornecedor)->where('tipo', 'pagar')->where('status', '!=', 'cancelado')->sum('valor_aberto');
});

it('UC-VLOJ-325 · entra no estoque sem dívida; vender gera o que pagar; o acerto vira conta a pagar só do vendido', function () {
    $id = ($this->receber)()->assertOk()->json('id');
    expect([($this->saldo)(), ($this->deve)()])->toBe([10.0, 0.0])->and((float) DB::table('transactions')->where('id', $id)->value('final_total'))->toBe(0.0);
    ($this->acertar)($id, 1)->assertStatus(422); // nada vendido ainda

    ($this->vender)(3);
    $c = ($this->ver)($id);
    expect(collect($c)->only(['recebeu', 'vendeu', 'em_loja', 'a_pagar'])->all())->toEqual(['recebeu' => 10, 'vendeu' => 3, 'em_loja' => 7, 'a_pagar' => 120]);
    ($this->acertar)($id, 4)->assertStatus(422);
    ($this->acertar)($id, 3)->assertOk()->assertJson(['valor' => 120]);
    expect([($this->deve)(), ($this->saldo)()])->toBe([120.0, 7.0])->and(($this->ver)($id)['a_pagar'])->toEqual(0);
    ($this->acertar)($id, 3)->assertStatus(422); // o mesmo vendido não é pago duas vezes
});

it('UC-VLOJ-326 · peça que a cliente devolve sai da conta; devolver o resto não gera crédito, e no fim pagou só o vendido', function () {
    $id = ($this->receber)()->json('id');
    $venda = ($this->vender)(3);
    ($this->acertar)($id, 3)->assertOk();
    ($this->vender)(2);
    // A cliente devolve 1 da primeira venda, já acertada: o servidor desfaz pela mesma conta do núcleo.
    $linhaDaVenda = \App\TransactionSellLine::where('transaction_id', $venda)->first();
    $this->post('/sell-return', ['transaction_id' => $venda, 'transaction_date' => now()->format('d/m/Y H:i'), 'invoice_no' => '', 'discount_type' => 'fixed', 'discount_amount' => 0, 'tax_id' => '', 'tax_amount' => 0, 'tax_percent' => 0,
        'products' => [['sell_line_id' => $linhaDaVenda->id, 'quantity' => 1, 'unit_price_inc_tax' => 20]]]);
    expect(($this->saldo)())->toBe(6.0);
    $l = ($this->ver)($id)['linhas'][0];
    expect([$l['vendeu'], $l['acertado'], $l['a_acertar'], $l['em_loja']])->toEqual([4, 3, 1, 6]);
    ($this->acertar)($id, 1)->assertOk()->assertJson(['valor' => 40]);

    ($this->devolver)($id, 7)->assertStatus(422);
    ($this->devolver)($id, 6)->assertOk();
    $c = ($this->ver)($id);
    expect([($this->saldo)(), ($this->deve)(), $c['em_loja'], $c['encerrado']])->toEqual([0.0, 160.0, 0, true]);
    // Segundo caminho: a devolução vale zero (nenhum crédito) e os acertos somam 4 × 40,00.
    expect((float) DB::table('transactions')->where('return_parent_id', $id)->sum('final_total'))->toBe(0.0)->and(array_sum(array_column($c['acertos'], 'valor')))->toEqual(160);
});

it('UC-VLOJ-327 · peça perdida ou mandada a outra loja não é cobrada sozinha, mas pode entrar no acerto; excluir o acerto desfaz', function () {
    $id = ($this->receber)()->json('id');
    ($this->vender)(1);
    DB::table('purchase_lines')->where('id', ($this->linha)($id))->update(['quantity_adjusted' => 2]);
    $l = ($this->ver)($id)['linhas'][0];
    expect([$l['a_acertar'], $l['saiu'], $l['em_loja']])->toEqual([1, 2, 7]);
    $acerto = ($this->acertar)($id, 2)->assertOk()->json('id'); // a vendida e uma das perdidas
    $l = ($this->ver)($id)['linhas'][0];
    expect([$l['a_acertar'], $l['saiu'], ($this->deve)()])->toEqual([0, 1, 80.0]);

    $this->deleteJson("/purchases/{$acerto}", [], ['X-Requested-With' => 'XMLHttpRequest'])->assertJson(['success' => true]);
    $l = ($this->ver)($id)['linhas'][0];
    expect([$l['a_acertar'], $l['saiu'], ($this->deve)()])->toEqual([1, 2, 0.0]);
});

it('UC-VLOJ-328 · as telas comuns de compra não transformam o consignado em dívida nem em crédito', function () {
    $id = ($this->receber)()->json('id');
    $linha = ($this->linha)($id);
    $corpo = Lojas::compra($this->bolsa, 0, $this->loja, $this->fornecedor, 10);
    $corpo['purchases'][0]['purchase_line_id'] = $linha;
    $this->put("/purchases/{$id}", $corpo)->assertStatus(422);
    $this->post('/purchase-return', ['transaction_id' => $id, 'returns' => [$linha => '2'], 'tax_id' => '', 'tax_amount' => 0, 'tax_percent' => 0])->assertRedirect();
    expect([($this->saldo)(), ($this->deve)()])->toBe([10.0, 0.0])->and(DB::table('transactions')->where('return_parent_id', $id)->exists())->toBeFalse();

    ($this->vender)(1);
    $this->deleteJson("/purchases/{$id}", [], ['X-Requested-With' => 'XMLHttpRequest'])->assertJson(['success' => false]);
    $outro = ($this->receber)(5)->json('id');
    $this->deleteJson("/purchases/{$outro}", [], ['X-Requested-With' => 'XMLHttpRequest'])->assertJson(['success' => true]); // ninguém mexeu: pode sair
    expect(($this->saldo)())->toBe(9.0);
});

it('UC-VLOJ-329 · só com a chave, a permissão e nas lojas da pessoa; fornecedor, peça e consignado da vizinha ficam fora', function () {
    $id = ($this->receber)()->json('id');
    $vizinha = $this->seededSupportClientTenant();
    $alheia = EstoqueFixture::singleProduct((int) $vizinha->id);
    ($this->receber)(1, ['pecas' => [['variation_id' => $alheia->variationId(), 'quantidade' => 1, 'custo' => 1]]])->assertStatus(422);
    ($this->receber)(1, ['contact_id' => Lojas::contato((int) $vizinha->id, (int) $this->dona->id, 'supplier')])->assertStatus(422);

    Colecao::ligar((int) $vizinha->id, ['consignado_do_fornecedor']);
    Lojas::entrar($this, $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.update'], $vizinha));
    expect(($this->ver)($id))->toBeNull();
    ($this->acertar)($id, 1)->assertNotFound();
    ($this->devolver)($id, 1)->assertNotFound();

    $outra = EstoqueFixture::locationId($this->biz, '-CSF-OUTRA');
    Lojas::entrar($this, Lojas::daLoja($this->usuarioComPermissoes(['purchase.create'], $this->empresa), [$outra]));
    expect(($this->ver)($id))->toBeNull();
    ($this->acertar)($id, 1)->assertNotFound();
    ($this->devolver)($id, 1)->assertForbidden();

    Colecao::ligar($this->biz, ['consignado_do_fornecedor'], false);
    Lojas::entrar($this, $this->dona);
    $this->get('/loja/consignados')->assertNotFound();
});

it('UC-VLOJ-605 · seis cliques em receber e em devolver o consignado contam uma vez; o acerto repetido já era recusado', function () {
    $seis = fn (string $url, array $corpo) => array_map(fn () => $this->withHeader('X-Chave-De-Envio', 'clique-consig')->postJson($url, $corpo)->assertOk()->json(), range(1, 6));
    $id = $seis('/loja/consignados', ['contact_id' => $this->fornecedor, 'location_id' => $this->loja, 'acertar_ate' => null, 'pecas' => [['variation_id' => $this->bolsa->variationId(), 'quantidade' => 10, 'custo' => 40]]])[0]['id'];
    expect(($this->saldo)())->toBe(10.0);
    $seis("/loja/consignados/{$id}/devolver", ['linhas' => [['id' => ($this->linha)($id), 'quantidade' => 1]]]);
    expect(($this->saldo)())->toBe(9.0);
    ($this->vender)(4);
    $r = array_map(fn () => ($this->acertar)($id, 4)->status(), range(1, 6));
    expect($r)->toBe([200, 422, 422, 422, 422, 422])->and(($this->deve)())->toBe(160.0); // 4 × 40,00
});
