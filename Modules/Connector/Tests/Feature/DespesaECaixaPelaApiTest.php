<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\Support\EstoqueFixture;
use Tests\Support\TokenPassport;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Regra mestre de VALOR — despesa e caixa pela API: o certo grava igual a antes, o errado é recusado (422) e nada é gravado.
 * Decisão [W] 2026-12-29. Tenant fictício 98 (ADR 0358).
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    $this->seededSupportClientTenant();
    TokenPassport::chaves();
    $this->loja = EstoqueFixture::locationId(98, '-DCX');
    $this->ref = 'DCX-'.uniqid();
    $this->user = $this->usuarioComPermissoes(['expense.add', 'expense.edit', 'view_cash_register', 'close_cash_register', 'access_all_locations']);
    Passport::actingAs($this->user, [], 'api');
    $this->despesa = fn (array $corpo) => $this->postJson('/connector/api/expense', $corpo + ['ref_no' => $this->ref, 'location_id' => $this->loja, 'final_total' => 100]);
    $this->gravada = fn () => DB::table('transactions')->where('ref_no', $this->ref)->first();
    $this->caixa = fn (array $corpo) => $this->postJson('/connector/api/cash-register', $corpo + ['location_id' => $this->loja, 'status' => 'open']);
});

function pagoNaDespesa(int $id): float
{
    return (float) DB::table('transaction_payments')->where('transaction_id', $id)->sum('amount');
}

it('despesa certa grava o valor enviado', function (array $corpo, float $total, float $pago, string $situacao) {
    ($this->despesa)($corpo)->assertSuccessful();

    $t = ($this->gravada)();
    expect([(float) $t->final_total, (float) $t->total_before_tax, pagoNaDespesa($t->id), $t->payment_status])->toBe([$total, $total, $pago, $situacao]);
})->with([
    'inteiro' => [['final_total' => 110], 110.0, 0.0, 'due'],
    'texto com centavos' => [['final_total' => '110.50'], 110.5, 0.0, 'due'],
    'paga inteira' => [['final_total' => 110.5, 'payment' => [['amount' => '110.50', 'method' => 'cash']]], 110.5, 110.5, 'paid'],
    'paga em parte, três casas em texto' => [['final_total' => 110.5, 'payment' => [['amount' => '100.500', 'method' => 'cash']]], 110.5, 100.5, 'partial'],
    'centavos que somam o total' => [['final_total' => 0.3, 'payment' => [['amount' => 0.1, 'method' => 'cash'], ['amount' => 0.2, 'method' => 'cash']]], 0.3, 0.3, 'paid'],
]);

it('cada forma de pagamento da tela é aceita', function (string $forma) {
    ($this->despesa)(['payment' => [['amount' => 40, 'method' => $forma]]])->assertSuccessful();
    expect(DB::table('transaction_payments')->where('transaction_id', ($this->gravada)()->id)->value('method'))->toBe($forma);
})->with(['cash', 'card', 'cheque', 'bank_transfer', 'other', 'custom_pay_1', 'custom_pay_7']);

it('data certa é gravada como veio', function (string $data, string $gravada) {
    ($this->despesa)(['transaction_date' => $data])->assertSuccessful();
    expect(($this->gravada)()->transaction_date)->toBe($gravada);
})->with([
    ['2026-12-31 10:20:30', '2026-12-31 10:20:30'], ['2026-12-31', '2026-12-31 00:00:00'], ['2020-5-7 15:20:22', '2020-05-07 15:20:22'],
]);

it('despesa errada é recusada e nada é gravado', function (array $corpo, string $campo) {
    ($this->despesa)($corpo)->assertStatus(422)->assertJsonValidationErrors($campo);
    expect(($this->gravada)())->toBeNull();
})->with([
    'milhar e vírgula' => [['final_total' => '1.234,56'], 'final_total'],
    'vírgula' => [['final_total' => '1234,56'], 'final_total'],
    'texto' => [['final_total' => 'abc'], 'final_total'],
    'zero' => [['final_total' => 0], 'final_total'],
    'negativa' => [['final_total' => -50], 'final_total'],
    'vazia' => [['final_total' => null], 'final_total'],
    'sem loja' => [['location_id' => null], 'location_id'],
    'data brasileira' => [['transaction_date' => '31/12/2026'], 'transaction_date'],
    'data em palavras' => [['transaction_date' => 'ontem'], 'transaction_date'],
    'pagamento negativo' => [['payment' => [['amount' => -100, 'method' => 'cash']]], 'payment.0.amount'],
    'pagamento com vírgula' => [['payment' => [['amount' => '10,00', 'method' => 'cash']]], 'payment.0.amount'],
    'pagamento maior' => [['payment' => [['amount' => 100.01, 'method' => 'cash']]], 'payment'],
    'forma de pagamento inventada' => [['payment' => [['amount' => 100, 'method' => 'fiado_do_ze']]], 'payment.0.method'],
    'pagamento sem forma' => [['payment' => [['amount' => 100]]], 'payment.0.method'],
    'repetição negativa' => [['is_recurring' => 1, 'recur_interval' => -5, 'recur_interval_type' => 'months'], 'recur_interval'],
    'pagamentos que somam mais' => [['payment' => [['amount' => 60, 'method' => 'cash'], ['amount' => 60, 'method' => 'cash']]], 'payment'],
]);

