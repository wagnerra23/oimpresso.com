<?php

declare(strict_types=1);
// Cobre UC-VLOJ-797 (o que a lixeira do recebimento não pode excluir, e o que sai junto).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\DesfazerBaixa;
use Tests\Support\CaixaDaLoja;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $this->loja = new ClienteDaLojaFixture($this);
    $this->biz = $this->loja->biz;
    $this->travelTo(now()->startOfMonth()->addDays(9)->setTime(10, 0));
    $this->papel = ['sell.create', 'sell.view', 'direct_sell.view', 'direct_sell.access', 'sell.payments', 'delete_sell_payment', 'access_default_selling_price', 'access_all_locations', 'view_cash_register', 'close_cash_register'];
    $this->gerente = $this->usuarioComPermissoes($this->papel, $this->loja->empresa);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P/Preto'], 80.0, [$this->loja->loc => 20.0]);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Exclusão');
    $this->loja->como($this->gerente);
    $this->post('/cash-register', ['amount' => '0,00', 'location_id' => $this->loja->loc])->assertRedirect();
    $this->turno = (int) DB::table('cash_registers')->where('user_id', $this->gerente->id)->where('status', 'open')->value('id');
    $this->vender = function (array $pago, array $mais = []): int {
        $id = CaixaDaLoja::vender($this, $this->loja->loc, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 80)], 80, $pago, $mais + ['pay_term_number' => 30]);
        expect($id)->toBeGreaterThan(0, CaixaDaLoja::recusa());

        return $id;
    };
    $this->linhas = fn (int $venda) => DB::table('transaction_payments')->where('transaction_id', $venda)->orderBy('id')->get();
    $this->excluir = fn (int $id) => $this->delete("/payments/{$id}", [], ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
    $this->oferece = fn (int $venda): array => $this->getJson("/sells/{$venda}/sheet-data")->assertOk()->json('excluir_pagamentos');
    $this->situacao = fn (int $venda): string => (string) DB::table('transactions')->where('id', $venda)->value('payment_status');
    $this->naGaveta = fn (): float => round((float) DB::table('cash_register_transactions')->where('cash_register_id', $this->turno)->where('pay_method', 'cash')->whereNotNull('transaction_id')
        ->sum(DB::raw("IF(type = 'credit', amount, -1 * amount)")), 2);
});

it('UC-VLOJ-797 · recebimento que o banco confirmou, ou que saiu na folha, não se exclui pela venda', function (array $marca, string $frase) {
    $venda = ($this->vender)(['cash' => 80]);
    $id = (int) ($this->linhas)($venda)[0]->id;
    expect(($this->oferece)($venda))->toBe([$id]);
    DB::table('transaction_payments')->where('id', $id)->update($marca);
    expect(($this->oferece)($venda))->toBe([]);
    ($this->excluir)($id)->assertOk()->assertJson(['success' => false, 'msg' => $frase]);
    expect(($this->linhas)($venda))->toHaveCount(1)->and(($this->situacao)($venda))->toBe('paid')->and(($this->naGaveta)())->toBe(80.0);
})->with([
    'boleto ou Pix da venda' => [['method' => 'bank_transfer', 'transaction_no' => 'PG-COB-91'], DesfazerBaixa::DO_BANCO],
    'boleto da parcela' => [['method' => 'bank_transfer', 'transaction_no' => 'PG-TIT-92'], DesfazerBaixa::DO_BANCO],
    'cartão pago no link do documento' => [['paid_through_link' => 1, 'gateway' => 'stripe'], DesfazerBaixa::DO_BANCO],
    'desconto na folha' => [['method' => 'folha', 'transaction_no' => 'FOLHA-93'], 'Este valor foi descontado na folha da funcionária: corrija o desconto na folha.'],
]);

it('UC-VLOJ-797 · recebimento com a baixa no banco ou no extrato segue a mesma recusa do Financeiro', function () {
    $venda = ($this->vender)([]);
    $this->postJson("/sells/{$venda}/quick-payment", ['amount' => 80, 'method' => 'cash'])->assertOk();
    $id = (int) ($this->linhas)($venda)[0]->id;
    $baixa = DB::table('fin_titulo_baixas')->where('business_id', $this->biz)->where('transaction_payment_id', $id)->value('id');
    expect($baixa)->not->toBeNull();
    DB::table('fin_titulo_baixas')->where('id', $baixa)->update(['cobranca_id' => 91]);
    expect(($this->oferece)($venda))->toBe([]);
    ($this->excluir)($id)->assertJson(['success' => false, 'msg' => DesfazerBaixa::DO_BANCO]);
    DB::table('fin_titulo_baixas')->where('id', $baixa)->update(['cobranca_id' => null]);
    ($this->excluir)($id)->assertJson(['success' => true]);
    expect(($this->naGaveta)())->toBe(0.0);
});

