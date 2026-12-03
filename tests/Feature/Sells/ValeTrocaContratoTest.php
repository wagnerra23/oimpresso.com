<?php
// @covers-us US-VEST-021

declare(strict_types=1);

use App\Transaction;
use App\TransactionPayment;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UC-SRETVT-01..05 · US-VEST-021 — vale-troca: o valor da devolução vira saldo de Adiantamento
 * do cliente (decisão [W] 2026-10-26), o saldo que o caixa já aceita como forma de pagamento.
 *
 * Âncora: UC-SRETVT-* (derivado da US-VEST-021); a lista antiga SellReturn/Index saiu na onda 1, passo 4 da ADR 0465, e o vale pela tela nova é o UC-DVOC-14 (Ocorrencias/Index.casos.md).
 *
 * Números feitos à mão (cliente começa com saldo 20,00):
 *   devolução de 150,00 → vale de 150,00 → saldo 170,00, devolução paga
 *   apagar o vale → saldo volta a 20,00 (o caso confere 170,00 antes de apagar: com os listeners
 *   antigos ia a −130,00 e voltava a 20,00 — ida e volta erradas se anulam, então só o saldo do
 *   meio discrimina)
 *   devolução de 150,00 com 50,00 já pagos em dinheiro → vale de 100,00 → saldo 120,00
 */
uses(DatabaseTransactions::class, \Tests\Support\WithSeededTenant::class);

beforeEach(function () {
    if (! Schema::hasTable('transaction_payments') || ! Schema::hasColumn('contacts', 'balance')) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL / CT 100.');
    }
    $biz = $this->seededTenant();
    $this->bizId = (int) $biz->id;
    $this->user = $this->usuarioComPermissoes(['access_sell_return'], $biz);

    $this->cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'Cliente Vale Teste',
        'contact_id' => 'VT-' . uniqid(), 'balance' => '20.0000', 'created_by' => $this->user->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->devolucao = fn (int $bizId = 0, ?int $cliente = null) => Transaction::create([
        'business_id' => $bizId ?: $this->bizId, 'type' => 'sell_return', 'status' => 'final',
        'payment_status' => 'due', 'contact_id' => $cliente ?? $this->cliente,
        'invoice_no' => 'DEV-' . uniqid(), 'transaction_date' => now(), 'final_total' => 150.00,
        'total_before_tax' => 150.00, 'tax_amount' => 0, 'discount_amount' => 0, 'created_by' => $this->user->id,
    ]);
    $this->saldo = fn () => (string) DB::table('contacts')->where('id', $this->cliente)->value('balance');
    $this->vale = fn (int $id) => $this->actingAs($this->user)
        ->withSession(['user.business_id' => $this->bizId, 'business.id' => $this->bizId, 'business.enabled_modules' => []])
        ->postJson("/sell-return/{$id}/vale-troca");
});

it('UC-SRETVT-01 a devolução vira saldo do cliente e fica paga', function () {
    $dev = ($this->devolucao)();

    ($this->vale)($dev->id)->assertOk()
        ->assertJsonPath('valor', '150.0000')
        ->assertJsonPath('saldo_cliente', '170.0000');

    expect(($this->saldo)())->toBe('170.0000');
    expect(DB::table('transactions')->where('id', $dev->id)->value('payment_status'))->toBe('paid');
    $tp = DB::table('transaction_payments')->where('transaction_id', $dev->id)->first();
    expect([$tp->method, $tp->transaction_no, (int) $tp->payment_for])->toBe(['advance', 'VT-' . $dev->id, $this->cliente]);
});

it('UC-SRETVT-02 credita só o que falta pagar da devolução', function () {
    $dev = ($this->devolucao)();
    DB::table('transaction_payments')->insert([
        'business_id' => $this->bizId, 'transaction_id' => $dev->id, 'amount' => '50.0000', 'is_return' => 0,
        'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    ($this->vale)($dev->id)->assertOk()->assertJsonPath('valor', '100.0000');
    expect(($this->saldo)())->toBe('120.0000');
});

it('UC-SRETVT-03 devolução já paga não vira vale de novo', function () {
    $dev = ($this->devolucao)();
    ($this->vale)($dev->id)->assertOk();

    ($this->vale)($dev->id)->assertStatus(422)->assertJsonPath('erro', 'sem_saldo');
    expect(($this->saldo)())->toBe('170.0000');
});

it('UC-SRETVT-04 apagar o vale tira do saldo o que ele pôs', function () {
    $dev = ($this->devolucao)();
    ($this->vale)($dev->id)->assertOk();
    expect(($this->saldo)())->toBe('170.0000');
    $tp = TransactionPayment::where('transaction_id', $dev->id)->firstOrFail();

    TransactionPayment::deletePayment($tp);

    expect(($this->saldo)())->toBe('20.0000');
});

it('UC-SRETVT-05 [T0] devolução de outra empresa não vira vale', function () {
    $outro = (int) DB::table('business')->where('id', '!=', $this->bizId)->orderBy('id')->value('id');
    if ($outro === 0) {
        $this->markTestSkipped('Só um business semeado.');
    }
    $alheio = (int) DB::table('contacts')->insertGetId([
        'business_id' => $outro, 'type' => 'customer', 'name' => 'Cliente alheio',
        'contact_id' => 'VTX-' . uniqid(), 'balance' => '0.0000', 'created_by' => $this->user->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $dev = ($this->devolucao)($outro, $alheio);

    ($this->vale)($dev->id)->assertStatus(404);
    expect(DB::table('transaction_payments')->where('transaction_id', $dev->id)->count())->toBe(0);
    expect((string) DB::table('contacts')->where('id', $alheio)->value('balance'))->toBe('0.0000');
});

it('UC-SRADDV-01 a tela de registro pede o vale pela venda de origem', function () {
    $venda = Transaction::create([
        'business_id' => $this->bizId, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid',
        'contact_id' => $this->cliente, 'invoice_no' => 'V-' . uniqid(), 'transaction_date' => now(),
        'final_total' => 300.00, 'total_before_tax' => 300.00, 'tax_amount' => 0, 'discount_amount' => 0,
        'created_by' => $this->user->id,
    ]);
    $dev = ($this->devolucao)();
    DB::table('transactions')->where('id', $dev->id)->update(['return_parent_id' => $venda->id]);

    $this->actingAs($this->user)
        ->withSession(['user.business_id' => $this->bizId, 'business.id' => $this->bizId, 'business.enabled_modules' => []])
        ->postJson("/sell-return/vale-troca-da-venda/{$venda->id}")
        ->assertOk()->assertJsonPath('valor', '150.0000');
    expect(($this->saldo)())->toBe('170.0000');

    // Venda sem devolução: 404, nada muda.
    $this->actingAs($this->user)
        ->withSession(['user.business_id' => $this->bizId, 'business.id' => $this->bizId, 'business.enabled_modules' => []])
        ->postJson('/sell-return/vale-troca-da-venda/' . ($venda->id + 999999))
        ->assertStatus(404);
});

it('UC-SRADDV-02 devolução do Cliente padrão não vira vale', function () {
    $padrao = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'Cliente padrão teste', 'is_default' => 1,
        'contact_id' => 'VTP-' . uniqid(), 'balance' => '0.0000', 'created_by' => $this->user->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $dev = ($this->devolucao)(0, $padrao);

    ($this->vale)($dev->id)->assertStatus(422)->assertJsonPath('erro', 'cliente_padrao');
    expect((string) DB::table('contacts')->where('id', $padrao)->value('balance'))->toBe('0.0000');
    expect(DB::table('transaction_payments')->where('transaction_id', $dev->id)->count())->toBe(0);
});
