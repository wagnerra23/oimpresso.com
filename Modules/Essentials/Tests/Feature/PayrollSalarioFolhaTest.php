<?php

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Modules\Essentials\Entities\EssentialsAllowanceAndDeduction;
use Modules\Essentials\Entities\EssentialsUserAllowancesAndDeduction;
use Modules\Essentials\Entities\PayrollGroup;
use Modules\Essentials\Entities\PayrollGroupTransaction;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Lote 0 do Essentials, PR 0.3 — salário e dados bancários da FOLHA
 * (auditoria 2026-12-22, achados A3 e D10).
 *
 * `create` devolvia `essentials_salary`, comissão e verbas de qualquer `employee_ids[]`;
 * `addPayment` e `viewPayrollGroup` devolviam `final_total` e `bank_details` de todos do grupo;
 * `getEditPayrollGroup` os valores e verbas de todos. Só a listagem e o detalhe respeitavam
 * `essentials.view_all_payroll`. Agora:
 *   - `create` sem `view_all_payroll` só para a própria folha;
 *   - `viewPayrollGroup`, `getEditPayrollGroup` e `addPayment` exigem `view_all_payroll`.
 *
 * E o isolamento 98×99 (ADR 0358, nunca biz=4) das quatro tabelas da folha:
 * `essentials_payroll_groups`, `essentials_payroll_group_transactions`,
 * `essentials_allowances_and_deductions`, `essentials_user_allowance_and_deductions` —
 * pelo HTTP (grupo alheio = 404) e pelo escopo dos Models.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    foreach (['transactions', 'essentials_payroll_groups', 'essentials_payroll_group_transactions', 'essentials_allowances_and_deductions', 'essentials_user_allowance_and_deductions'] as $t) {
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

    $this->colaborador = User::factory()->create(['business_id' => $this->tenant->id]);
    $this->alheio = User::factory()->create(['business_id' => $this->adversario->id]);
});

