<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use App\Services\Loja\SaldosDaRede;
use App\Services\Sells\CancelamentoDaVenda;
use App\Utils\ProductUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Pedido do site que sai de uma loja física (chave `pedido_do_site_na_loja`).
 *
 * CONTA À MÃO: canal com 1, B com 3, C com 5. O pedido de 1 já baixou o canal (0). Total 9 − 1 vendida = 8.
 *   loja escolhida C   canal 0 · B 3 · C 5 (livre 4)   a peça só está guardada
 *   entregue           canal 1 · B 3 · C 4             a C deu a peça; o canal recupera a que não saiu dele
 * Segundo caminho: lotes livres e saldo recalculado pela movimentação.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    Queue::fake();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    foreach (['canal', 'b', 'c'] as $l) {
        $this->{$l} = EstoqueFixture::locationId($this->biz, "-PDS-{$l}-".uniqid());
    }
    $this->peca = EstoqueFixture::variableProduct($this->biz, 1);
    $this->var = $this->peca->variations[0]['variation_id'];
    foreach (['canal' => 1, 'b' => 3, 'c' => 5] as $l => $q) {
        Lojas::abastecer($this->peca, 0, $this->{$l}, $q);
    }
    $permissoes = ['sell.create', 'direct_sell.access', 'sell.payments'];
    $this->doSite = Lojas::daLoja($this->usuarioComPermissoes($permissoes, $this->empresa), [$this->canal]);
    $this->daC = Lojas::daLoja($this->usuarioComPermissoes($permissoes, $this->empresa), [$this->c]);
    $cliente = Lojas::contato($this->biz, (int) $this->doSite->id, 'customer');
    app(RegrasDaLoja::class)->definir($this->biz, 'pedido_do_site_na_loja', true);
    Lojas::entrar($this, $this->doSite);
    $this->post('/pos', Lojas::venda($this->peca, 0, $this->canal, $cliente, 1, ['payment' => [], 'shipping_details' => 'Retirar na loja', 'shipping_address' => 'Rua A, 1']));
    expect(session('status.success'))->toBe(1);
    $this->pedido = (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->where('location_id', $this->canal)->max('id');
    DB::table('transactions')->where('id', $this->pedido)->update(['woocommerce_order_id' => random_int(1_000_000, 9_000_000)]);

    $this->livre = fn (int $loja): float => app(SaldosDaRede::class)->ler($this->biz, [$loja], 1, fn ($q) => $q->where('v.id', $this->var))[$this->var]['lojas'][$loja]['livre'];
    $this->conferir = function (array $esperado, string $quando): void {
        foreach (['canal', 'b', 'c'] as $i => $l) {
            $loja = $this->{$l};
            expect(EstoqueFixture::currentStock($this->peca, 0, $loja))->toBe((float) $esperado[$i], "{$quando}: saldo em {$l}");
            $lotes = (float) DB::table('purchase_lines as x')->join('transactions as t', 't.id', '=', 'x.transaction_id')->where('t.location_id', $loja)->where('t.status', 'received')
                ->where('x.variation_id', $this->var)->selectRaw('SUM(x.quantity - x.quantity_sold) as livre')->value('livre');
            expect($lotes)->toBe((float) $esperado[$i], "{$quando}: lotes em {$l}");
            expect((float) app(ProductUtil::class)->getVariationStockMisMatch($this->biz, $this->var, $loja)->first()->total_stock_calculated)->toBe((float) $esperado[$i], "{$quando}: movimentação em {$l}");
        }
    };
    $this->mandar = fn (int $loja, string $modo = 'retirada') => $this->postJson("/loja/separacao/pedidos/{$this->pedido}", ['loja' => $loja, 'modo' => $modo]);
});

