<?php

declare(strict_types=1);

use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-096 — um caixa aberto por pessoa, limite de crédito e despesa fixa agendada. Empresa 98.
 *
 * @covers-us US-FIN-096
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(fn () => $this->prepararDinheiro());
afterEach(fn () => $this->travelBack());

function cldAbrirCaixa(object $t, string $fundo = '100'): \Illuminate\Testing\TestResponse
{
    return $t->como()->post('/cash-register', ['amount' => $fundo, 'location_id' => $t->local]);
}

it('US-FIN-096 · abrir o caixa duas vezes deixa um só, com o fundo e a contagem certos', function () {
    cldAbrirCaixa($this);
    cldAbrirCaixa($this)->assertRedirect();
    $abertos = DB::table('cash_registers')->where('user_id', $this->eu->id)->where('status', 'open');
    expect($abertos->count())->toBe(1);
    $this->como();
    expect((float) app(\App\Utils\CashRegisterUtil::class)->getRegisterDetails()->cash_in_hand)->toBe(100.0);
    $this->como()->post('/cash-register/close-register', ['user_id' => $this->eu->id, 'closing_amount' => '100']);
    expect((float) DB::table('cash_registers')->where('user_id', $this->eu->id)->sum('closing_amount'))->toBe(100.0);
    // Fechado o primeiro, a pessoa abre outro.
    cldAbrirCaixa($this, '50');
    expect(DB::table('cash_registers')->where('user_id', $this->eu->id)->count())->toBe(2);
});

it('US-FIN-096 · quem não vende no caixa não abre caixa', function () {
    $this->eu = $this->usuarioComPermissoes(['view_own_expense'], $this->seededTenant());
    cldAbrirCaixa($this)->assertForbidden();
    expect(DB::table('cash_registers')->where('user_id', $this->eu->id)->count())->toBe(0);
});

