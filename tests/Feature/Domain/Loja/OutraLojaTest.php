<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * A cliente e a outra loja da rede: achar o tamanho na loja ao lado, e devolver em B o que comprou em A.
 *
 * CONTA À MÃO da troca (peça de 20,00; A e B começam com 10): vende 1 em A → A 9; devolve em B → A 9, B 11 e vale de
 * 20,00; leva outra em B com o vale → B 10, vale 0,00. As 20 peças viram 19: uma saiu com a cliente.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    Queue::fake();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->a = EstoqueFixture::locationId($this->biz, '-OUT-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-OUT-B-'.uniqid());
    $this->permissoes = ['sell.create', 'sell.view', 'direct_sell.view', 'direct_sell.access', 'sell.payments', 'access_sell_return'];
    $this->grade = EstoqueFixture::variableProduct($this->biz, 2);
    $this->nome = fn (int $loja): string => (string) DB::table('business_locations')->where('id', $loja)->value('name');
});

it('UC-VLOJ-36 · quem vende na loja A vê o saldo do tamanho nas outras lojas, só com nome e quantidade', function () {
    EstoqueFixture::setStock($this->grade, 0, $this->a, 0);
    EstoqueFixture::setStock($this->grade, 0, $this->b, 3);
    EstoqueFixture::setStock($this->grade, 1, $this->a, 7);
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $lojaVizinha = EstoqueFixture::locationId($vizinha, '-OUT-X');
    $daA = Lojas::daLoja($this->usuarioComPermissoes($this->permissoes, $this->empresa), [$this->a]);
    Lojas::entrar($this, $daA);

    $variacoes = $this->getJson('/vendas/saldo-nas-lojas/'.$this->grade->productId)->assertOk()->json('variacoes');

    expect(array_column($variacoes, 'variation_id'))->toBe([$this->grade->variations[0]['variation_id'], $this->grade->variations[1]['variation_id']]);
    $saldo = fn (int $v): array => array_map('floatval', array_column($variacoes[$v]['lojas'], 'quantidade', 'loja'));
    expect([$saldo(0)[($this->nome)($this->a)], $saldo(0)[($this->nome)($this->b)]])->toBe([0.0, 3.0])
        ->and([$saldo(1)[($this->nome)($this->a)], $saldo(1)[($this->nome)($this->b)]])->toBe([7.0, 0.0]);
    // Segundo caminho: a soma das lojas é o saldo do tamanho na empresa.
    expect(array_sum($saldo(0)) + array_sum($saldo(1)))->toBe(EstoqueFixture::totalStock($this->grade));
    foreach ($variacoes as $v) {
        expect(array_keys($v))->toBe(['variation_id', 'nome', 'lojas']);
        foreach ($v['lojas'] as $l) {
            expect(array_keys($l))->toBe(['loja', 'quantidade'])->and($l['loja'])->not->toBe(($this->nome)($lojaVizinha));
        }
    }
});

it('UC-VLOJ-37 · [T0] o saldo nas lojas exige permissão de venda, e o produto de outra empresa responde 404', function () {
    Lojas::entrar($this, $this->usuarioComPermissoes(['product.view', 'access_all_locations'], $this->empresa));
    $this->getJson('/vendas/saldo-nas-lojas/'.$this->grade->productId)->assertForbidden();

    Lojas::entrar($this, $this->usuarioComPermissoes($this->permissoes, $this->seededSupportClientTenant()));
    $this->getJson('/vendas/saldo-nas-lojas/'.$this->grade->productId)->assertNotFound();
});

it('UC-VLOJ-38 · comprou na loja A, devolve na loja B e leva outra peça em B com o vale', function () {
    Lojas::abastecer($this->grade, 0, $this->a, 10);
    Lojas::abastecer($this->grade, 0, $this->b, 10);
    $dasDuas = Lojas::daLoja($this->usuarioComPermissoes($this->permissoes, $this->empresa), [$this->a, $this->b]);
    $soB = Lojas::daLoja($this->usuarioComPermissoes($this->permissoes, $this->empresa), [$this->b]);
    $cliente = Lojas::contato($this->biz, (int) $dasDuas->id, 'customer');
    $saldos = fn (): array => [EstoqueFixture::currentStock($this->grade, 0, $this->a), EstoqueFixture::currentStock($this->grade, 0, $this->b)];
    $vale = fn (): float => (float) DB::table('contacts')->where('id', $cliente)->value('balance');
    $vender = function (int $loja, string $forma) use ($cliente): int {
        $this->post('/pos', Lojas::venda($this->grade, 0, $loja, $cliente, 1, ['payment' => [['method' => $forma, 'amount' => 20, 'paid_on' => '', 'account_id' => null, 'note' => '']]]));
        expect(session('status.success'))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE));

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->where('location_id', $loja)->max('id');
    };
    Lojas::entrar($this, $dasDuas);
    $venda = $vender($this->a, 'cash');
    expect($saldos())->toBe([9.0, 10.0]);

    $pedido = ['itens' => [['sell_line_id' => (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id'), 'quantidade' => 1,
        'motivo' => 'desistencia', 'destino_tipo' => 'estoque', 'destino_location_id' => $this->b]], 'financeiro' => ['opcao' => 'vale']];

    // Como é hoje: quem só tem a loja B não acha a venda da A (decisão do dono; aqui só fica registrado).
    Lojas::entrar($this, $soB);
    $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", $pedido)->assertNotFound();
    expect($saldos())->toBe([9.0, 10.0])->and($vale())->toBe(0.0);

    // Quem tem as duas devolve em B: a peça fica em B e a cliente sai com o vale.
    Lojas::entrar($this, $dasDuas);
    $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", $pedido)->assertOk();
    expect($saldos())->toBe([9.0, 11.0])->and($vale())->toBe(20.0);

    // Com o vale, leva outra em B; e aí basta ter a loja B.
    Lojas::entrar($this, $soB);
    $troca = $vender($this->b, 'advance');
    expect($saldos())->toBe([9.0, 10.0])->and($vale())->toBe(0.0)
        ->and(DB::table('transactions')->where('id', $troca)->value('payment_status'))->toBe('paid');
    $livres = (float) DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $this->biz)
        ->where('l.product_id', $this->grade->productId)->selectRaw('SUM(l.quantity - l.quantity_sold) as livre')->value('livre');
    expect($livres)->toBe(19.0, 'segundo caminho: o que sobra nos lotes das duas lojas');
});
