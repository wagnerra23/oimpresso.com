<?php

declare(strict_types=1);
// Cobre UC-VLOJ-596 e UC-VLOJ-608 a 611 (crediário recebido no turno, aviso de venda sem estoque, paga em outra loja, devolução de acordo e o fechamento do dia).

use App\Services\Loja\DividaDoCliente;
use App\Services\Loja\RegrasDaLoja;
use App\Utils\CashRegisterUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CaixaDaLoja;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/** O dinheiro do dia, contado como quem fecha o caixa conta. A conta de cada caso está escrita nele. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    CaixaDaLoja::semRede();
    $this->loja = new ClienteDaLojaFixture($this);
    $this->biz = $this->loja->biz;
    $this->a = $this->loja->loc;
    $this->b = EstoqueFixture::locationId($this->biz, '-VLOJ-B');
    $this->regra = fn (string $r, mixed $v = true) => app(RegrasDaLoja::class)->definir($this->biz, $r, $v);
    ($this->regra)('crediario');
    $this->papel = ['sell.create', 'sell.view', 'sell.update', 'direct_sell.view', 'sell.payments', 'delete_sell_payment', 'access_sell_return', 'view_cash_register', 'close_cash_register', 'access_default_selling_price'];
    $this->caixa = $this->usuarioComPermissoes([...$this->papel, 'access_all_locations'], $this->loja->empresa);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->a => 20.0, $this->b => 20.0]);
    $this->abrir = function (object $quem, int $loja): int {
        $this->loja->como($quem);
        $this->post('/cash-register', ['amount' => '100,00', 'location_id' => $loja])->assertRedirect();

        return (int) DB::table('cash_registers')->where('business_id', $this->biz)->where('user_id', $quem->id)->where('status', 'open')->value('id');
    };
    /** O que a tela Caixa espera na gaveta e no cartão. */
    $this->gaveta = function (int $turno): array {
        $d = app(CashRegisterUtil::class)->getRegisterDetails($turno);

        return [round((float) $d->cash_in_hand + (float) $d->total_cash - (float) $d->total_cash_refund - (float) $d->total_cash_expense, 2),
            round((float) $d->total_card - (float) $d->total_card_refund, 2)];
    };
    $this->vender = fn (int $cliente, float $valor, array $pago, array $mais = [], ?int $loja = null) => CaixaDaLoja::vender($this, $loja ?? $this->a, $cliente,
        [CaixaDaLoja::linha($this->peca, 0, 1, $valor)], $valor, $pago === [] ? ['cash' => 0] : $pago, $mais + ($pago === [] ? ['pay_term_number' => 30] : []));
    $this->receber = fn (int $cliente, string $valor, array $mais = []) => $this->loja->receberDivida($cliente, $valor, $mais)->assertSessionHas('status.success', true);
});

it('UC-VLOJ-596 · dívida recebida na ficha entra no turno de quem recebeu; a sobra que virou saldo também; apagar desfaz; com a chave desligada, nada', function () {
    // CONTA À MÃO: abriu com 100,00. Dívida de 80,00; a cliente dá 100,00 → gaveta 200,00 (80 da dívida + 20 de saldo). Apagado o recebimento → 100,00.
    $cliente = $this->loja->cliente('Cliente Fictícia Turno');
    $turno = ($this->abrir)($this->caixa, $this->a);
    $venda = ($this->vender)($cliente, 80, []);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->gaveta)($turno))->toBe([100.0, 0.0]);

    ($this->receber)($cliente, '100,00');
    expect(($this->gaveta)($turno))->toBe([200.0, 0.0])->and($this->loja->situacao($venda))->toBe('paid')
        ->and((float) DB::table('contacts')->where('id', $cliente)->value('balance'))->toBe(20.0);

    $pai = (int) DB::table('transaction_payments')->where('payment_for', $cliente)->whereNull('parent_id')->value('id');
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/payments/{$pai}")->assertJson(['success' => true]);
    $this->flushHeaders();
    expect(($this->gaveta)($turno))->toBe([100.0, 0.0])->and($this->loja->situacao($venda))->toBe('due');

    // Chave desligada: como sempre foi, o recebimento não passa pelo turno.
    CaixaDaLoja::desligar($this->biz, 'crediario');
    ($this->receber)($cliente, '80,00');
    expect(($this->gaveta)($turno))->toBe([100.0, 0.0])->and($this->loja->situacao($venda))->toBe('paid');
});