it('US-FIN-096 · despesa paga em dinheiro sem caixa aberto é gravada', function () {
    $agora = now()->format('d/m/Y H:i');
    $this->como()->post('/expenses', ['location_id' => $this->local, 'final_total' => '50', 'transaction_date' => $agora,
        'payment' => [['amount' => '50', 'method' => 'cash', 'paid_on' => $agora]]], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    $d = \App\Transaction::where('business_id', $this->biz)->where('created_by', $this->eu->id)->where('type', 'expense')->sole();
    expect($this->pago($d))->toBe(50.0)->and($this->situacao($d))->toBe('paid')->and($this->tituloDe($d)->status)->toBe('quitado');
});

it('US-FIN-096 · o limite de crédito conta a dívida de verdade', function () {
    // Limite 100. Vendas de 60 e 40 em aberto: mais 1 passa.
    DB::table('contacts')->where('id', $this->contato)->update(['credit_limit' => 100]);
    $passa = fn (float $valor) => app(TransactionUtil::class)->isCustomerCreditLimitExeeded(
        ['status' => 'final', 'final_total' => $valor, 'contact_id' => $this->contato], null, false) !== false;
    [$a, $b] = [$this->transacao('sell', 60), $this->transacao('sell', 40)];
    expect($passa(1))->toBeTrue();
    // Agrupar só muda a dívida de parcela: continua sem crédito.
    $this->agruparTitulos([(int) $this->tituloDe($a)->id, (int) $this->tituloDe($b)->id]);
    expect($passa(1))->toBeTrue();
    // Recebido o grupo no Financeiro, os 100 voltam: cabe 100, não cabe 100,01.
    $this->baixarTitulo((int) $this->parcelaDoGrupo((int) $this->tituloDe($a)->id)->id);
    expect($passa(100))->toBeFalse()->and($passa(100.01))->toBeTrue();
});

it('US-FIN-096 · recebido em parte no Financeiro libera a mesma parte do limite', function () {
    // Limite 100, venda de 100, 40 recebidos no Financeiro: cabem 40, não 40,01.
    DB::table('contacts')->where('id', $this->contato)->update(['credit_limit' => 100]);
    $v = $this->transacao('sell', 100);
    $this->baixarTitulo((int) $this->tituloDe($v)->id, ['valor_baixa' => '40']);
    $passa = fn (float $valor) => app(TransactionUtil::class)->isCustomerCreditLimitExeeded(
        ['status' => 'final', 'final_total' => $valor, 'contact_id' => $this->contato], null, false) !== false;
    expect($passa(40))->toBeFalse()->and($passa(40.01))->toBeTrue();
});

it('US-FIN-096 · a despesa fixa nasce uma vez por mês, com a conta a pagar, só na empresa ligada', function () {
    app()->detectEnvironment(fn () => 'live');
    config(['app.env' => 'live']);
    $agenda = new \Illuminate\Console\Scheduling\Schedule();
    (fn () => $this->schedule($agenda))->call(app(\App\Console\Kernel::class));
    expect(collect($agenda->events())->filter(fn ($e) => str_contains((string) $e->command, 'pos:generateRecurringExpense --ligadas')))->toHaveCount(1);

    DB::table('business')->where('id', $this->biz)->update(['owner_id' => $this->eu->id]);
    $this->travelTo('2031-01-10 08:00:00');
    $d = $this->transacao('expense', 200, ['is_recurring' => 1, 'recur_interval' => 1, 'recur_interval_type' => 'months', 'recur_repetitions' => 0]);
    $filhas = fn () => DB::table('transactions')->where('recur_parent_id', $d->id)->orderBy('id')->get();
    // Desligada (o padrão): um mês depois, nada nasce.
    config(['despesa_fixa.business_ids' => []]);
    $this->travelTo('2031-02-10 23:35:00');
    $this->artisan('pos:generateRecurringExpense', ['--ligadas' => true]);
    expect($filhas())->toHaveCount(0);

    config(['despesa_fixa.business_ids' => [$this->biz]]);
    // Toda noite de 10/01 a 11/03: nascem a de 10/02 e a de 10/03.
    for ($dia = \Carbon\CarbonImmutable::parse('2031-01-10 23:35:00'); $dia->toDateString() <= '2031-03-11'; $dia = $dia->addDay()) {
        $this->travelTo($dia);
        $this->artisan('pos:generateRecurringExpense', ['--ligadas' => true]);
    }
    expect($filhas()->map(fn ($f) => substr((string) $f->transaction_date, 0, 10))->all())->toBe(['2031-02-10', '2031-03-10']);
    expect(DB::table('fin_titulos')->where('origem', 'despesa')->whereIn('origem_id', $filhas()->pluck('id'))->pluck('valor_aberto')->map(fn ($v) => (float) $v)->all())
        ->toBe([200.0, 200.0]);
});

it('US-FIN-096 · a contagem de recorrências repetidas acha só as que nasceram antes da hora, e não grava nada', function () {
    $mensal = ['is_recurring' => 1, 'recur_interval' => 1, 'recur_interval_type' => 'months'];
    $filha = fn ($mae, string $dia, string $situacao = 'due') => $this->transacao('sell', 100, ['recur_parent_id' => $mae->id,
        'transaction_date' => "{$dia} 23:30:00", 'payment_status' => $situacao]);

    $repetida = $this->transacao('sell', 100, $mensal + ['transaction_date' => '2031-01-10 08:00:00']);
    foreach (['2031-01-11' => 'due', '2031-01-12' => 'paid', '2031-02-10' => 'due', '2031-02-11' => 'due', '2031-03-10' => 'due'] as $dia => $situacao) {
        $filha($repetida, $dia, $situacao);
    }
    $certa = $this->transacao('sell', 100, $mensal + ['transaction_date' => '2031-01-31 08:00:00', 'subscription_repeat_on' => 1]);
    foreach (['2031-02-01', '2031-03-01', '2031-04-01'] as $dia) {
        $filha($certa, $dia);
    }
    $antes = DB::table('transactions')->count();

    \Illuminate\Support\Facades\Artisan::call('financeiro:recorrencias-repetidas', ['--business' => $this->biz, '--json' => true]);

    // À mão: 11/01, 12/01 (paga) e 11/02 nasceram a mais; duas delas seguem sem pagamento.
    expect(json_decode(\Illuminate\Support\Facades\Artisan::output(), true))->toBe([$this->biz => ['sell' => [
        'a_mais' => 3, 'sem_pagamento' => 2, 'de' => '2031-01-11', 'ate' => '2031-02-11']]])
        ->and(DB::table('transactions')->count())->toBe($antes);
});