/** CONTA À MÃO: venda de 80,00 com 100,00 em dinheiro e troco de 20,00. Gaveta 80,00; excluído o recebimento, 0,00. */
it('UC-VLOJ-797 · o troco não tem lixeira, e sai junto com o recebimento dele', function () {
    $venda = ($this->vender)(['cash' => 100], ['change_return' => '20,00']);
    if (count(($this->linhas)($venda)) === 1) {
        DB::table('transaction_payments')->insert(['transaction_id' => $venda, 'business_id' => $this->biz, 'amount' => 20, 'method' => 'cash', 'is_return' => 1, 'paid_on' => now(), 'created_by' => $this->gerente->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('cash_register_transactions')->insert(['cash_register_id' => $this->turno, 'transaction_id' => $venda, 'amount' => 20, 'pay_method' => 'cash', 'type' => 'debit', 'transaction_type' => 'refund', 'created_at' => now(), 'updated_at' => now()]);
    }
    [$recebido, $troco] = [($this->linhas)($venda)->firstWhere('is_return', 0), ($this->linhas)($venda)->firstWhere('is_return', 1)];
    expect(($this->naGaveta)())->toBe(80.0)->and(($this->oferece)($venda))->toBe([(int) $recebido->id])
        ->and(collect($this->getJson("/sells/{$venda}/sheet-data")->json('payments'))->pluck('troco', 'id')->all())->toBe([(int) $recebido->id => false, (int) $troco->id => true]);
    ($this->excluir)((int) $troco->id)->assertJson(['success' => false]);
    expect(($this->naGaveta)())->toBe(80.0);

    ($this->excluir)((int) $recebido->id)->assertJson(['success' => true]);
    expect(($this->linhas)($venda))->toHaveCount(0)->and(($this->naGaveta)())->toBe(0.0)->and(($this->situacao)($venda))->toBe('due');
});

/** CONTA À MÃO: 60,00 em Pix + 40,00 em dinheiro − 20,00 de troco = 80,00; a gaveta tem 20,00 em dinheiro. Sai o dinheiro: gaveta 0 e 60,00 em Pix. */
it('UC-VLOJ-797 · com Pix e dinheiro, o troco sai com o dinheiro, e não com o Pix', function (string $sai, int $restam) {
    $venda = ($this->vender)(['custom_pay_1' => 60, 'cash' => 40], ['change_return' => '20,00']);
    if (($this->linhas)($venda)->where('is_return', 1)->isEmpty()) {
        DB::table('transaction_payments')->insert(['transaction_id' => $venda, 'business_id' => $this->biz, 'amount' => 20, 'method' => 'cash', 'is_return' => 1, 'paid_on' => now(), 'created_by' => $this->gerente->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('cash_register_transactions')->insert(['cash_register_id' => $this->turno, 'transaction_id' => $venda, 'amount' => 20, 'pay_method' => 'cash', 'type' => 'debit', 'transaction_type' => 'refund', 'created_at' => now(), 'updated_at' => now()]);
    }
    expect(($this->naGaveta)())->toBe(20.0);
    ($this->excluir)((int) ($this->linhas)($venda)->where('is_return', 0)->firstWhere('method', $sai)->id)->assertJson(['success' => true]);
    expect(($this->linhas)($venda))->toHaveCount($restam)->and(($this->naGaveta)())->toBe($sai === 'cash' ? 0.0 : 20.0);
})->with(['sai o dinheiro' => ['cash', 1], 'sai o Pix' => ['custom_pay_1', 2]]);

it('UC-VLOJ-797 · quem só vê as próprias vendas não exclui o recebimento da venda de outra pessoa', function () {
    $venda = ($this->vender)(['cash' => 80]);
    $id = (int) ($this->linhas)($venda)[0]->id;
    $this->loja->como($this->usuarioComPermissoes(['sell.create', 'direct_sell.access', 'view_own_sell_only', 'delete_sell_payment', 'access_all_locations'], $this->loja->empresa));
    ($this->excluir)($id)->assertNotFound();
    expect(($this->linhas)($venda))->toHaveCount(1);
    // O mesmo recebimento como parte de um da ficha.
    $pai = (int) DB::table('transaction_payments')->insertGetId(['transaction_id' => null, 'business_id' => $this->biz, 'amount' => 80, 'method' => 'cash', 'is_return' => 0, 'paid_on' => now(), 'payment_for' => $this->cliente, 'created_by' => $this->gerente->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transaction_payments')->where('id', $id)->update(['parent_id' => $pai]);
    ($this->excluir)($pai)->assertNotFound();
    expect(($this->linhas)($venda))->toHaveCount(1);
    DB::table('transaction_payments')->where('id', $id)->update(['parent_id' => null]);
    DB::table('transactions')->where('id', $venda)->update(['created_by' => auth()->id()]);
    ($this->excluir)($id)->assertJson(['success' => true]);
});

it('UC-VLOJ-797 · mês fechado recusa dizendo o mês, e dia já assinado avisa que mudou', function () {
    app(RegrasDaLoja::class)->definir($this->biz, 'fechamento_da_rede', true);
    $venda = ($this->vender)(['cash' => 80]);
    $id = (int) ($this->linhas)($venda)[0]->id;
    $rede = app(\App\Services\Loja\FechamentoDaRede::class);
    $hoje = \Illuminate\Support\Carbon::today();
    $rede->fechar($this->biz, $this->loja->loc, 'Loja', $hoje, 'caixa ainda aberto', (int) $this->gerente->id);
    $dia = fn (): array => $rede->doDia($this->biz, $hoje, [$this->loja->loc => 'Loja'])[0];
    expect($dia()['fechado']['mudou'])->toBeFalse()->and($dia()['recebido'])->toBe(80.0);

    \App\TransactionPayment::deleting($trava = function (): void {
        if ($this->mesFechado ?? false) {
            throw \Illuminate\Validation\ValidationException::withMessages(['mes_fechado' => 'O mês 12/2026 está fechado. Use uma data depois dele ou peça para reabrir em Rotinas.']);
        }
    });
    $this->mesFechado = true;
    ($this->excluir)($id)->assertJson(['success' => false, 'msg' => 'O mês 12/2026 está fechado. Use uma data depois dele ou peça para reabrir em Rotinas.']);
    expect(($this->linhas)($venda))->toHaveCount(1);

    $this->mesFechado = false;
    ($this->excluir)($id)->assertJson(['success' => true]);
    expect($dia()['fechado']['mudou'])->toBeTrue()->and($dia()['recebido'])->toBe(0.0);
});

/** CONTA À MÃO: recebido 80,00; com uma venda a prazo de 80,00 no mesmo dia já havia pendência ao assinar. Excluído, recebido 0,00; o prazo pago depois não acusa. */
it('UC-VLOJ-810 · dia assinado com pendência também avisa quando um recebimento sai, e não quando a cliente paga depois', function () {
    app(RegrasDaLoja::class)->definir($this->biz, 'fechamento_da_rede', true);
    $venda = ($this->vender)(['cash' => 80]);
    $prazo = ($this->vender)([]);
    $rede = app(\App\Services\Loja\FechamentoDaRede::class);
    $hoje = \Illuminate\Support\Carbon::today();
    $rede->fechar($this->biz, $this->loja->loc, 'Loja', $hoje, 'venda a prazo e caixa aberto', (int) $this->gerente->id);
    $dia = fn (): array => $rede->doDia($this->biz, $hoje, [$this->loja->loc => 'Loja'])[0];
    expect($dia()['fechado']['mudou'])->toBeFalse()->and($dia()['recebido'])->toBe(80.0);

    DB::table('transaction_payments')->insert(['transaction_id' => $prazo, 'business_id' => $this->biz, 'amount' => 30, 'method' => 'cash', 'is_return' => 0, 'paid_on' => now(), 'created_by' => $this->gerente->id, 'created_at' => now(), 'updated_at' => now()]);
    expect($dia()['recebido'])->toBe(110.0)->and($dia()['fechado']['mudou'])->toBeFalse();
    DB::table('transaction_payments')->where('transaction_id', $prazo)->delete();

    ($this->excluir)((int) ($this->linhas)($venda)[0]->id)->assertJson(['success' => true]);
    expect($dia()['recebido'])->toBe(0.0)->and($dia()['fechado']['mudou'])->toBeTrue();
    // Assinado antes da coluna: segue a regra de antes, sem acusar à toa.
    DB::table('loja_fechamentos')->where('business_id', $this->biz)->update(['recebido' => null, 'pendencias' => 9]);
    expect($dia()['fechado']['mudou'])->toBeFalse();
});

it('UC-VLOJ-811 · o valor e a forma do que o banco confirmou não mudam pela tela de editar; a observação muda', function () {
    $venda = ($this->vender)(['cash' => 80]);
    $id = (int) ($this->linhas)($venda)[0]->id;
    $papel = $this->usuarioComPermissoes([...$this->papel, 'edit_sell_payment'], $this->loja->empresa);
    $this->loja->como($papel);
    $editar = fn (string $valor, string $forma, string $nota = '') => $this->put("/payments/{$id}", ['amount' => $valor, 'method' => $forma, 'note' => $nota, 'paid_on' => now()->format('Y-m-d\TH:i')], ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
    $editar('70,00', 'cash');
    expect((float) ($this->linhas)($venda)[0]->amount)->toBe(70.0); // o da loja continua podendo
    $editar('80,00', 'cash');

    DB::table('transaction_payments')->where('id', $id)->update(['transaction_no' => 'PG-COB-91', 'method' => 'bank_transfer']);
    $editar('1,00', 'bank_transfer');
    $editar('80,00', 'cash');
    expect((float) ($this->linhas)($venda)[0]->amount)->toBe(80.0)->and(($this->linhas)($venda)[0]->method)->toBe('bank_transfer')->and(($this->situacao)($venda))->toBe('paid');
    $editar('80,00', 'bank_transfer', 'conferido no extrato');
    expect(($this->linhas)($venda)[0]->note)->toBe('conferido no extrato');
});
