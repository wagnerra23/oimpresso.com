<?php

declare(strict_types=1);

use App\Services\Loja\DividaDoCliente;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\ConferenciaDoDinheiro;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * Parcela de acordo recebida na ficha da cliente (POST /payments/pay-contact-due), chave `crediario`.
 *
 * CONTA À MÃO
 *   venda de 100,00 a prazo → acordo de 2 × 50,00 (30 e 60 dias). A ficha diz 100,00.
 *   recebe 50,00 no 1º vencimento → 1ª parcela quitada, saldo da cliente 0,00, ficha 50,00
 *   20 dias depois não há atraso → vende a prazo. Recebe 60,00 no 2º: 50,00 quitam e 10,00 viram saldo; venda paga
 *   com multa 2% e juros 8% ao mês, a 1ª com 15 dias de atraso: 50 + 1,00 + 50 × 8% × 15/30 = 2,00 → 53,00
 *      recebe 33,00 → 1,00 + 2,00 + 30,00; faltam 20,00 na 1ª, sem multa de novo
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulo_renegociacoes')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro e renegociação ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    $this->regra = fn (string $r, mixed $v = true) => app(RegrasDaLoja::class)->definir($this->loja->biz, $r, $v);
    ($this->regra)('crediario');
    $this->caixa = $this->usuarioComPermissoes(['sell.create', 'sell.view', 'direct_sell.view', 'direct_sell.access', 'sell.payments', 'delete_sell_payment', 'access_all_locations',
        'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $this->loja->empresa);
    $this->loja->como($this->caixa);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Acordo Balcão');
    $this->venda = $this->loja->vender($this->cliente, 100);
    $this->acordar = function (?int $venda = null, array $extra = []): void {
        $this->post('/financeiro/unificado/renegociar', $extra + ['ids' => [(int) $this->loja->titulo($venda ?? $this->venda)->id], 'parcelas' => 2, 'primeiro' => now()->addDays(30)->toDateString(),
            'conta_bancaria_id' => $this->loja->contaBancaria(), 'meio_pagamento' => 'dinheiro'])->assertSessionHasNoErrors();
    };
    $this->ficha = fn () => $this->getJson("/payments/pay-contact-due/{$this->cliente}?type=sell")->assertOk()->json();
    $this->saldo = fn () => (float) DB::table('contacts')->where('id', $this->cliente)->value('balance');
    $this->doAcordo = fn () => DB::table('fin_titulos')->where('business_id', $this->loja->biz)->where('cliente_id', $this->cliente)->where('origem_chave', 'like', 'agrupamento:%')
        ->orderBy('vencimento')->get()->map(fn ($t) => [(float) $t->valor_aberto, $t->status])->all();
    $this->diferencas = fn () => array_intersect_key(app(ConferenciaDoDinheiro::class)->divergencias($this->loja->biz, null, 0),
        array_flip(['titulo_diferente_da_venda', 'aberto_do_titulo', 'baixa_acima_do_titulo', 'recebido_duas_vezes', 'baixa_sem_caixa']));
});

