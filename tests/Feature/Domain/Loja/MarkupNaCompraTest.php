<?php

declare(strict_types=1);

use App\Services\Loja\MarkupNaCompra;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Preço sugerido pelo markup no detalhe da compra (chave `markup_na_compra`).
 *
 * CONTA À MÃO (markup 120%, final ,90)
 *   custo 10,00 → 22,00 → 22,90      custo 50,00 → 110,00 → 110,90      54,50 → 119,90 → 119,90
 *   M/Preto e P/Preto a 10,00, venda hoje 20,00 → sugestão 22,90; margem depois de aceitar (22,90 − 10) ÷ 10 = 129%
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-MKP');
    $this->dona = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.view', 'product.update'], $empresa);
    app(RegrasDaLoja::class)->definir($this->biz, 'markup_na_compra', 120);
    Lojas::entrar($this, $this->dona);
    $this->peca = Colecao::peca($this->biz, 'Polo MKP '.uniqid(), null, ['M/Preto', 'P/Preto']);
    [$this->m, $this->p] = array_column($this->peca->variations, 'variation_id');
    $fornecedor = Lojas::contato($this->biz, (int) $this->dona->id, 'supplier');
    $linha = fn (int $v) => ['product_id' => $this->peca->productId, 'variation_id' => $v, 'quantity' => '3', 'pp_without_discount' => '10', 'discount_percent' => '0', 'item_tax' => '0', 'tax_id' => '',
        'purchase_price' => '10', 'purchase_price_inc_tax' => '10', 'purchase_line_tax_id' => ''];
    $this->comprar = function (string $situacao = 'received') use ($fornecedor, $linha): int {
        $this->post('/purchases', Lojas::compra($this->peca, 0, $this->loja, $fornecedor, 1, ['status' => $situacao, 'purchases' => [$linha($this->m), $linha($this->p)], 'total_before_tax' => '60', 'final_total' => '60']))->assertSessionHas('status.success', 1);

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'purchase')->max('id');
    };
    $this->compra = ($this->comprar)();
    $this->sugerir = fn (?int $compra = null, float $markup = 120) => $this->postJson('/loja/preco-da-compra/'.($compra ?? $this->compra).'/sugerir', ['markup' => $markup, 'termina_em_90' => true]);
    $this->propostas = fn () => Colecao::props($this, "/purchases/{$this->compra}", 'Purchase/Show', 'precos_propostos')['precos_propostos']['itens'];
    $this->preco = fn (int $v) => (float) DB::table('variations')->where('id', $v)->value('sell_price_inc_tax');
});

it('UC-VLOJ-310 · o preço é o custo mais o markup, subindo até o próximo final ,90', function () {
    expect(array_map(fn ($c) => MarkupNaCompra::preco(...$c), [[10.0, 120.0], [50.0, 120.0], [54.5, 120.0], [49.95, 100.0], [10.0, 0.0], [0.0, 120.0], [50.0, 120.0, false]]))
        ->toBe([22.9, 110.9, 119.9, 99.9, 10.9, 0.0, 110.0]);
});

it('UC-VLOJ-311 · sugere sem mudar o preço; aceitar muda só a peça aceita, recusar deixa como estava', function () {
    expect(Colecao::props($this, "/purchases/{$this->compra}", 'Purchase/Show')['markup_na_compra'])->toEqual(120);
    ($this->sugerir)()->assertOk()->assertJson(['sugeridas' => 2]);
    $itens = ($this->propostas)();
    expect(array_map(fn ($i) => [$i['variacao'], (float) $i['custo_depois'], (float) $i['preco_antes'], (float) $i['preco_proposto']], $itens))->toBe([['M/Preto', 10.0, 20.0, 22.9], ['P/Preto', 10.0, 20.0, 22.9]]);
    expect([($this->preco)($this->m), ($this->preco)($this->p)])->toBe([20.0, 20.0]);

    $this->postJson("/loja/preco-da-compra/{$this->compra}/aceitar", ['ids' => [$itens[0]['id']]])->assertOk()->assertExactJson(['aceitas' => 1, 'ficaram' => 0]);
    $this->postJson("/loja/preco-da-compra/propostas/{$itens[1]['id']}/recusar")->assertOk();
    expect([($this->preco)($this->m), ($this->preco)($this->p)])->toBe([22.9, 20.0])
        ->and((float) DB::table('variations')->where('id', $this->m)->value('profit_percent'))->toBe(129.0);
    // Outro markup troca só o que está pendente; quem já está no preço não volta à fila.
    ($this->sugerir)()->assertOk()->assertJson(['sugeridas' => 1]);
});

it('UC-VLOJ-312 · aceitar todas de uma vez; preço mexido depois da sugestão não é atropelado; peça sem preço volta a vender', function () {
    ($this->sugerir)()->assertOk();
    DB::table('variations')->where('id', $this->p)->update(['sell_price_inc_tax' => 25]);
    $this->postJson("/loja/preco-da-compra/{$this->compra}/aceitar", [])->assertOk()->assertExactJson(['aceitas' => 1, 'ficaram' => 1]);
    expect([($this->preco)($this->m), ($this->preco)($this->p)])->toBe([22.9, 25.0]);

    DB::table('variations')->whereIn('id', [$this->m, $this->p])->update(['sell_price_inc_tax' => 0]);
    DB::table('products')->where('id', $this->peca->productId)->update(['not_for_selling' => 1]);
    ($this->sugerir)()->assertOk()->assertJson(['sugeridas' => 2]);
    $this->postJson("/loja/preco-da-compra/{$this->compra}/aceitar", [])->assertExactJson(['aceitas' => 2, 'ficaram' => 0]);
    expect((int) DB::table('products')->where('id', $this->peca->productId)->value('not_for_selling'))->toBe(0);
});

it('UC-VLOJ-313 · só compra recebida, com permissão e a chave; a vizinha não sugere nem aceita aqui', function () {
    ($this->sugerir)(($this->comprar)('pending'))->assertStatus(422);
    ($this->sugerir)()->assertOk();
    $id = (int) DB::table('compras_propostas_preco')->where('transaction_id', $this->compra)->value('id');

    $vizinha = $this->seededSupportClientTenant();
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'markup_na_compra', 120);
    Lojas::entrar($this, $this->usuarioComPermissoes(['product.update'], $vizinha));
    ($this->sugerir)()->assertNotFound();
    $this->postJson("/loja/preco-da-compra/{$this->compra}/aceitar", [])->assertExactJson(['aceitas' => 0, 'ficaram' => 0]);
    $this->postJson("/loja/preco-da-compra/propostas/{$id}/recusar")->assertNotFound();
    expect(DB::table('compras_propostas_preco')->where('id', $id)->value('status'))->toBe('pendente');

    Lojas::entrar($this, $this->usuarioComPermissoes(['purchase.view'], $this->seededTenant()));
    ($this->sugerir)()->assertForbidden();
    app(RegrasDaLoja::class)->definir($this->biz, 'markup_na_compra', null);
    Lojas::entrar($this, $this->dona);
    ($this->sugerir)()->assertNotFound();
    expect(Colecao::props($this, "/purchases/{$this->compra}", 'Purchase/Show')['markup_na_compra'])->toBeNull();
});
