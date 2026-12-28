<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * Multa e juros ao receber fora da tela do Financeiro (chave `juros_no_crediario`): ficha da cliente
 * (POST /payments/pay-contact-due), pagamento da venda (POST /payments e POST /sells/{id}/quick-payment) e API.
 *
 * CONTA À MÃO (multa 2%, juros 8% ao mês, por dia sobre mês de 30 dias)
 *   100,00 vencida há 40 dias → multa 2,00 + juros 100 × 8% × 40/30 = 10,666… → 10,67 → devido 112,67
 *   recebe 60 → multa 2,00 + juros 10,67 + principal 47,33; faltam 52,67
 *      15 dias depois: 52,67 × 8% × 15/30 = 2,1068 → 2,11, sem multa de novo → 54,78 quita. Entrou 60 + 54,78 = 114,78
 *   ficha com A (100, há 40 dias) e B (50, há 10 dias): B = 1,00 + 50 × 8% × 10/30 = 1,33 → 52,33. Total 165,00
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    $this->loja->como($this->loja->vendedora);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Atraso');
    $this->ligar = function (): void {
        foreach (['juros_no_crediario' => true, 'crediario_multa_pct' => 2, 'crediario_juros_mes_pct' => 8] as $regra => $v) {
            app(RegrasDaLoja::class)->definir($this->loja->biz, $regra, $v);
        }
    };
    /** [principal, multa, juros] de cada baixa que vale, na ordem. */
    $this->baixas = fn () => DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('t.cliente_id', $this->cliente)
        ->orderBy('b.id')->get(['b.valor_baixa', 'b.multa', 'b.juros'])->map(fn ($b) => [(float) $b->valor_baixa, (float) $b->multa, (float) $b->juros])->all();
    $this->caixa = fn () => round((float) DB::table('fin_caixa_movimentos as m')->join('fin_titulo_baixas as b', 'b.id', '=', 'm.origem_id')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')
        ->where('m.origem_tipo', 'titulo_baixa')->where('m.tipo', 'entrada')->where('t.cliente_id', $this->cliente)->sum('m.valor'), 2);
    $this->saldo = fn () => (float) DB::table('contacts')->where('id', $this->cliente)->value('balance');
    $this->pagarVenda = fn (int $venda, string $valor, array $extra = []) => $this->post('/payments', $extra + [
        'transaction_id' => $venda, 'amount' => $valor, 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);
    $this->rapido = fn (int $venda, float $valor, array $extra = []) => $this->postJson("/sells/{$venda}/quick-payment", $extra + ['amount' => $valor, 'method' => 'cash']);
    $this->chefe = function (): void {
        $this->loja->como($this->usuarioComPermissoes(['sell.payments', 'direct_sell.view', 'access_all_locations', 'financeiro.juros.dispensar'], $this->loja->empresa));
    };
});

it('UC-VLOJ-590 · pela ficha, 100,00 com 40 dias de atraso custa 112,67; o acréscimo entra uma vez, à parte, e a cliente não ganha crédito', function () {
    ($this->ligar)();
    $venda = $this->loja->venderVencida($this->cliente, 100, 40);

    $this->getJson("/payments/pay-contact-due/{$this->cliente}?type=sell")->assertOk()
        ->assertJson(['principal' => 100, 'multa' => 2, 'juros' => 10.67, 'total' => 112.67, 'pode_dispensar' => false]);
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html'])->get("/payments/pay-contact-due/{$this->cliente}?type=sell")
        ->assertOk()->assertSee('R$ 2,00 de multa')->assertSee('Devido hoje: R$ 112,67')->assertSee('112,67')->assertDontSee('dispensar_acrescimo');
    $this->flushHeaders();

    $this->loja->receberDivida($this->cliente, '112,67')->assertSessionHas('status.success', true);

    expect(($this->baixas)())->toBe([[100.0, 2.0, 10.67]]);
    expect([$this->loja->situacao($venda), $this->loja->aberto($venda), ($this->saldo)()])->toBe(['paid', 0.0, 0.0]);
    // Segundo caminho: caixa do Financeiro = 112,67; no pagamento, amount é só a venda, e a soma das colunas é o que entrou.
    expect(($this->caixa)())->toBe(112.67);
    $pagos = DB::table('transaction_payments')->where('payment_for', $this->cliente)->orderBy('id')->get(['transaction_id', 'amount', 'acrescimo_multa', 'acrescimo_juros']);
    expect($pagos)->toHaveCount(2)->and($pagos->map(fn ($p) => round((float) $p->amount + (float) $p->acrescimo_multa + (float) $p->acrescimo_juros, 2))->all())->toBe([112.67, 112.67])
        ->and((float) $pagos[1]->amount)->toBe(100.0);
});