it('UC-VLOJ-608 · P17: a busca diz o saldo da loja, a venda de 3 com 2 no estoque grava onde é permitida e é recusada onde não é', function () {
    $peca = CaixaDaLoja::peca($this->biz, ['P'], 50.0, [$this->a => 2.0]);
    $nome = (string) DB::table('products')->where('id', $peca->productId)->value('name');
    $cliente = $this->loja->cliente('Cliente Fictícia Saldo');
    $this->loja->como($this->caixa);
    // O aviso da tela (AvisoSemSaldo) compara o que o carrinho pede com estes dois campos.
    $linha = CaixaDaLoja::buscar($this, $nome, $this->a)[$peca->variations[0]['variation_id']];
    expect([(int) $linha['enable_stock'], (float) $linha['qty_available']])->toBe([1, 2.0]);

    $permitir = fn (int $sim) => DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['allow_overselling' => $sim])]);
    $tres = fn () => CaixaDaLoja::vender($this, $this->a, $cliente, [CaixaDaLoja::linha($peca, 0, 3, 50)], 150, ['cash' => 150]);
    $permitir(1);
    $this->loja->como($this->caixa);
    expect($tres())->toBeGreaterThan(0, CaixaDaLoja::recusa())
        ->and((float) DB::table('variation_location_details')->where('variation_id', $peca->variations[0]['variation_id'])->where('location_id', $this->a)->value('qty_available'))->toBe(-1.0);
    $permitir(0);
    $this->loja->como($this->caixa);
    expect($tres())->toBe(0);
});

it('UC-VLOJ-609 · M07: compra a prazo na loja A e paga na loja B: o dinheiro entra no turno da B e o limite é um só', function () {
    // CONTA À MÃO: limite 200,00. Compra 150,00 na A (deve 150). Paga 100,00 na B (deve 50; gaveta da B 100 + 100 = 200, a da A segue 100).
    //              Compra 150,00 na B (deve 200, no limite). Mais 10,00 na A: 210 > 200, recusada.
    $cliente = $this->loja->cliente('Cliente Fictícia Duas Lojas', ['credit_limit' => 200]);
    $daB = $this->usuarioComPermissoes([...$this->papel, 'location.'.$this->b], $this->loja->empresa);
    $turnoA = ($this->abrir)($this->caixa, $this->a);
    $compra = ($this->vender)($cliente, 150, []);
    expect($compra)->toBeGreaterThan(0, CaixaDaLoja::recusa());

    $turnoB = ($this->abrir)($daB, $this->b);
    ($this->receber)($cliente, '100,00');
    expect([($this->gaveta)($turnoA), ($this->gaveta)($turnoB)])->toBe([[100.0, 0.0], [200.0, 0.0]])
        ->and(app(DividaDoCliente::class)->total($this->biz, $cliente))->toBe(50.0)->and($this->loja->aberto($compra))->toBe(50.0);

    expect(($this->vender)($cliente, 150, [], [], $this->b))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    expect(app(DividaDoCliente::class)->total($this->biz, $cliente))->toBe(200.0);
    $this->loja->como($this->caixa);
    expect(($this->vender)($cliente, 10, []))->toBe(0);
    // A empresa vizinha não ganhou linha nenhuma no caixa.
    expect(DB::table('cash_register_transactions as m')->join('cash_registers as t', 't.id', '=', 'm.cash_register_id')->where('t.business_id', $this->loja->vizinha->id)->where('m.created_at', '>=', now()->subMinute())->count())->toBe(0);
});

