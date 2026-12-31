<?php

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Lote 0 do Essentials, PR 0.1 — a permissão da FOLHA (auditoria 2026-12-22, achado A1).
 *
 * O guard era `if (! (superadmin || assinante) && ! can(X)) abort(403)`. Numa empresa
 * assinante o primeiro termo é falso e o `&&` nunca chega a olhar a permissão: qualquer
 * usuário criava, gravava, editava e apagava folha. `getEditPayrollGroup` e
 * `getUpdatePayrollGroup` tinham a permissão DENTRO do OU (mesmo efeito), e os quatro
 * métodos de grupo (`payrollGroupDatatable`, `viewPayrollGroup`, `addPayment`,
 * `postAddPayment`) nem pediam permissão de folha.
 *
 * Contrato provado aqui, método a método: com o pacote `essentials_module` ativo,
 *   - usuário SEM a permissão da ação → 403 (e a escrita não acontece);
 *   - usuário COM a permissão → passa do guard (não é 403).
 * E sem o pacote, nem a permissão abre a porta (o E vale dos dois lados).
 *
 * Permissão por ação: criar e pagar = create_payroll · editar = update_payroll ·
 * apagar = delete_payroll · ver grupos (trazem o total de todos) = view_all_payroll.
 *
 * Tenant 98 (fictício), ADR 0358. Nunca biz=4. O pacote é simulado no ModuleUtil
 * (mesmo padrão do AppTarefaNovaApiContratoTest), porque o seed do CI não dá assinatura
 * ao 98 — e é justamente com a assinatura ativa que o guard antigo falhava.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    foreach (['transactions', 'essentials_payroll_groups', 'essentials_payroll_group_transactions'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}).");
        }
    }
    Notification::fake();

    $this->tenant = $this->seededTenant();
    folhaPacote(true);

    $this->colaborador = User::factory()->create(['business_id' => $this->tenant->id]);
});

function folhaPacote(bool $ativo): void
{
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn($ativo);
    app()->instance(ModuleUtil::class, $mu);
}

