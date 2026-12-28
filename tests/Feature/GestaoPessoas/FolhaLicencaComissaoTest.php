<?php

declare(strict_types=1);
// @covers-us US-ESS-016

use App\Services\Sells\RegrasDeComissao;
use App\User;
use App\Utils\ModuleUtil;
use App\Utils\TransactionUtil;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Essentials\Utils\EssentialsUtil;
use Spatie\Permission\Models\Role;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

/**
 * Folha, licença, meta e comissão: uma folha por pessoa e mês, licença contada certa, ninguém aprova
 * o próprio pedido, e as escolhas de comissão da empresa (que nascem desligadas).
 */
beforeEach(function () {
    Notification::fake();
    $this->t = $this->seededTenant();
    $modulos = Mockery::mock(ModuleUtil::class)->makePartial();
    $modulos->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $modulos);
    Role::firstOrCreate(['name' => 'Admin#' . $this->t->id, 'guard_name' => 'web'], ['business_id' => $this->t->id]);
    DB::table('system')->updateOrInsert(['key' => 'essentials_version'], ['value' => '1.0']);

    $this->gestor = $this->usuarioComPermissoes(['essentials.create_payroll', 'essentials.update_payroll', 'essentials.view_all_payroll',
        'essentials.approve_leave', 'essentials.crud_own_leave', 'essentials.crud_all_leave', 'access_all_locations', 'sales_representative.view', 'business_settings.access'], $this->t);
    $this->pessoa = User::factory()->create(['business_id' => $this->t->id, 'cmmsn_percent' => 10]);
    $this->actingAs($this->gestor);
});

function gpessoasFolha(object $t, int $userId): \Illuminate\Testing\TestResponse
{
    return $t->post('/hrm/payroll', ['transaction_date' => '2026-11-01', 'payroll_group_name' => 'Novembro', 'payroll_group_status' => 'final', 'payrolls' => [$userId => [
        'expense_for' => $userId, 'essentials_duration' => '1', 'essentials_duration_unit' => 'Month', 'essentials_amount_per_unit_duration' => '3000',
        'allowance_names' => [], 'allowance_amounts' => [], 'allowance_types' => [], 'allowance_percent' => [],
        'deduction_names' => [], 'deduction_amounts' => [], 'deduction_types' => [], 'deduction_percent' => [], 'final_total' => '3000',
    ]]]);
}

function gpessoasTipo(int $biz, array $extra = []): int
{
    return DB::table('essentials_leave_types')->insertGetId($extra + ['leave_type' => 'Licença', 'business_id' => $biz, 'created_at' => now()]);
}

function gpessoasLicenca(int $biz, int $userId, int $tipo, string $de, string $ate, string $status = 'approved'): int
{
    return DB::table('essentials_leaves')->insertGetId(['essentials_leave_type_id' => $tipo, 'business_id' => $biz, 'user_id' => $userId, 'start_date' => $de, 'end_date' => $ate, 'status' => $status, 'created_at' => now()]);
}

function gpessoasPede(object $t, int $tipo, string $de, string $ate, array $extra = []): \Illuminate\Testing\TestResponse
{
    $f = session('business.date_format') ?: 'm/d/Y';

    return $t->postJson('/hrm/leave', $extra + ['essentials_leave_type_id' => $tipo, 'start_date' => Carbon::parse($de)->format($f), 'end_date' => Carbon::parse($ate)->format($f), 'reason' => 'x']);
}