it('UC-VLOJ-610 · devolver peça de uma dívida já renegociada: o acordo segue, a devolução abate, e no fim a cliente pagou só a peça que ficou', function () {
    // CONTA À MÃO: comprou 80,00 e 40,00; o acordo juntou 120,00 em 2 × 60,00. Devolve a peça de 80,00: deve 120 − 80 = 40,00.
    //              Paga as duas parcelas (120,00) e recebe os 80,00 da devolução: pagou 40,00 líquido, o preço da peça que ficou.
    $cliente = $this->loja->cliente('Cliente Fictícia Acordo');
    $this->loja->como($this->loja->vendedora);
    [$v80, $v40] = [$this->loja->vender($cliente, 80), $this->loja->vender($cliente, 40)];
    $fin = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar', 'financeiro.juros.dispensar'], $this->loja->empresa);
    $this->loja->como($fin);
    $this->post('/financeiro/unificado/renegociar', ['ids' => [(int) $this->loja->titulo($v80)->id, (int) $this->loja->titulo($v40)->id], 'parcelas' => 2,
        'primeiro' => now()->addMonth()->toDateString(), 'conta_bancaria_id' => $this->loja->contaBancaria(), 'meio_pagamento' => 'dinheiro'])->assertSessionHasNoErrors();
    $divida = fn () => app(DividaDoCliente::class)->total($this->biz, $cliente);
    $abertos = fn (string $tipo) => DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_id', $cliente)->where('tipo', $tipo)->whereIn('status', ['aberto', 'parcial'])
        ->orderBy('id')->pluck('valor_aberto', 'id')->map(fn ($v) => (float) $v);
    expect($divida())->toBe(120.0)->and($abertos('receber')->values()->all())->toBe([60.0, 60.0]);

    $this->loja->como($this->loja->vendedora);
    $this->loja->devolver($v80)->assertOk();
    // Segundo caminho: os títulos abertos dela, a receber menos a pagar.
    expect($divida())->toBe(40.0)->and($abertos('receber')->sum() - $abertos('pagar')->sum())->toBe(40.0)->and($abertos('pagar')->values()->all())->toBe([80.0]);

    $this->loja->como($fin);
    foreach ($abertos('receber')->keys() as $parcela) {
        $this->post("/financeiro/unificado/{$parcela}/baixar", ['meio_pagamento' => 'pix', 'conta_bancaria_id' => $this->loja->contaBancaria()])->assertSessionHasNoErrors();
    }
    $this->loja->pagarNoFinanceiro((int) $abertos('pagar')->keys()->sole(), 80);
    expect([$divida(), $abertos('receber')->sum() + $abertos('pagar')->sum(), $this->loja->situacao($v80), $this->loja->situacao($v40)])->toEqual([0.0, 0.0, 'paid', 'paid']);
    $dinheiro = DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('t.cliente_id', $cliente)->where('b.meio_pagamento', 'pix')
        ->selectRaw("SUM(IF(t.tipo = 'receber', b.valor_baixa, -b.valor_baixa)) as liquido")->value('liquido');
    expect((float) $dinheiro)->toBe(40.0);
});