it('UC-VLOJ-631 · acordo de 2 × 50,00 aparece na ficha, o recebimento baixa a parcela, a cliente volta a comprar a prazo e a venda fica paga no fim', function () {
    ($this->regra)('bloqueio_por_atraso', 5);
    DB::table('cash_registers')->insert(['business_id' => $this->loja->biz, 'location_id' => $this->loja->loc, 'user_id' => $this->caixa->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    $antes = ($this->diferencas)();
    ($this->acordar)();
    expect(($this->ficha)()['principal'])->toEqual(100)->and(count(($this->ficha)()['parcelas']))->toBe(2);

    $this->travel(30)->days();
    $this->loja->receberDivida($this->cliente, '50,00')->assertSessionHas('status.success', true);
    expect(($this->doAcordo)())->toBe([[0.0, 'quitado'], [50.0, 'aberto']])->and(($this->saldo)())->toBe(0.0)->and($this->loja->situacao($this->venda))->toBe('partial')
        ->and(($this->ficha)()['principal'])->toEqual(50);
    // O dinheiro entrou uma vez no caixa do Financeiro e uma no turno de quem recebeu.
    $parte = DB::table('transaction_payments')->where('payment_for', $this->cliente)->whereNotNull('parent_id')->sole();
    expect($parte->transaction_id)->toBeNull()->and((string) $parte->note)->toContain('parcela 1 de 2')
        ->and((float) DB::table('fin_caixa_movimentos as m')->join('fin_titulo_baixas as b', 'b.id', '=', 'm.origem_id')->where('m.origem_tipo', 'titulo_baixa')->where('b.transaction_payment_id', $parte->id)->sum('m.valor'))->toBe(50.0)
        ->and((float) DB::table('cash_register_transactions as r')->join('cash_registers as c', 'c.id', '=', 'r.cash_register_id')->where('c.user_id', $this->caixa->id)->sum('r.amount'))->toBe(50.0);

    $this->travel(20)->days(); // antes, a 1ª parcela seguia aberta e a venda a prazo era recusada
    $nova = $this->loja->vender($this->cliente, 30);
    expect($nova)->toBeGreaterThan(0)->and(app(DividaDoCliente::class)->total($this->loja->biz, $this->cliente))->toBe(80.0);

    // 50,00 da 2ª parcela + 30,00 da venda nova = 80,00; os 10,00 a mais viram saldo.
    $this->travel(40)->days();
    $this->loja->receberDivida($this->cliente, '90,00')->assertSessionHas('status.success', true);
    expect(($this->doAcordo)())->toBe([[0.0, 'quitado'], [0.0, 'quitado']])->and([$this->loja->situacao($this->venda), $this->loja->situacao($nova)])->toBe(['paid', 'paid'])
        ->and(($this->saldo)())->toBe(10.0)->and(($this->diferencas)())->toBe($antes);
    // Segundo caminho: pagamentos-pai (50 + 90) = partes (50 + 50 + 30) + saldo 10; e a comissão vê os 100,00 do acordo como recebidos.
    $soma = fn (bool $pai) => (float) DB::table('transaction_payments')->where('payment_for', $this->cliente)->where('amount', '>', 0)->whereNull('parent_id', 'and', ! $pai)->sum('amount');
    expect([$soma(true), $soma(false)])->toBe([140.0, 130.0])
        ->and(app(PagamentoDaVendaPeloFinanceiro::class)->entradasForaDaVenda($this->loja->biz, null, null)[$this->venda] ?? 0)->toBe(10000);
});

it('UC-VLOJ-632 · apagar o recebimento devolve a parcela ao acordo, com a situação da venda, o turno e o saldo certos', function (bool $oPai) {
    DB::table('cash_registers')->insert(['business_id' => $this->loja->biz, 'location_id' => $this->loja->loc, 'user_id' => $this->caixa->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    ($this->acordar)();
    $this->loja->receberDivida($this->cliente, '110,00')->assertSessionHas('status.success', true); // tudo, e 10,00 de saldo
    expect($this->loja->situacao($this->venda))->toBe('paid')->and(($this->saldo)())->toBe(10.0);

    $pai = (int) DB::table('transaction_payments')->where('payment_for', $this->cliente)->whereNull('parent_id')->where('amount', 110)->value('id');
    $partes = DB::table('transaction_payments')->where('parent_id', $pai)->orderBy('id')->pluck('id');
    $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
    $this->withHeaders($ajax)->get("/payments/show-child-payments/{$pai}")->assertOk()->assertSee('parcela 1 de 2');
    $this->withHeaders($ajax)->delete('/payments/'.($oPai ? $pai : $partes[1]))->assertJson(['success' => true]);
    $this->flushHeaders();

    [$parcelas, $saldo, $noTurno] = $oPai ? [[[50.0, 'aberto'], [50.0, 'aberto']], 0.0, 0.0] : [[[0.0, 'quitado'], [50.0, 'aberto']], 10.0, 60.0];
    expect(($this->doAcordo)())->toBe($parcelas)->and(($this->saldo)())->toBe($saldo)->and($this->loja->situacao($this->venda))->toBe($oPai ? 'due' : 'partial')
        ->and((float) DB::table('cash_register_transactions as r')->join('cash_registers as c', 'c.id', '=', 'r.cash_register_id')->where('c.user_id', $this->caixa->id)
            ->sum(DB::raw("IF(r.type = 'credit', r.amount, -1 * r.amount)")))->toBe($noTurno);
})->with(['o recebimento inteiro' => true, 'só a 2ª parcela' => false]);

it('UC-VLOJ-633 · parcela de acordo vencida leva multa e juros na ficha, e em partes não paga a multa de novo', function () {
    foreach (['juros_no_crediario' => true, 'crediario_multa_pct' => 2, 'crediario_juros_mes_pct' => 8] as $r => $v) {
        ($this->regra)($r, $v);
    }
    ($this->acordar)();
    $this->travel(45)->days();
    expect(($this->ficha)())->toMatchArray(['principal' => 100, 'multa' => 1, 'juros' => 2, 'total' => 103]);
    $this->loja->receberDivida($this->cliente, '33,00')->assertSessionHas('status.success', true);
    $b = DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('t.cliente_id', $this->cliente)->where('t.origem_chave', 'like', 'agrupamento:%')->get(['b.valor_baixa', 'b.multa', 'b.juros']);
    expect($b->map(fn ($x) => [(float) $x->valor_baixa, (float) $x->multa, (float) $x->juros])->all())->toBe([[30.0, 1.0, 2.0]])
        ->and(($this->doAcordo)())->toBe([[20.0, 'parcial'], [50.0, 'aberto']])->and(($this->ficha)())->toMatchArray(['principal' => 70, 'multa' => 0, 'juros' => 0]);
    // O resto da parcela quita pelo Financeiro, e a outra também: a venda fecha.
    foreach (DB::table('fin_titulos')->where('cliente_id', $this->cliente)->whereIn('status', ['aberto', 'parcial'])->pluck('valor_aberto', 'id') as $id => $valor) {
        $this->post("/financeiro/unificado/{$id}/baixar", ['valor_baixa' => (float) $valor, 'meio_pagamento' => 'pix', 'conta_bancaria_id' => $this->loja->contaBancaria()])->assertSessionHasNoErrors();
    }
    expect($this->loja->situacao($this->venda))->toBe('paid')->and(($this->ficha)()['principal'])->toEqual(0);
});

it('UC-VLOJ-633 · receber pela venda trocada diz onde receber, e a vizinha não vê nem recebe o acordo', function () {
    ($this->acordar)();
    $r = $this->postJson("/sells/{$this->venda}/quick-payment", ['amount' => 50, 'method' => 'cash'])->assertStatus(422);
    expect($r->json('msg'))->toContain('Esta conta está no agrupamento G-');

    app(RegrasDaLoja::class)->definir((int) $this->loja->vizinha->id, 'crediario', true);
    $this->loja->como($this->usuarioComPermissoes(['sell.payments', 'access_all_locations'], $this->loja->vizinha));
    $this->getJson("/payments/pay-contact-due/{$this->cliente}?type=sell")->assertNotFound();
    $this->loja->receberDivida($this->cliente, '50,00')->assertSessionHas('status.success', false);
    expect(($this->doAcordo)())->toBe([[50.0, 'aberto'], [50.0, 'aberto']])
        ->and(app(DividaDoCliente::class)->acordos((int) $this->loja->vizinha->id, $this->cliente))->toBe([]);
});