function salarioGrupo(int $bizId, User $colaborador, User $autor, string $data = '2026-01-01'): array
{
    $txId = DB::table('transactions')->insertGetId([
        'business_id' => $bizId, 'type' => 'payroll', 'status' => 'final', 'payment_status' => 'due',
        'transaction_date' => $data.' 00:00:00', 'expense_for' => $colaborador->id,
        'created_by' => $autor->id, 'essentials_duration' => 1, 'essentials_duration_unit' => 'Month',
        'essentials_amount_per_unit_duration' => 0, 'final_total' => 0, 'total_before_tax' => 0,
        'ref_no' => 'P03-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $grupoId = DB::table('essentials_payroll_groups')->insertGetId([
        'business_id' => $bizId, 'name' => 'Grupo P03 '.uniqid(), 'status' => 'final',
        'payment_status' => 'due', 'gross_total' => 0, 'created_by' => $autor->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('essentials_payroll_group_transactions')->insert(['payroll_group_id' => $grupoId, 'transaction_id' => $txId]);

    return ['tx' => $txId, 'grupo' => $grupoId];
}

// ── Salário de outros exige view_all_payroll ────────────────────────────────────

it('create sem view_all_payroll não abre a folha de outro colaborador', function () {
    $user = $this->usuarioComPermissoes(['essentials.create_payroll'], $this->tenant);
    $this->actingAs($user);

    $this->get('/hrm/payroll/create?month_year=01/2026&employee_ids[]='.$this->colaborador->id)->assertForbidden();
});

it('create sem view_all_payroll segue abrindo a própria folha', function () {
    $user = $this->usuarioComPermissoes(['essentials.create_payroll'], $this->tenant);
    // A folha do mês já existe: o create redireciona para a listagem (não precisa montar a tela).
    salarioGrupo($this->tenant->id, $user, $user);
    $this->actingAs($user);

    $this->get('/hrm/payroll/create?month_year=01/2026&employee_ids[]='.$user->id)->assertRedirect();
});

it('create com view_all_payroll abre a folha de outro colaborador', function () {
    $user = $this->usuarioComPermissoes(['essentials.create_payroll', 'essentials.view_all_payroll'], $this->tenant);
    salarioGrupo($this->tenant->id, $this->colaborador, $user);
    $this->actingAs($user);

    $this->get('/hrm/payroll/create?month_year=01/2026&employee_ids[]='.$this->colaborador->id)->assertRedirect();
});

it('telas de grupo com salário e banco de todos exigem view_all_payroll', function (string $rota, string $permissao) {
    $user = $this->usuarioComPermissoes([$permissao], $this->tenant);
    $f = salarioGrupo($this->tenant->id, $this->colaborador, $user);
    $this->actingAs($user);

    $this->get(str_replace('{id}', (string) $f['grupo'], $rota))->assertForbidden();
})->with([
    'ver grupo' => ['/hrm/view/{id}/payroll-group', 'essentials.create_payroll'],
    'editar grupo' => ['/hrm/edit/{id}/payroll-group', 'essentials.update_payroll'],
    'pagar grupo' => ['/hrm/payroll-group/{id}/add-payment', 'essentials.create_payroll'],
]);

// ── Isolamento 98 × 99 ──────────────────────────────────────────────────────────

it('grupo de folha de outra empresa dá 404 mesmo com todas as permissões', function (string $rota) {
    $user = $this->usuarioComPermissoes([
        'essentials.create_payroll', 'essentials.update_payroll', 'essentials.view_all_payroll',
    ], $this->tenant);
    $alheio = salarioGrupo($this->adversario->id, $this->alheio, $this->alheio);
    $this->actingAs($user);

    $this->get(str_replace('{id}', (string) $alheio['grupo'], $rota))->assertNotFound();
})->with([
    'ver grupo' => ['/hrm/view/{id}/payroll-group'],
    'editar grupo' => ['/hrm/edit/{id}/payroll-group'],
    'pagar grupo' => ['/hrm/payroll-group/{id}/add-payment'],
]);

it('os Models da folha não enxergam linhas da outra empresa', function () {
    $nosso = salarioGrupo($this->tenant->id, $this->colaborador, $this->colaborador);
    $alheio = salarioGrupo($this->adversario->id, $this->alheio, $this->alheio);

    $verba = fn (int $biz) => DB::table('essentials_allowances_and_deductions')->insertGetId([
        'business_id' => $biz, 'description' => 'Verba P03 '.$biz, 'type' => 'allowance',
        'amount' => 10, 'amount_type' => 'fixed', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $verbaNossa = $verba($this->tenant->id);
    $verbaAlheia = $verba($this->adversario->id);
    DB::table('essentials_user_allowance_and_deductions')->insert([
        ['user_id' => $this->colaborador->id, 'allowance_deduction_id' => $verbaNossa],
        ['user_id' => $this->alheio->id, 'allowance_deduction_id' => $verbaAlheia],
    ]);

    $this->actingAs($this->usuarioComPermissoes(['essentials.view_all_payroll'], $this->tenant));
    session(['user.business_id' => $this->tenant->id]);

    // essentials_payroll_groups
    expect(PayrollGroup::find($nosso['grupo']))->not->toBeNull()
        ->and(PayrollGroup::find($alheio['grupo']))->toBeNull();
    // essentials_payroll_group_transactions (escopo pelo grupo)
    expect(PayrollGroupTransaction::where('payroll_group_id', $nosso['grupo'])->count())->toBe(1)
        ->and(PayrollGroupTransaction::where('payroll_group_id', $alheio['grupo'])->count())->toBe(0);
    // essentials_allowances_and_deductions
    expect(EssentialsAllowanceAndDeduction::find($verbaNossa))->not->toBeNull()
        ->and(EssentialsAllowanceAndDeduction::find($verbaAlheia))->toBeNull();
    // essentials_user_allowance_and_deductions (escopo pelo usuário)
    expect(EssentialsUserAllowancesAndDeduction::where('allowance_deduction_id', $verbaNossa)->count())->toBe(1)
        ->and(EssentialsUserAllowancesAndDeduction::where('allowance_deduction_id', $verbaAlheia)->count())->toBe(0);
});
