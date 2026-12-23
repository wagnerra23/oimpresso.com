<?php

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Modules\Essentials\Services\PayrollTotalCalculator;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Lote 0 do Essentials, PR 0.2 — escrita em massa e pagamento da FOLHA
 * (auditoria 2026-12-22, achados A2, A6 e D1).
 *
 * `App\Transaction` só protege `id`. O item `payrolls[]` ia do request direto para
 * `Transaction::create()` (store) e `$payroll_trans->update()` (getUpdatePayrollGroup), então
 * `payrolls[n][business_id]` movia a folha de empresa e `payrolls[n][payment_status]=paid` a
 * dava por paga. No store, `expense_for` também não era conferido contra a empresa. No
 * pagamento, `account_id` vinha cru e `card_number`/`card_security` eram gravados.
 *
 * Tenant 98 (fictício) contra o adversário 99, ADR 0358. Nunca biz=4. Os números são de
 * fixture, sem relação com dado real.
 *
 * Regra mestre de VALOR (dupla prova): o total gravado pelo update é conferido por dois
 * caminhos — (A) o literal escrito à mão a partir do enunciado (1 × 3000, sem verbas = 3000)
 * e (B) o `PayrollTotalCalculator` real sobre o mesmo item. Este PR não mexe no cálculo; o
 * teste prova que a lista explícita de campos não mudou o número gravado.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    foreach (['transactions', 'transaction_payments', 'accounts', 'essentials_payroll_groups', 'essentials_payroll_group_transactions'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}).");
        }
    }
    Notification::fake();

    $this->tenant = $this->seededTenant();
    $this->adversario = $this->seededSupportClientTenant();

    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $mu);

    $this->gestor = $this->usuarioComPermissoes(
        ['essentials.create_payroll', 'essentials.update_payroll'],
        $this->tenant
    );
    $this->colaborador = User::factory()->create(['business_id' => $this->tenant->id]);
    $this->alheio = User::factory()->create(['business_id' => $this->adversario->id]);
    $this->actingAs($this->gestor);
});

