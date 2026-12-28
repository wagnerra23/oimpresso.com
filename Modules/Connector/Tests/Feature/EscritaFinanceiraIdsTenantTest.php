<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tier 0 (ADR 0093) + regra mestre de VALOR — ids do corpo nas escritas financeiras da API.
 *
 * Contrato: conta, local, contato, usuário, categoria e imposto vindos do corpo têm de ser da empresa
 * do token; senão a escrita é recusada inteira. Com ids próprios, os valores são os de sempre.
 * Tenants fictícios 98 × 99 (ADR 0358).
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    $this->seededSupportClientTenant();
    // O livro das contas só é gravado com o módulo de contas ligado.
    DB::table('business')->whereIn('id', [98, 99])->update(['enabled_modules' => json_encode(['account'])]);
    $this->ids = [98 => idsFinanceiros(98), 99 => idsFinanceiros(99)];
    $this->ref = 'ESCOPO-'.uniqid();
    Passport::actingAs($this->usuarioComPermissoes(['sell.create', 'direct_sell.access', 'sell.payments', 'expense.add', 'expense.edit', 'view_cash_register', 'close_cash_register', 'customer.create', 'access_all_locations']), [], 'api');
});

/** Um registro de cada tipo na empresa; imposto de 10%. */
function idsFinanceiros(int $biz): array
{
    $dono = EstoqueFixture::userId($biz);
    $base = ['business_id' => $biz, 'name' => 'Escopo '.$biz, 'created_at' => now(), 'updated_at' => now()];
    $categoria = (int) DB::table('expense_categories')->insertGetId($base);

    return [
        'location_id' => EstoqueFixture::locationId($biz, '-API'),
        'contact_id' => (int) DB::table('contacts')->insertGetId($base + [
            'type' => 'customer', 'mobile' => '', 'contact_id' => 'ESC'.$biz.uniqid(), 'created_by' => $dono,
        ]),
        'expense_for' => $dono,
        'expense_category_id' => $categoria,
        'expense_sub_category_id' => (int) DB::table('expense_categories')->insertGetId($base + ['parent_id' => $categoria]),
        'tax_id' => (int) DB::table('tax_rates')->insertGetId($base + ['amount' => 10, 'for_tax_group' => 0, 'created_by' => $dono]),
        'account_id' => (int) DB::table('accounts')->insertGetId($base + ['account_number' => 'E'.$biz, 'created_by' => $dono]),
    ];
}

/** Saldo pelo livro da conta (créditos − débitos): 2º caminho, independente da linha de pagamento. */
function saldoNoLivro(int $conta): float
{
    return (float) DB::table('account_transactions')->where('account_id', $conta)
        ->selectRaw("COALESCE(SUM(IF(type = 'credit', amount, -amount)), 0) s")->value('s');
}

function somaPagaNaConta(int $conta): float
{
    return (float) DB::table('transaction_payments')->where('account_id', $conta)->sum('amount');
}