it('UC-VLOJ-591 · pagar só os 100,00 abate primeiro multa e juros; em duas vezes dá o mesmo da tela do Financeiro, sem multa de novo', function () {
    ($this->ligar)();
    $venda = $this->loja->venderVencida($this->cliente, 100, 40);

    $this->loja->receberDivida($this->cliente, '60,00')->assertSessionHas('status.success', true);
    expect(($this->baixas)())->toBe([[47.33, 2.0, 10.67]])->and([$this->loja->aberto($venda), $this->loja->situacao($venda)])->toBe([52.67, 'partial']);
    $this->getJson("/payments/pay-contact-due/{$this->cliente}?type=sell")->assertJson(['multa' => 0, 'juros' => 0, 'total' => 52.67]);

    $this->travel(15)->days();
    $this->getJson("/payments/pay-contact-due/{$this->cliente}?type=sell")->assertJson(['multa' => 0, 'juros' => 2.11, 'total' => 54.78]);
    $this->loja->receberDivida($this->cliente, '2,00')->assertSessionHas('status.success', false);
    expect(session('status.msg'))->toContain('O valor não cobre a multa e os juros da parcela vencida em')->toContain('Receba mais de R$ 2,11.');
    $this->loja->receberDivida($this->cliente, '54,78')->assertSessionHas('status.success', true);

    expect(($this->baixas)())->toBe([[47.33, 2.0, 10.67], [52.67, 0.0, 2.11]])->and($this->loja->situacao($venda))->toBe('paid');
    expect(($this->caixa)())->toBe(114.78)->and(($this->saldo)())->toBe(0.0);
    // Segundo caminho: a mesma dívida paga pela tela do Financeiro dá as mesmas partes.
    $outra = $this->loja->venderVencida($this->loja->cliente('Cliente Fictícia Espelho'), 100, 40);
    $this->loja->como($this->loja->gerente);
    $this->post('/financeiro/unificado/'.$this->loja->titulo($outra)->id.'/baixar', ['valor_baixa' => 60, 'meio_pagamento' => 'dinheiro', 'conta_bancaria_id' => $this->loja->contaBancaria()])->assertSessionHasNoErrors();
    $b = DB::table('fin_titulo_baixas')->orderByDesc('id')->first();
    expect([(float) $b->valor_baixa, (float) $b->multa, (float) $b->juros])->toBe([47.33, 2.0, 10.67]);
});