/** Contracheque + grupo em rascunho, como o PR 0.1 usa. */
function escritaGrupo(int $bizId, User $colaborador, User $autor, string $grupoStatus = 'draft'): array
{
    $txId = DB::table('transactions')->insertGetId([
        'business_id' => $bizId, 'type' => 'payroll', 'status' => 'final', 'payment_status' => 'due',
        'transaction_date' => '2026-01-01 00:00:00', 'expense_for' => $colaborador->id,
        'created_by' => $autor->id, 'essentials_duration' => 1, 'essentials_duration_unit' => 'Month',
        'essentials_amount_per_unit_duration' => 0, 'final_total' => 0, 'total_before_tax' => 0,
        'ref_no' => 'P02-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $grupoId = DB::table('essentials_payroll_groups')->insertGetId([
        'business_id' => $bizId, 'name' => 'Grupo P02 '.uniqid(), 'status' => $grupoStatus,
        'payment_status' => 'due', 'gross_total' => 0, 'created_by' => $autor->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('essentials_payroll_group_transactions')->insert(['payroll_group_id' => $grupoId, 'transaction_id' => $txId]);

    return ['tx' => $txId, 'grupo' => $grupoId];
}

/** Item de `payrolls[]` como o formulário manda: 1 × 3000, sem verbas. */
function escritaItem(array $extra = []): array
{
    return array_merge([
        'essentials_duration' => '1',
        'essentials_duration_unit' => 'Month',
        'essentials_amount_per_unit_duration' => '3000',
        'allowance_names' => [], 'allowance_amounts' => [], 'allowance_types' => [], 'allowance_percent' => [],
        'deduction_names' => [], 'deduction_amounts' => [], 'deduction_types' => [], 'deduction_percent' => [],
        'final_total' => '3000',
        'staff_note' => 'nota P02',
    ], $extra);
}

function escritaConta(int $bizId, User $autor): int
{
    return DB::table('accounts')->insertGetId([
        'business_id' => $bizId, 'name' => 'Conta P02 '.uniqid(), 'account_number' => 'P02-'.uniqid(),
        'created_by' => $autor->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** `paid_on` no formato da empresa, que é o que o `uf_date` do controller espera. */
function escritaPagoEm(int $bizId): string
{
    $b = DB::table('business')->where('id', $bizId)->first();
    $formato = ($b->date_format ?: 'm/d/Y').' '.((int) $b->time_format === 12 ? 'h:i A' : 'H:i');

    return now()->format($formato);
}

// ── getUpdatePayrollGroup: lista explícita de campos ────────────────────────────

it('editar grupo não grava business_id nem payment_status vindos do request', function () {
    $f = escritaGrupo($this->tenant->id, $this->colaborador, $this->gestor);

    $this->post('/hrm/update-payroll-group', [
        'payroll_group_id' => $f['grupo'], 'payroll_group_name' => 'Grupo P02 editado', 'payroll_group_status' => 'draft',
        'payrolls' => [$this->colaborador->id => escritaItem([
            'transaction_id' => $f['tx'],
            'business_id' => $this->adversario->id,
            'payment_status' => 'paid',
            'expense_for' => $this->alheio->id,
            'type' => 'sell',
        ])],
    ])->assertRedirect();

    $tx = DB::table('transactions')->where('id', $f['tx'])->first();
    expect((int) $tx->business_id)->toBe($this->tenant->id)
        ->and($tx->payment_status)->toBe('due')
        ->and((int) $tx->expense_for)->toBe($this->colaborador->id)
        ->and($tx->type)->toBe('payroll')
        // os campos permitidos continuam gravando
        ->and($tx->staff_note)->toBe('nota P02');
});

it('editar grupo grava o total do servidor (dupla prova: literal à mão e calculador)', function () {
    $f = escritaGrupo($this->tenant->id, $this->colaborador, $this->gestor);
    $item = escritaItem(['transaction_id' => $f['tx']]);

    $this->post('/hrm/update-payroll-group', [
        'payroll_group_id' => $f['grupo'], 'payroll_group_name' => 'Grupo P02 total', 'payroll_group_status' => 'draft',
        'payrolls' => [$this->colaborador->id => $item],
    ])->assertRedirect();

    $gravado = (float) DB::table('transactions')->where('id', $f['tx'])->value('final_total');
    // Caminho A — enunciado: 1 × 3000, sem verbas = 3000.
    expect($gravado)->toBe(3000.0);
    // Caminho B — o calculador real sobre o mesmo item.
    expect($gravado)->toBe((float) app(PayrollTotalCalculator::class)->calcular($item)['total']);
    expect((float) DB::table('essentials_payroll_groups')->where('id', $f['grupo'])->value('gross_total'))->toBe(3000.0);
});

// ── store: colaborador da mesma empresa e lista explícita ───────────────────────

it('criar folha para usuário de outra empresa é recusado e nada é gravado', function () {
    $antes = DB::table('transactions')->where('type', 'payroll')->where('expense_for', $this->alheio->id)->count();

    $this->post('/hrm/payroll', [
        'transaction_date' => '2026-02-01', 'payroll_group_name' => 'Grupo P02 alheio', 'payroll_group_status' => 'draft',
        'payrolls' => [$this->alheio->id => escritaItem(['expense_for' => $this->alheio->id])],
    ])->assertForbidden();

    expect(DB::table('transactions')->where('type', 'payroll')->where('expense_for', $this->alheio->id)->count())->toBe($antes);
});

it('criar folha ignora business_id e payment_status do request', function () {
    $this->post('/hrm/payroll', [
        'transaction_date' => '2026-03-01', 'payroll_group_name' => 'Grupo P02 novo', 'payroll_group_status' => 'draft',
        'payrolls' => [$this->colaborador->id => escritaItem([
            'expense_for' => $this->colaborador->id,
            'business_id' => $this->adversario->id,
            'payment_status' => 'paid',
            'contact_id' => 123456,
        ])],
    ])->assertRedirect();

    $tx = DB::table('transactions')->where('type', 'payroll')->where('expense_for', $this->colaborador->id)
        ->whereDate('transaction_date', '2026-03-01')->first();
    expect($tx)->not->toBeNull()
        ->and((int) $tx->business_id)->toBe($this->tenant->id)
        ->and($tx->payment_status)->toBe('due')
        ->and($tx->contact_id)->toBeNull()
        ->and((float) $tx->final_total)->toBe(3000.0);
});

// ── postAddPayment: conta da mesma empresa e sem cartão cru ─────────────────────

it('pagar com conta de outra empresa é recusado e nenhum pagamento é gravado', function () {
    $f = escritaGrupo($this->tenant->id, $this->colaborador, $this->gestor, 'final');
    $contaAlheia = escritaConta($this->adversario->id, $this->alheio);

    $this->post('/hrm/post-payment-payroll-group', [
        'payroll_group_id' => $f['grupo'],
        'payments' => [$this->colaborador->id => [
            'transaction_id' => $f['tx'], 'final_total' => '3000', 'method' => 'bank_transfer',
            'account_id' => $contaAlheia, 'paid_on' => escritaPagoEm($this->tenant->id),
        ]],
    ])->assertForbidden();

    expect(DB::table('transaction_payments')->where('transaction_id', $f['tx'])->count())->toBe(0);
});

it('pagar não grava número nem código de segurança do cartão', function () {
    $f = escritaGrupo($this->tenant->id, $this->colaborador, $this->gestor, 'final');
    $conta = escritaConta($this->tenant->id, $this->gestor);

    $this->post('/hrm/post-payment-payroll-group', [
        'payroll_group_id' => $f['grupo'],
        'payments' => [$this->colaborador->id => [
            'transaction_id' => $f['tx'], 'final_total' => '3000', 'method' => 'card', 'account_id' => $conta,
            'card_number' => '4111111111111111', 'card_security' => '123', 'card_holder_name' => 'Fixture P02',
            'card_transaction_number' => 'T1', 'card_type' => 'credit', 'card_month' => '01', 'card_year' => '2030',
            'cheque_number' => null, 'bank_account_number' => null,
            'paid_on' => escritaPagoEm($this->tenant->id),
        ]],
    ])->assertRedirect();

    $pagamento = DB::table('transaction_payments')->where('transaction_id', $f['tx'])->first();
    expect($pagamento)->not->toBeNull()
        ->and($pagamento->card_number)->toBeNull()
        ->and($pagamento->card_security)->toBeNull()
        ->and((int) $pagamento->account_id)->toBe($conta)
        ->and((int) $pagamento->business_id)->toBe($this->tenant->id);
});