function gpessoasVenda(int $biz, ?int $vendedor, float $valor, string $quando, array $extra = []): int
{
    return DB::table('transactions')->insertGetId($extra + [
        'business_id' => $biz, 'location_id' => DB::table('business_locations')->where('business_id', $biz)->value('id'), 'type' => 'sell',
        'status' => 'final', 'payment_status' => 'paid', 'transaction_date' => $quando, 'commission_agent' => $vendedor, 'final_total' => $valor,
        'total_before_tax' => $valor, 'created_by' => auth()->id(), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function gpessoasVendaComItem(object $t, float $valor, array $campos): int
{
    $p = EstoqueFixture::singleProduct($t->t->id, false);
    $v = EstoqueFixture::saleWithLine($p, 0, EstoqueFixture::locationId($t->t->id), 1, $valor);
    DB::table('transactions')->where('id', $v['transaction_id'])->update($campos);

    return (int) $v['transaction_id'];
}

function gpessoasConfig(int $biz, array $c): void
{
    DB::table('business')->where('id', $biz)->update(['essentials_settings' => json_encode($c)]);
}

// ---- folha --------------------------------------------------------------------------------------

it('UC-GPES-01: com a regra ligada, gravar a folha do mês duas vezes deixa uma folha só e avisa', function () {
    gpessoasConfig($this->t->id, ['folha_uma_por_mes' => 1]);
    gpessoasFolha($this, $this->pessoa->id);
    $segunda = gpessoasFolha($this, $this->pessoa->id);
    expect(DB::table('transactions')->where('type', 'payroll')->where('expense_for', $this->pessoa->id)->count())->toBe(1);
    $segunda->assertSessionHas('status.success', false);
});

it('UC-GPES-02: com a regra ligada, a folha conta só licença aprovada, e da que atravessa o mês só os dias do mês; desligada, conta como antes', function () {
    $tipo = gpessoasTipo($this->t->id);
    gpessoasLicenca($this->t->id, $this->pessoa->id, $tipo, '2026-11-03', '2026-11-04');
    gpessoasLicenca($this->t->id, $this->pessoa->id, $tipo, '2026-11-10', '2026-11-16', 'cancelled');
    gpessoasLicenca($this->t->id, $this->pessoa->id, $tipo, '2026-11-28', '2026-12-05');
    $dias = fn (string $de, string $ate) => app(EssentialsUtil::class)->getTotalLeavesForGivenDateOfAnEmployee($this->t->id, $this->pessoa->id, $de, $ate);
    // Desligada: todo pedido que cabe inteiro no mês, mesmo cancelado; o que atravessa não conta.
    expect((int) $dias('2026-11-01', '2026-11-30'))->toBe(9)->and((int) $dias('2026-12-01', '2026-12-31'))->toBe(0);
    gpessoasConfig($this->t->id, ['folha_licenca_aprovada' => 1]);
    expect($dias('2026-11-01', '2026-11-30'))->toBe(5)->and($dias('2026-12-01', '2026-12-31'))->toBe(5);
});

it('UC-GPES-03: com a regra ligada, quem saiu há mais de um mês não aparece na folha; quem saiu agora aparece marcado', function () {
    $saiu = fn (string $nome, string $quando) => tap(User::factory()->create(['business_id' => $this->t->id, 'first_name' => $nome, 'status' => 'inactive', 'location_id' => null]),
        fn ($u) => DB::table('users')->where('id', $u->id)->update(['updated_at' => $quando]));
    $saiu('SaiuAntigo', now()->subMonths(4)->toDateTimeString());
    $saiu('SaiuAgora', now()->toDateTimeString());
    $lista = fn () => $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/hrm/location-employees')->json('employees_html');
    expect($lista())->toContain('SaiuAgora')->toContain('SaiuAntigo'); // sem a regra, dá para lançar a folha atrasada de quem saiu
    gpessoasConfig($this->t->id, ['folha_sem_quem_saiu' => 1]);
    expect($lista())->toContain('SaiuAgora')->toContain('(desativado)')->not->toContain('SaiuAntigo');
});

it('UC-GPES-13: sem ligar regra nenhuma, licença e folha continuam como antes, e a tela só avisa', function () {
    $tipo = gpessoasTipo($this->t->id);
    $this->usuarioComPermissoes(['essentials.approve_leave'], $this->t);
    gpessoasPede($this, $tipo, '2026-11-03', '2026-11-06')->assertOk()->assertJson(['success' => true]);
    $r = gpessoasPede($this, $tipo, '2026-11-06', '2026-11-08')->assertOk()->assertJson(['success' => true]);
    expect($r->json('msg'))->toContain('Já existe um pedido');
    $meu = (int) DB::table('essentials_leaves')->where('user_id', $this->gestor->id)->min('id');
    $this->postJson('/hrm/change-status', ['leave_id' => $meu, 'status' => 'approved', 'status_note' => ''])->assertOk();
    gpessoasFolha($this, $this->pessoa->id);
    gpessoasFolha($this, $this->pessoa->id)->assertSessionHas('status.success', true);
    expect(DB::table('essentials_leaves')->where('id', $meu)->value('status'))->toBe('approved')
        ->and(DB::table('transactions')->where('type', 'payroll')->where('expense_for', $this->pessoa->id)->count())->toBe(2);
});

// ---- licença ------------------------------------------------------------------------------------

it('UC-GPES-04: com a regra ligada, ninguém aprova o próprio pedido quando há outra pessoa que aprova', function () {
    gpessoasConfig($this->t->id, ['licenca_por_outra_pessoa' => 1]);
    $tipo = gpessoasTipo($this->t->id);
    $meu = gpessoasLicenca($this->t->id, $this->gestor->id, $tipo, '2026-11-03', '2026-11-04', 'pending');
    $status = fn (int $id) => DB::table('essentials_leaves')->where('id', $id)->value('status');

    $outro = $this->usuarioComPermissoes(['essentials.approve_leave'], $this->t);
    $this->postJson('/hrm/change-status', ['leave_id' => $meu, 'status' => 'approved', 'status_note' => 'ok'])->assertStatus(422);
    expect($status($meu))->toBe('pending');

    $dele = gpessoasLicenca($this->t->id, $outro->id, $tipo, '2026-11-10', '2026-11-11', 'pending');
    $this->postJson('/hrm/change-status', ['leave_id' => $dele, 'status' => 'approved', 'status_note' => 'Bom descanso'])->assertOk();
    expect($status($dele))->toBe('approved')->and(DB::table('essentials_leaves')->where('id', $dele)->value('status_note'))->toBe('Bom descanso');
});

it('UC-GPES-05: com a regra ligada, segundo pedido no mesmo período é recusado com a data do outro', function () {
    gpessoasConfig($this->t->id, ['licenca_sem_sobrepor' => 1]);
    $tipo = gpessoasTipo($this->t->id);
    gpessoasPede($this, $tipo, '2026-11-03', '2026-11-06')->assertOk()->assertJson(['success' => true]);
    $r = gpessoasPede($this, $tipo, '2026-11-06', '2026-11-08')->assertStatus(422);
    expect($r->json('msg'))->toContain('03/11/2026')
        ->and(DB::table('essentials_leaves')->where('user_id', $this->gestor->id)->count())->toBe(1);
    gpessoasPede($this, $tipo, '2026-11-09', '2026-11-10')->assertOk()->assertJson(['success' => true]);
});

it('UC-GPES-06: férias fora da CLT avisam; com a regra ligada, são recusadas', function () {
    $tipo = gpessoasTipo($this->t->id, ['ferias_clt' => 1]);
    // 05/11/2026 é quinta; 06/11 é sexta, a dois dias do domingo.
    $r = gpessoasPede($this, $tipo, '2026-11-06', '2026-11-08')->assertOk();
    expect($r->json('success'))->toBeTrue()->and(implode(' ', $r->json('avisos')))->toContain('mínimo 5 dias')->toContain('antes de domingo');

    gpessoasConfig($this->t->id, ['ferias_regras_clt' => 1]);
    DB::table('essentials_leaves')->where('user_id', $this->gestor->id)->delete();
    gpessoasPede($this, $tipo, '2026-11-06', '2026-11-08')->assertStatus(422);
    DB::table('essentials_holidays')->insert(['name' => 'Feriado', 'business_id' => $this->t->id, 'start_date' => '2026-11-11', 'end_date' => '2026-11-11', 'created_at' => now()]);
    expect(gpessoasPede($this, $tipo, '2026-11-10', '2026-11-24')->assertStatus(422)->json('msg'))->toContain('feriado (11/11)');

    // 14 + 8 + 8 cabe; a quarta parte, não.
    foreach ([['2026-07-06', '2026-07-19'], ['2026-08-03', '2026-08-10'], ['2026-09-07', '2026-09-14']] as [$de, $ate]) {
        gpessoasPede($this, $tipo, $de, $ate)->assertOk()->assertJson(['success' => true, 'avisos' => []]);
    }
    expect(gpessoasPede($this, $tipo, '2026-10-05', '2026-10-09')->assertStatus(422)->json('msg'))->toContain('três partes');
});

it('UC-GPES-07: três partes curtas são recusadas porque nenhuma chega a 14 dias', function () {
    gpessoasConfig($this->t->id, ['ferias_regras_clt' => 1]);
    $tipo = gpessoasTipo($this->t->id, ['ferias_clt' => 1]);
    gpessoasPede($this, $tipo, '2026-07-06', '2026-07-15')->assertOk(); // 10 dias, ainda sobram 20
    expect(gpessoasPede($this, $tipo, '2026-08-03', '2026-08-12')->assertStatus(422)->json('msg'))->toContain('14 dias ou mais');
});

it('UC-GPES-08: limite de pessoas do setor fora ao mesmo tempo, desligado por padrão', function () {
    $setor = DB::table('categories')->insertGetId(['name' => 'Suporte', 'business_id' => $this->t->id, 'category_type' => 'hrm_department', 'parent_id' => 0, 'created_by' => $this->gestor->id, 'created_at' => now()]);
    DB::table('users')->whereIn('id', [$this->gestor->id, $this->pessoa->id])->update(['essentials_department_id' => $setor]);
    $tipo = gpessoasTipo($this->t->id);
    gpessoasLicenca($this->t->id, $this->pessoa->id, $tipo, '2026-11-04', '2026-11-05');

    gpessoasConfig($this->t->id, ['limite_ausentes_setor' => 1]);
    expect(gpessoasPede($this, $tipo, '2026-11-03', '2026-11-04')->assertStatus(422)->json('msg'))->toContain('04/11');
    gpessoasPede($this, $tipo, '2026-11-06', '2026-11-06')->assertOk()->assertJson(['success' => true]);
    gpessoasConfig($this->t->id, []);
    gpessoasPede($this, $tipo, '2026-11-03', '2026-11-04')->assertOk()->assertJson(['success' => true]);
});

it('UC-GPES-09: salvar as configurações de Pessoas não apaga o que outra tela gravou', function () {
    gpessoasConfig($this->t->id, ['chave_de_outra_tela' => 'fica']);
    $this->gestor->assignRole('Admin#' . $this->t->id);
    $this->post('/hrm/settings', ['leave_ref_no_prefix' => 'LV', 'calculate_sales_target_commission_without_tax' => false, 'ferias_regras_clt' => true, 'limite_ausentes_setor' => 2])->assertSessionHasNoErrors();
    $s = json_decode((string) DB::table('business')->where('id', $this->t->id)->value('essentials_settings'), true);
    expect($s['chave_de_outra_tela'])->toBe('fica')->and($s['ferias_regras_clt'])->toBeTrue()->and($s['limite_ausentes_setor'])->toBe(2);
});

// ---- meta e comissão ----------------------------------------------------------------------------

it('UC-GPES-10: a venda do último dia do mês conta para a meta, e a devolução sai, só quando a empresa escolhe', function () {
    $v = gpessoasVenda($this->t->id, $this->pessoa->id, 1000, '2026-11-30 15:00:00');
    gpessoasVenda($this->t->id, null, 400, '2026-11-30 17:00:00', ['type' => 'sell_return', 'return_parent_id' => $v]);
    gpessoasVenda($this->t->id, $this->pessoa->id, 50, '2026-12-01 00:00:00');
    $meta = fn () => (float) app(TransactionUtil::class)->getUserTotalSales($this->t->id, $this->pessoa->id, '2026-11-01', Carbon::parse('2026-11-01')->lastOfMonth())['total_sales'];
    expect($meta())->toBe(0.0); // desligada: a venda feita durante o último dia fica de fora, como antes
    app(RegrasDeComissao::class)->salvar($this->t->id, ['meta_ultimo_dia' => true]);
    expect($meta())->toBe(1000.0);
    app(RegrasDeComissao::class)->salvar($this->t->id, ['meta_ultimo_dia' => true, 'meta_sem_devolucao' => true]);
    expect($meta())->toBe(600.0);
});

it('UC-GPES-11: comissão dividida e desconto geral mudam a base só quando a empresa liga, e as partes somam o total', function () {
    $balcao = User::factory()->create(['business_id' => $this->t->id, 'cmmsn_percent' => 5]);
    gpessoasVendaComItem($this, 1000.0, ['commission_agent' => $this->pessoa->id, 'discount_type' => 'fixed', 'discount_amount' => 200, 'total_before_tax' => 1000, 'final_total' => 800,
        'commission_split' => json_encode(['mecanico_id' => $this->pessoa->id, 'mecanico_pct' => 70, 'balcao_id' => $balcao->id, 'balcao_pct' => 30])]);
    gpessoasVendaComItem($this, 100.0, ['commission_agent' => $this->pessoa->id, 'discount_type' => 'percentage', 'discount_amount' => 10, 'total_before_tax' => 100, 'final_total' => 90]);
    $h = now()->toDateString();
    $base = fn (int $u, ?array $r = null) => round((float) app(TransactionUtil::class)->getTotalSellCommission($this->t->id, $h, $h, null, $u, $r)['total_sales_with_commission'], 2);

    // Sem ligar nada, igual a antes: tudo para o vendedor da venda, com o desconto dentro.
    expect([$base($this->pessoa->id), $base($balcao->id)])->toBe([1100.0, 0.0]);
    app(RegrasDeComissao::class)->salvar($this->t->id, ['divide' => true]);
    expect([$base($this->pessoa->id), $base($balcao->id)])->toBe([800.0, 300.0]);
    app(RegrasDeComissao::class)->salvar($this->t->id, ['divide' => true, 'sem_desconto' => true]);
    expect([$base($this->pessoa->id), $base($balcao->id)])->toBe([650.0, 240.0]);
});

it('UC-GPES-12: a tela simula a regra antes de ligar, e só quem configura a empresa pode gravar', function () {
    gpessoasVendaComItem($this, 1000.0, ['commission_agent' => $this->pessoa->id, 'discount_type' => 'fixed', 'discount_amount' => 200, 'total_before_tax' => 1000, 'final_total' => 800]);
    $h = now()->toDateString();
    $ver = fn (array $q = []) => (float) $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->get('/reports/sales-representative-total-commission?' . http_build_query($q + ['start_date' => $h, 'end_date' => $h, 'commission_agent' => $this->pessoa->id]))->json('total_commission');
    expect($ver())->toBe(100.0)->and($ver(['simular' => 'sem_desconto']))->toBe(80.0)->and($ver())->toBe(100.0);

    $regras = ['sem_desconto' => true, 'divide' => false, 'meta_sem_devolucao' => false, 'meta_ultimo_dia' => false];
    $this->post('/reports/sales-representative-regras', $regras)->assertSessionHasNoErrors();
    expect($ver())->toBe(80.0);
    $vizinha = $this->seededSupportClientTenant();
    expect(app(RegrasDeComissao::class)->daEmpresa((int) $vizinha->id)['sem_desconto'])->toBeFalse();

    $this->actingAs($this->usuarioComPermissoes(['sales_representative.view'], $this->t));
    $this->post('/reports/sales-representative-regras', ['sem_desconto' => false] + $regras)->assertForbidden();
});
