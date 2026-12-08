<?php
// @covers-us US-VEST-021

declare(strict_types=1);

use App\Exceptions\AdvanceBalanceNotAvailable;
use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UC-SADI-03 · O servidor confere a SOMA das linhas "Adiantamento" contra o saldo do cliente.
 *
 * Antes, `TransactionUtil::createOrUpdatePaymentLines` comparava cada linha sozinha com o saldo:
 * com saldo 60,00, duas linhas de 40,00 passavam (80,00 usados, saldo ia a −20,00). Com o
 * abatimento automático da venda (UC-SADI-02) mais uma linha "Adiantamento" lançada à mão, isso
 * deixaria de ser teórico. Números à mão, cliente com saldo 60,00:
 *   40,00 + 20,00 = 60,00 → aceita (igual ao saldo)
 *   40,00 + 40,00 = 80,00 → recusa, nenhuma linha gravada
 *   0,10 + 0,20 com saldo 0,30 → aceita (conta em centavos, não em float)
 */
uses(DatabaseTransactions::class, \Tests\Support\WithSeededTenant::class);

beforeEach(function () {
    if (! Schema::hasTable('transaction_payments') || ! Schema::hasColumn('contacts', 'balance')) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL.');
    }
    $biz = $this->seededTenant();
    $this->bizId = (int) $biz->id;
    $this->userId = (int) DB::table('users')->where('business_id', $this->bizId)->value('id');

    $this->cliente = fn (string $saldo) => (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'Cliente Adiantamento Teste',
        'contact_id' => 'ADI-' . uniqid(), 'balance' => $saldo, 'created_by' => $this->userId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->venda = fn (int $cliente) => Transaction::create([
        'business_id' => $this->bizId, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'contact_id' => $cliente, 'invoice_no' => 'ADI-' . uniqid(), 'transaction_date' => now(),
        'final_total' => 100.00, 'total_before_tax' => 100.00, 'tax_amount' => 0, 'discount_amount' => 0,
        'created_by' => $this->userId,
    ]);
    $this->pagar = fn (Transaction $venda, array $valores) => app(TransactionUtil::class)->createOrUpdatePaymentLines(
        $venda,
        array_map(fn ($v) => ['amount' => $v, 'method' => 'advance', 'paid_on' => null], $valores),
        $this->bizId,
        $this->userId,
        false,
    );
    $this->linhas = fn (Transaction $venda) => DB::table('transaction_payments')->where('transaction_id', $venda->id)->count();
});

it('UC-SADI-03 duas linhas que somam o saldo exato são aceitas', function () {
    $venda = ($this->venda)(($this->cliente)('60.0000'));

    ($this->pagar)($venda, [40.00, 20.00]);

    expect(($this->linhas)($venda))->toBe(2);
});

it('UC-SADI-03 duas linhas que juntas passam do saldo são recusadas e nada é gravado', function () {
    $venda = ($this->venda)(($this->cliente)('60.0000'));

    expect(fn () => ($this->pagar)($venda, [40.00, 40.00]))->toThrow(AdvanceBalanceNotAvailable::class);
    expect(($this->linhas)($venda))->toBe(0);
});

it('UC-SADI-03 uma linha acima do saldo segue recusada (comportamento de antes)', function () {
    $venda = ($this->venda)(($this->cliente)('60.0000'));

    expect(fn () => ($this->pagar)($venda, [60.01]))->toThrow(AdvanceBalanceNotAvailable::class);
});

it('UC-SADI-03 a soma é em centavos: 0,10 + 0,20 cabe num saldo de 0,30', function () {
    $venda = ($this->venda)(($this->cliente)('0.3000'));

    ($this->pagar)($venda, [0.1, 0.2]);

    expect(($this->linhas)($venda))->toBe(2);
});