it('UC-VLOJ-415 · sugere a loja que tem a peça e mais saldo; a escolhida guarda, separa e só baixa na entrega', function () {
    $this->get('/loja/separacao')->assertInertia(fn ($p) => $p->has('pedidos', 1)->where('pedidos.0.id', $this->pedido)->where('pedidos.0.modo', 'retirada')
        ->where('pedidos.0.lojas.0', ['id' => $this->c, 'nome' => DB::table('business_locations')->where('id', $this->c)->value('name'), 'tem_tudo' => true, 'sobra' => 4])
        ->where('pedidos.0.lojas.1.id', $this->b)->where('reserva', false));
    ($this->mandar)($this->c)->assertOk();
    ($this->conferir)([0, 3, 5], 'guardada');
    expect(($this->livre)($this->c))->toBe(4.0);
    ($this->mandar)($this->b)->assertStatus(422); // já está com uma loja
    $this->get('/loja/separacao')->assertInertia(fn ($p) => $p->where('pedidos', []));

    Lojas::entrar($this, $this->daC);
    $id = (int) DB::table('loja_separacoes')->where('transaction_id', $this->pedido)->value('id');
    $this->get('/loja/separacao')->assertInertia(fn ($p) => $p->where('fila.0.id', $id)->where('fila.0.origem', 'site')->where('pedidos', []));
    $this->postJson("/loja/separacao/{$id}/pronta")->assertOk();
    $this->get('/loja/separacao')->assertInertia(fn ($p) => $p->where('fila.0.aviso', fn ($a) => str_contains($a, 'já pode ser retirado')));
    ($this->conferir)([0, 3, 5], 'pronta ainda não baixa');
    $this->postJson("/loja/separacao/{$id}/entregar", ['recebido_por' => 'Bia'])->assertOk();
    ($this->conferir)([1, 3, 4], 'entregue');
    expect(($this->livre)($this->c))->toBe(4.0);
    $this->postJson("/loja/separacao/{$id}/entregar", ['recebido_por' => 'Bia'])->assertStatus(422);
    ($this->conferir)([1, 3, 4], 'segundo clique');
});

it('UC-VLOJ-416 · a loja não achou: passa para outra, e a primeira solta a peça', function () {
    ($this->mandar)($this->c, 'entrega')->assertOk();
    $id = (int) DB::table('loja_separacoes')->where('transaction_id', $this->pedido)->value('id');
    expect(DB::table('loja_separacoes')->where('id', $id)->value('endereco'))->toBe('Rua A, 1');
    $this->postJson("/loja/separacao/{$id}/trocar-loja", ['loja' => $this->b])->assertOk();
    expect([($this->livre)($this->c), ($this->livre)($this->b)])->toBe([5.0, 2.0]);
    ($this->conferir)([0, 3, 5], 'trocou');
    // Tirar da fila devolve o pedido para escolher de novo.
    $this->postJson("/loja/separacao/{$id}/cancelar")->assertOk();
    expect(($this->livre)($this->b))->toBe(3.0);
    $this->get('/loja/separacao')->assertInertia(fn ($p) => $p->has('pedidos', 1));
});

it('UC-VLOJ-417 · pedido cancelado no caminho solta a peça e não pode mais ser entregue', function () {
    ($this->mandar)($this->c)->assertOk();
    app(CancelamentoDaVenda::class)->aplicar($this->biz, $this->pedido, 'cliente cancelou no site');
    ($this->conferir)([1, 3, 5], 'cancelado');
    expect(($this->livre)($this->c))->toBe(5.0)->and(DB::table('loja_separacoes')->where('transaction_id', $this->pedido)->value('situacao'))->toBe('cancelada');
});

it('UC-VLOJ-418 · sai do próprio local do canal: separa e entrega sem mexer de novo no estoque', function () {
    ($this->mandar)($this->canal)->assertOk();
    $id = (int) DB::table('loja_separacoes')->where('transaction_id', $this->pedido)->value('id');
    $this->postJson("/loja/separacao/{$id}/pronta")->assertOk();
    $this->postJson("/loja/separacao/{$id}/entregar", ['recebido_por' => 'Correios'])->assertOk();
    ($this->conferir)([0, 3, 5], 'entregue pelo canal');
});

it('UC-VLOJ-419 · [T0] venda de balcão não entra na fila do site; outra empresa e chave desligada não alcançam o pedido', function () {
    DB::table('transactions')->where('id', $this->pedido)->update(['woocommerce_order_id' => null]);
    $this->get('/loja/separacao')->assertInertia(fn ($p) => $p->where('pedidos', []));
    ($this->mandar)($this->c)->assertNotFound();
    DB::table('transactions')->where('id', $this->pedido)->update(['woocommerce_order_id' => 1]);

    $vizinha = $this->seededSupportClientTenant();
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'pedido_do_site_na_loja', true);
    Lojas::entrar($this, $this->usuarioComPermissoes(['sell.create', 'access_all_locations'], $vizinha));
    ($this->mandar)($this->c)->assertNotFound();
    Lojas::entrar($this, $this->doSite);
    app(RegrasDaLoja::class)->definir($this->biz, 'pedido_do_site_na_loja', false);
    ($this->mandar)($this->c)->assertNotFound();
    $this->get('/loja/separacao')->assertNotFound();
});