/** Grupo de folha em rascunho com um contracheque do colaborador, no tenant dado. */
function folhaGrupo(int $bizId, User $colaborador, User $autor): array
{
    $txId = DB::table('transactions')->insertGetId([
        'business_id' => $bizId,
        'type' => 'payroll',
        'status' => 'final',
        'payment_status' => 'due',
        'transaction_date' => '2026-01-01 00:00:00',
        'expense_for' => $colaborador->id,
        'created_by' => $autor->id,
        'essentials_duration' => 1,
        'essentials_duration_unit' => 'Month',
        'essentials_amount_per_unit_duration' => 0,
        'final_total' => 0,
        'total_before_tax' => 0,
        // O mesmo JSON que o store grava (getAllowanceAndDeductionJson), com as listas vazias.
        // Sem ele a tela de edição lê allowance_names de um array vazio e dá 500.
        'essentials_allowances' => json_encode(['allowance_names' => [], 'allowance_amounts' => [], 'allowance_types' => [], 'allowance_percents' => []]),
        'essentials_deductions' => json_encode(['deduction_names' => [], 'deduction_amounts' => [], 'deduction_types' => [], 'deduction_percents' => []]),
        'ref_no' => 'P01-'.uniqid(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $grupoId = DB::table('essentials_payroll_groups')->insertGetId([
        'business_id' => $bizId,
        'name' => 'Grupo P01 '.uniqid(),
        'status' => 'draft',
        'payment_status' => 'due',
        'gross_total' => 0,
        'created_by' => $autor->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('essentials_payroll_group_transactions')->insert([
        'payroll_group_id' => $grupoId,
        'transaction_id' => $txId,
    ]);

    return ['tx' => $txId, 'grupo' => $grupoId];
}

/**
 * Cada ação da folha: [permissão(ões) exigida(s), função que faz a requisição].
 * Desde o PR 0.3, ver salário de outros (create, edição de grupo, pagamento) também pede
 * `view_all_payroll`.
 *
 * @return array<string, array{0:string|list<string>,1:Closure}>
 */
function folhaAcoes(): array
{
    return [
        'create' => [['essentials.create_payroll', 'essentials.view_all_payroll'], fn ($t, $f) => $t->get('/hrm/payroll/create?month_year=01/2026&employee_ids[]='.$t->colaborador->id)],
        'store' => ['essentials.create_payroll', fn ($t, $f) => $t->post('/hrm/payroll', ['transaction_date' => '2026-01-01', 'payrolls' => []])],
        'edit' => ['essentials.update_payroll', fn ($t, $f) => $t->get('/hrm/payroll/'.$f['tx'].'/edit')],
        'update' => ['essentials.update_payroll', fn ($t, $f) => $t->put('/hrm/payroll/'.$f['tx'], [])],
        'destroy' => ['essentials.delete_payroll', fn ($t, $f) => $t->deleteJson('/hrm/payroll/'.$f['grupo'], [], ['X-Requested-With' => 'XMLHttpRequest'])],
        'payrollGroupDatatable' => ['essentials.view_all_payroll', fn ($t, $f) => $t->getJson('/hrm/payroll-group-datatable', ['X-Requested-With' => 'XMLHttpRequest'])],
        'viewPayrollGroup' => ['essentials.view_all_payroll', fn ($t, $f) => $t->get('/hrm/view/'.$f['grupo'].'/payroll-group')],
        'getEditPayrollGroup' => [['essentials.update_payroll', 'essentials.view_all_payroll'], fn ($t, $f) => $t->get('/hrm/edit/'.$f['grupo'].'/payroll-group')],
        'getUpdatePayrollGroup' => ['essentials.update_payroll', fn ($t, $f) => $t->post('/hrm/update-payroll-group', [
            'payroll_group_id' => $f['grupo'], 'payroll_group_name' => 'Grupo P01 editado', 'payroll_group_status' => 'draft', 'payrolls' => [],
        ])],
        'addPayment' => [['essentials.create_payroll', 'essentials.view_all_payroll'], fn ($t, $f) => $t->get('/hrm/payroll-group/'.$f['grupo'].'/add-payment')],
        'postAddPayment' => ['essentials.create_payroll', fn ($t, $f) => $t->post('/hrm/post-payment-payroll-group', ['payroll_group_id' => $f['grupo'], 'payments' => []])],
    ];
}

dataset('acoes_da_folha', array_map(fn ($k) => [$k], array_keys(folhaAcoes())));

it('sem a permissão da ação, a empresa assinante recebe 403', function (string $acao) {
    [, $requisicao] = folhaAcoes()[$acao];
    // Usuário com OUTRA permissão de folha: prova que o guard olha a permissão CERTA,
    // não "qualquer permissão de folha".
    $outra = $acao === 'payrollGroupDatatable' || $acao === 'viewPayrollGroup' ? 'essentials.delete_payroll' : 'essentials.view_all_payroll';
    $user = $this->usuarioComPermissoes([$outra], $this->tenant);
    $fixture = folhaGrupo($this->tenant->id, $this->colaborador, $user);

    $this->actingAs($user);
    $resp = $requisicao($this, $fixture);

    $resp->assertForbidden();
})->with('acoes_da_folha');

it('com a permissão da ação, passa do guard', function (string $acao) {
    [$permissao, $requisicao] = folhaAcoes()[$acao];
    $user = $this->usuarioComPermissoes((array) $permissao, $this->tenant);
    $fixture = folhaGrupo($this->tenant->id, $this->colaborador, $user);

    $this->actingAs($user);
    $resp = $requisicao($this, $fixture);

    expect($resp->getStatusCode())->not->toBe(403)
        ->and($resp->getStatusCode())->toBeLessThan(500);
})->with('acoes_da_folha');

it('sem o pacote essentials_module, nem a permissão abre a folha', function (string $acao) {
    [$permissao, $requisicao] = folhaAcoes()[$acao];
    folhaPacote(false);
    $user = $this->usuarioComPermissoes((array) $permissao, $this->tenant);
    $fixture = folhaGrupo($this->tenant->id, $this->colaborador, $user);

    $this->actingAs($user);
    $requisicao($this, $fixture)->assertForbidden();
})->with('acoes_da_folha');

it('apagar sem delete_payroll não apaga o grupo nem o contracheque', function () {
    $user = $this->usuarioComPermissoes(['essentials.create_payroll', 'essentials.update_payroll'], $this->tenant);
    $fixture = folhaGrupo($this->tenant->id, $this->colaborador, $user);

    $this->actingAs($user);
    $this->deleteJson('/hrm/payroll/'.$fixture['grupo'], [], ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();

    expect(DB::table('essentials_payroll_groups')->where('id', $fixture['grupo'])->exists())->toBeTrue()
        ->and(DB::table('transactions')->where('id', $fixture['tx'])->exists())->toBeTrue();
});

it('apagar com delete_payroll apaga o grupo em rascunho', function () {
    $user = $this->usuarioComPermissoes(['essentials.delete_payroll'], $this->tenant);
    $fixture = folhaGrupo($this->tenant->id, $this->colaborador, $user);

    $this->actingAs($user);
    $resp = $this->deleteJson('/hrm/payroll/'.$fixture['grupo'], [], ['X-Requested-With' => 'XMLHttpRequest']);

    $resp->assertOk();
    expect($resp->json('success'))->toBeTrue()
        ->and(DB::table('essentials_payroll_groups')->where('id', $fixture['grupo'])->exists())->toBeFalse();
});

it('UC-S19 · pagar a folha não oferece a forma livre 3 que a empresa não nomeou; com nome, sim', function () {
    $user = $this->usuarioComPermissoes(['essentials.create_payroll', 'essentials.view_all_payroll'], $this->tenant);
    $fixture = folhaGrupo($this->tenant->id, $this->colaborador, $user);
    $this->actingAs($user);
    foreach ([[null, false], [['custom_pay_3' => 'Permuta'], true]] as [$nomes, $oferece]) {
        DB::table('business')->where('id', $this->tenant->id)->update(['custom_labels' => $nomes === null ? null : json_encode(['payments' => $nomes])]);
        $html = (string) $this->get('/hrm/payroll-group/'.$fixture['grupo'].'/add-payment')->assertOk()->getContent();
        expect($html)->toContain('value="custom_pay_4"')->and(str_contains($html, 'value="custom_pay_3"'))->toBe($oferece);
    }
});