it('is_recurring diz se a despesa se repete', function (mixed $valor, int $repete) {
    ($this->despesa)(['is_recurring' => $valor, 'recur_interval' => 1, 'recur_interval_type' => 'months'])->assertSuccessful();
    expect((int) ($this->gravada)()->is_recurring)->toBe($repete);
})->with([[0, 0], [false, 0], [1, 1], ['1', 1]]);

it('editar: valor e data errados não mudam nada; o certo muda só o que veio', function () {
    ($this->despesa)(['final_total' => 110, 'transaction_date' => '2026-12-01 08:00:00'])->assertSuccessful();
    $antes = ($this->gravada)();
    $editar = fn (array $corpo) => $this->putJson('/connector/api/expense/'.$antes->id, $corpo);

    foreach ([['final_total' => '1.234,56'], ['final_total' => 'abc'], ['final_total' => -50], ['final_total' => 0], ['final_total' => null], ['transaction_date' => '31/12/2026'], ['location_id' => null], ['recur_interval' => -5]] as $corpo) {
        $editar($corpo)->assertStatus(422)->assertJsonValidationErrors(array_key_first($corpo));
        expect(($this->gravada)())->toEqual($antes);
    }

    $editar(['final_total' => '220.50'])->assertSuccessful();
    $depois = ($this->gravada)();
    expect([(float) $depois->final_total, (float) $depois->total_before_tax, $depois->transaction_date, $depois->location_id])
        ->toBe([220.5, 220.5, $antes->transaction_date, $antes->location_id]);
});

it('editar despesa não alcança uma venda', function () {
    $venda = (int) DB::table('transactions')->insertGetId([
        'business_id' => 98, 'location_id' => $this->loja, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'transaction_date' => now(),
        'total_before_tax' => 80, 'final_total' => 80, 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->putJson('/connector/api/expense/'.$venda, ['final_total' => 1])->assertStatus(400);
    expect((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(80.0);
});

it('caixa certo abre com o valor enviado', function (array $corpo, float $inicial) {
    ($this->caixa)($corpo)->assertSuccessful();
    $id = DB::table('cash_registers')->where('user_id', $this->user->id)->value('id');
    expect((float) DB::table('cash_register_transactions')->where('cash_register_id', $id)->sum('amount'))->toBe($inicial);
})->with([
    'com valor' => [['initial_amount' => '50.50'], 50.5],
    'sem valor' => [[], 0.0],
    'já fechado' => [['status' => 'close', 'initial_amount' => 10, 'closing_amount' => 10, 'created_at' => '2026-12-29 08:00:00', 'closed_at' => '2026-12-29 18:00:00'], 10.0],
]);

it('caixa errado é recusado e nada é gravado', function (array $corpo, string $campo) {
    ($this->caixa)($corpo)->assertStatus(422)->assertJsonValidationErrors($campo);
    expect(DB::table('cash_registers')->where('user_id', $this->user->id)->count())->toBe(0);
})->with([
    'milhar e vírgula' => [['initial_amount' => '1.234,56'], 'initial_amount'],
    'texto' => [['initial_amount' => 'abc'], 'initial_amount'],
    'negativo' => [['initial_amount' => -50], 'initial_amount'],
    'situação inventada' => [['status' => 'aberto'], 'status'],
    'fechamento negativo' => [['status' => 'close', 'closing_amount' => -10], 'closing_amount'],
    'fechamento em texto' => [['status' => 'close', 'closing_amount' => '10,00'], 'closing_amount'],
    'sem loja' => [['location_id' => null], 'location_id'],
    'data brasileira' => [['created_at' => '29/12/2026 08:00'], 'created_at'],
    'fecha antes de abrir' => [['status' => 'close', 'created_at' => '2026-12-29 10:00:00', 'closed_at' => '2026-12-01 10:00:00'], 'closed_at'],
]);