function vendaPelaApi(array $ids, int $conta)
{
    $p = EstoqueFixture::singleProduct(98, false);

    // `pending`: grava pagamento sem o fechamento, que lê o cliente OAuth do token real.
    return test()->postJson('/connector/api/sell', ['sells' => [[
        'location_id' => $ids['location_id'], 'contact_id' => $ids['contact_id'], 'status' => 'pending',
        'products' => [['product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 2, 'unit_price' => 60]],
        'payments' => [['amount' => 120, 'method' => 'cash', 'account_id' => $conta]],
    ]]]);
}

it('pagamento de contato não credita conta de outra empresa; a própria recebe o valor', function () {
    $corpo = ['contact_id' => $this->ids[98]['contact_id'], 'amount' => 250, 'method' => 'cash'];

    $r = $this->postJson('/connector/api/contactapi-payment', $corpo + ['account_id' => $this->ids[99]['account_id']]);
    expect(saldoNoLivro($this->ids[99]['account_id']))->toBe(0.0);
    expect(somaPagaNaConta($this->ids[99]['account_id']))->toBe(0.0);
    $r->assertStatus(400);

    $this->postJson('/connector/api/contactapi-payment', $corpo + ['account_id' => $this->ids[98]['account_id']])->assertSuccessful();
    expect(saldoNoLivro($this->ids[98]['account_id']))->toBe(250.0);
    expect(somaPagaNaConta($this->ids[98]['account_id']))->toBe(250.0);
});

it('venda não credita conta de outra empresa; a própria recebe o valor', function () {
    vendaPelaApi($this->ids[98], $this->ids[99]['account_id']);
    expect(saldoNoLivro($this->ids[99]['account_id']))->toBe(0.0);
    expect(DB::table('transactions')->where('contact_id', $this->ids[98]['contact_id'])->count())->toBe(0);

    vendaPelaApi($this->ids[98], $this->ids[98]['account_id']);
    expect(saldoNoLivro($this->ids[98]['account_id']))->toBe(120.0);
    expect(somaPagaNaConta($this->ids[98]['account_id']))->toBe(120.0);
});

it('despesa com id de outra empresa é recusada inteira', function (string $campo) {
    $corpo = ['ref_no' => $this->ref, 'final_total' => 110, 'location_id' => $this->ids[98]['location_id']];

    $r = $this->postJson('/connector/api/expense', [$campo => $this->ids[99][$campo]] + $corpo);

    expect(DB::table('transactions')->where('ref_no', $this->ref)->count())->toBe(0);
    $r->assertStatus(400);
})->with(['location_id', 'contact_id', 'expense_for', 'expense_category_id', 'expense_sub_category_id', 'tax_id']);

it('despesa não debita conta de outra empresa', function () {
    $this->postJson('/connector/api/expense', [
        'ref_no' => $this->ref, 'final_total' => 110, 'location_id' => $this->ids[98]['location_id'],
        'payment' => [['amount' => 110, 'method' => 'cash', 'account_id' => $this->ids[99]['account_id']]],
    ]);

    expect(saldoNoLivro($this->ids[99]['account_id']))->toBe(0.0);
    expect(DB::table('transactions')->where('ref_no', $this->ref)->count())->toBe(0);
});

it('despesa com ids próprios grava 110 = 100 + 10 e debita a conta própria; editar não troca de empresa', function () {
    $ids = $this->ids[98];
    $this->postJson('/connector/api/expense', collect($ids)->except('account_id')->all() + [
        'ref_no' => $this->ref, 'final_total' => 110,
        'payment' => [['amount' => 110, 'method' => 'cash', 'account_id' => $ids['account_id']]],
    ])->assertSuccessful();

    $t = DB::table('transactions')->where('ref_no', $this->ref)->first();
    expect([(float) $t->final_total, (float) $t->total_before_tax, (float) $t->tax_amount])->toBe([110.0, 100.0, 10.0]);
    expect(saldoNoLivro($ids['account_id']))->toBe(-110.0);

    foreach (['location_id', 'contact_id', 'expense_for', 'expense_category_id', 'expense_sub_category_id', 'tax_id'] as $campo) {
        $r = $this->putJson('/connector/api/expense/'.$t->id, ['final_total' => 220, $campo => $this->ids[99][$campo]]);
        $depois = DB::table('transactions')->where('id', $t->id)->first();
        expect([$campo, (int) $depois->$campo, (float) $depois->final_total])->toBe([$campo, (int) $t->$campo, 110.0]);
        $r->assertStatus(400);
    }
});

it('caixa não abre em local de outra empresa; no próprio abre', function () {
    $abrir = fn (int $biz) => $this->postJson('/connector/api/cash-register', [
        'location_id' => $this->ids[$biz]['location_id'], 'status' => 'open', 'initial_amount' => 50,
    ]);

    $r = $abrir(99);
    expect(DB::table('cash_registers')->where('location_id', $this->ids[99]['location_id'])->count())->toBe(0);
    $r->assertStatus(404);

    $abrir(98)->assertSuccessful();
    expect(DB::table('cash_registers')->where('location_id', $this->ids[98]['location_id'])->value('business_id'))->toEqual(98);
});