it('UC-VLOJ-592 · pelo pagamento da venda, nas duas telas: propõe 112,67, recusa o que passa e grava igual', function () {
    ($this->ligar)();
    $a = $this->loja->venderVencida($this->cliente, 100, 40);
    $b = $this->loja->venderVencida($this->cliente, 100, 40);

    $this->getJson("/sells/{$a}/a-receber")->assertOk()->assertJson(['principal' => 100, 'multa' => 2, 'juros' => 10.67, 'total' => 112.67, 'pode_dispensar' => false]);
    $tela = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get("/payments/add_payment/{$a}")->assertOk()->json('view');
    expect($tela)->toContain('Devido hoje: R$ 112,67')->toContain('value="112,67"');
    $this->flushHeaders();

    ($this->pagarVenda)($a, '112,68')->assertSessionHas('status.success', false)
        ->assertSessionHas('status.msg', 'O valor passa do devido: R$ 100,00 + R$ 2,00 de multa + R$ 10,67 de juros = R$ 112,67.');
    ($this->pagarVenda)($a, '112,67')->assertSessionHas('status.success', true);
    ($this->rapido)($b, 112.68)->assertStatus(422);
    ($this->rapido)($b, 112.67)->assertOk()->assertJson(['payment_status' => 'paid', 'total_paid' => 100]);

    expect(($this->baixas)())->toBe([[100.0, 2.0, 10.67], [100.0, 2.0, 10.67]])->and(($this->caixa)())->toBe(225.34);
    expect([$this->loja->situacao($a), $this->loja->situacao($b)])->toBe(['paid', 'paid']);
});

it('UC-VLOJ-593 · dispensar só com a permissão do Financeiro, e fica escrito quanto foi dispensado', function () {
    ($this->ligar)();
    $a = $this->loja->venderVencida($this->cliente, 100, 40);
    $b = $this->loja->venderVencida($this->cliente, 100, 40);

    $this->loja->receberDivida($this->cliente, '100,00', ['dispensar_acrescimo' => 1])->assertForbidden();
    ($this->pagarVenda)($a, '100,00', ['dispensar_acrescimo' => 1])->assertForbidden();
    ($this->rapido)($a, 100, ['dispensar_acrescimo' => 1])->assertForbidden();
    expect(($this->baixas)())->toBe([]);

    ($this->chefe)();
    $this->loja->receberDivida($this->cliente, '100,00', ['dispensar_acrescimo' => 1])->assertSessionHas('status.success', true);
    ($this->rapido)($b, 100, ['dispensar_acrescimo' => 1])->assertOk();
    expect(($this->baixas)())->toBe([[100.0, 0.0, 0.0], [100.0, 0.0, 0.0]])->and([$this->loja->situacao($a), $this->loja->situacao($b)])->toBe(['paid', 'paid']);
    $notas = DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('t.cliente_id', $this->cliente)->pluck('b.observacoes')->all();
    expect($notas)->toBe(['multa e juros dispensados: R$ 12,67', 'multa e juros dispensados: R$ 12,67']);
});

it('UC-VLOJ-594 · várias dívidas numa vez, na ordem do vencimento; apagar o recebimento devolve a dívida com multa e juros', function () {
    ($this->ligar)();
    $b = $this->loja->venderVencida($this->cliente, 50, 10);
    $a = $this->loja->venderVencida($this->cliente, 100, 40);
    $ler = fn () => $this->getJson("/payments/pay-contact-due/{$this->cliente}?type=sell")->json('total');
    expect($ler())->toEqual(165.0);

    // 112,67 quitam A; 1,00 não cobre os 2,33 de B: recusa e não grava nada.
    $this->loja->receberDivida($this->cliente, '113,67')->assertSessionHas('status.success', false);
    expect(session('status.msg'))->toContain('Receba R$ 112,67 (até a parcela anterior) ou mais de R$ 115,00.')->and(($this->baixas)())->toBe([]);

    // 132,67: A inteira e 20,00 de B = 1,00 + 1,33 + 17,67. Faltam 32,33.
    $this->loja->receberDivida($this->cliente, '132,67')->assertSessionHas('status.success', true);
    expect(($this->baixas)())->toBe([[100.0, 2.0, 10.67], [17.67, 1.0, 1.33]])->and([$this->loja->aberto($a), $this->loja->aberto($b)])->toBe([0.0, 32.33]);
    expect($ler())->toEqual(32.33);

    $this->loja->como($this->usuarioComPermissoes(['sell.payments', 'delete_sell_payment', 'access_all_locations'], $this->loja->empresa));
    $daB = (int) DB::table('transaction_payments')->where('transaction_id', $b)->value('id');
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/payments/{$daB}")->assertJson(['success' => true]);
    $this->flushHeaders();
    expect($this->loja->aberto($b))->toBe(50.0)->and($ler())->toEqual(52.33);
    // Segundo caminho: o que restou no pagamento-pai é o de A, e as baixas líquidas também.
    $pai = DB::table('transaction_payments')->where('payment_for', $this->cliente)->whereNull('transaction_id')->sole();
    expect([(float) $pai->amount, (float) $pai->acrescimo_multa, (float) $pai->acrescimo_juros])->toBe([100.0, 2.0, 10.67]);
    $liquido = ($this->baixas)();
    expect([round(array_sum(array_column($liquido, 0)), 2), round(array_sum(array_column($liquido, 1)), 2), round(array_sum(array_column($liquido, 2)), 2)])->toBe([100.0, 2.0, 10.67]);
});