it('UC-VLOJ-611 · fechar o dia: abertura, vendas, vale, crediário atrasado com multa e juros, carnê e devolução batem com a gaveta', function () {
    /*
     * CONTA À MÃO, só o dinheiro na gaveta (multa 2%, juros 8% ao mês):
     *   abertura .................................................. 100,00
     *   + venda de 80,00 em dinheiro ............................... 80,00
     *   + venda de 120,00: 50,00 em dinheiro e 70,00 no cartão ..... 50,00
     *   + vale-presente em dinheiro ................................ 50,00
     *   + crediário de 100,00, 40 dias de atraso: 2,00 + 10,67 .... 112,67
     *   + 1ª parcela de um carnê de 3 × 30,00, 10 dias: 30,00 + 0,60 + 0,80 = 31,40
     *   − devolução da venda de 80,00, em dinheiro ................. 80,00
     *   = 344,07 na gaveta e 70,00 no cartão. A venda a prazo de 60,00 e o que a cliente ainda deve não entram.
     */
    foreach (['vale_presente' => true, 'juros_no_crediario' => true, 'crediario_multa_pct' => 2, 'crediario_juros_mes_pct' => 8] as $r => $v) {
        ($this->regra)($r, $v);
    }
    $this->loja->como($this->loja->vendedora);
    [$ana, $bia, $cida] = array_map(fn ($n) => $this->loja->cliente("Cliente Fictícia {$n}"), ['Ana', 'Bia', 'Cida']);
    $atrasada = $this->loja->venderVencida($ana, 100, 40);
    $carne = $this->loja->vender($bia, 90);
    $this->loja->parcelar($carne, [[-10, 30.0], [20, 30.0], [50, 30.0]]);
    $velhas = (int) DB::table('transaction_payments')->max('id');

    $turno = ($this->abrir)($this->caixa, $this->a);
    $devolvida = ($this->vender)($cida, 80, ['cash' => 80]);
    ($this->vender)($cida, 120, ['cash' => 50, 'card' => 70]);
    ($this->vender)($cida, 60, []);
    expect($devolvida)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->gaveta)($turno))->toBe([230.0, 70.0]);
    $this->withHeader('X-Chave-De-Envio', 'vale-do-dia')->postJson('/loja/vales-presente', ['valor' => 50, 'metodo' => 'cash', 'location_id' => $this->a])->assertOk();
    $this->flushHeaders();
    expect(($this->gaveta)($turno))->toBe([280.0, 70.0]);
    ($this->receber)($ana, '112,67');
    expect(($this->gaveta)($turno))->toBe([392.67, 70.0])->and($this->loja->situacao($atrasada))->toBe('paid');
    ($this->receber)($bia, '31,40');
    expect(($this->gaveta)($turno))->toBe([424.07, 70.0])->and($this->loja->aberto($carne))->toBe(60.0);
    $this->loja->devolverEReembolsar($devolvida);
    $this->flushHeaders();
    expect(($this->gaveta)($turno))->toBe([344.07, 70.0]);

    // Segundo caminho: os pagamentos do dia (o que entrou de verdade, sem contar o recebimento-pai duas vezes) mais a abertura.
    $doDia = DB::table('transaction_payments as p')->leftJoin('transactions as t', 't.id', '=', 'p.transaction_id')->where('p.business_id', $this->biz)->where('p.id', '>', $velhas)
        ->where('p.method', 'cash')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('transaction_payments as f')->whereColumn('f.parent_id', 'p.id'))
        ->selectRaw("SUM(IF(t.type = 'sell_return', -1, 1) * (p.amount + COALESCE(p.acrescimo_multa, 0) + COALESCE(p.acrescimo_juros, 0))) as v")->value('v');
    expect(round(100 + (float) $doDia, 2))->toBe(344.07);

    // Fecha contando 344,07: não sobra nem falta, e o Financeiro não recebe de novo o que já tem conta própria nem o vale, que a loja ainda deve.
    $this->loja->como($this->caixa);
    $this->post('/cash-register/close-register', ['user_id' => $this->caixa->id, 'closing_amount' => '344,07', 'total_card_slips' => 1, 'total_cheques' => 0])->assertRedirect();
    $t = DB::table('cash_registers')->find($turno);
    expect([$t->status, (float) $t->closing_amount])->toBe(['close', 344.07])->and(($this->gaveta)($turno)[0])->toBe(344.07);
    expect((float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'caixa')->where('origem_id', $turno)->sum('valor_total'))->toBe(0.0);
    // Multa e juros do dia: 2,00 + 10,67 + 0,60 + 0,80 = 14,07, à parte do preço das peças.
    expect(round((float) DB::table('fin_titulo_baixas as b')->join('fin_titulos as f', 'f.id', '=', 'b.titulo_id')->whereIn('f.cliente_id', [$ana, $bia])->sum(DB::raw('b.multa + b.juros')), 2))->toBe(14.07);
});