it('UC-VLOJ-595 · desligada fica como antes, em dia não cobra nada, e a vizinha não é tocada', function () {
    $venda = $this->loja->venderVencida($this->cliente, 100, 40);
    $this->getJson("/sells/{$venda}/a-receber")->assertNotFound();
    $this->getJson("/payments/pay-contact-due/{$this->cliente}?type=sell")->assertJson(['multa' => 0, 'juros' => 0, 'total' => 100, 'pode_dispensar' => false]);
    $this->loja->receberDivida($this->cliente, '100,00', ['dispensar_acrescimo' => 1])->assertSessionHas('status.success', true);
    expect(($this->baixas)())->toBe([[100.0, 0.0, 0.0]])->and($this->loja->situacao($venda))->toBe('paid'); // o núcleo quita, sem multa nem juros (UC-VLOJ-615)

    ($this->ligar)();
    $emDia = $this->loja->vender($this->cliente, 80);
    ($this->rapido)($emDia, 80)->assertOk();
    expect(($this->baixas)())->toBe([[100.0, 0.0, 0.0], [80.0, 0.0, 0.0]]);
    $this->loja->receberDivida($this->cliente, '20,00'); // sem dívida, vira saldo, como sempre
    expect(($this->saldo)())->toBe(20.0);

    // [T0] outra empresa: não lê nem recebe.
    $alheia = $this->loja->venderVencida($this->cliente, 100, 40);
    $this->loja->como($this->usuarioComPermissoes(['sell.payments', 'direct_sell.view', 'access_all_locations'], $this->loja->vizinha));
    app(RegrasDaLoja::class)->definir($this->loja->vizinha->id, 'juros_no_crediario', true);
    $this->getJson("/sells/{$alheia}/a-receber")->assertNotFound();
    $this->getJson("/payments/pay-contact-due/{$this->cliente}?type=sell")->assertNotFound();
    ($this->rapido)($alheia, 100)->assertNotFound();
    expect($this->loja->aberto($alheia))->toBe(100.0);
    ($this->pagarVenda)($alheia, '100,00')->assertSessionHas('status.success', false);
});

it('UC-VLOJ-605 · seis cliques em receber na janela da ficha recebem uma vez só', function () {
    ($this->ligar)();
    $venda = $this->loja->venderVencida($this->cliente, 100, 40);
    $corpo = ['contact_id' => $this->cliente, 'due_payment_type' => 'sell', 'amount' => '112.67', 'method' => 'cash', 'paid_on' => now()->format('Y-m-d\TH:i')];
    for ($i = 0; $i < 6; $i++) {
        $this->withHeader('X-Chave-De-Envio', 'clique-divida')->postJson('/payments/pay-contact-due', $corpo)->assertOk()->assertJson(['success' => true]);
    }
    expect(($this->baixas)())->toBe([[100.0, 2.0, 10.67]])->and([$this->loja->situacao($venda), ($this->saldo)()])->toBe(['paid', 0.0]);
    $this->flushHeaders();
    $this->postJson('/payments/pay-contact-due', $corpo)->assertStatus(422);
});
