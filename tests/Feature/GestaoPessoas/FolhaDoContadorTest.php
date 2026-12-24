<?php

declare(strict_types=1);
// @covers-us US-ESS-016

use App\Services\Gestao\CustoDaPessoa;
use App\Services\Gestao\FolhaDoContador;
use App\Services\Gestao\Pessoas;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\GestaoFixture as G;

uses(DatabaseTransactions::class);

/** Resumo do mês para o contador: horas, faltas, férias, comissão e verbas, fechado como foi enviado. */
beforeEach(function () {
    G::relogio('2026-12-03 09:00:00');
    $this->t = $this->seededTenant();
    $this->biz = (int) $this->t->id;
    G::ligar($this->biz, 'folha', 'comissao', 'pessoas');
    $this->setor = G::categoria($this->biz, 'Suporte');
    $this->ana = G::pessoa($this->biz, 'Ana', $this->setor, 3000, '2024-02-01', ['cmmsn_percent' => 10]);
    $this->rh = $this->usuarioComPermissoes(['essentials.view_all_payroll', 'user.view', 'user.update', 'access_all_locations'], $this->t);
    $this->actingAs($this->rh);
    $this->nov = CarbonImmutable::parse('2026-11-01');
});
afterEach(fn () => G::relogio(null));

function folhaDe(object $t, ?int $u = null): ?array
{
    return collect(app(FolhaDoContador::class)->resumo($t->biz, $t->nov)['pessoas'])->firstWhere('user_id', $u ?? $t->ana->id);
}

function folhaVerba(object $t, string $tipo, float $valor, ?string $mes = null, string $como = 'fixed'): void
{
    $id = DB::table('essentials_allowances_and_deductions')->insertGetId(['business_id' => $t->biz, 'description' => 'Verba', 'type' => $tipo, 'amount' => $valor, 'amount_type' => $como, 'applicable_date' => $mes, 'created_at' => now()]);
    DB::table('essentials_user_allowance_and_deductions')->insert(['user_id' => $t->ana->id, 'allowance_deduction_id' => $id]);
}

it('UC-FOLC-01: junta horas, extra, falta, férias, licença, comissão e verbas de cada pessoa', function () {
    G::dia($this->biz, $this->ana->id, '2026-11-03', ['prevista_carga_minutos' => 480, 'realizada_trabalhada_minutos' => 540, 'he_diurna_minutos' => 60]);
    G::dia($this->biz, $this->ana->id, '2026-11-04', ['prevista_carga_minutos' => 480, 'realizada_trabalhada_minutos' => 540, 'he_diurna_minutos' => 60, 'banco_horas_credito_minutos' => 60]);
    G::dia($this->biz, $this->ana->id, '2026-11-05', ['prevista_carga_minutos' => 480, 'realizada_trabalhada_minutos' => 0, 'falta_minutos' => 480]);
    G::licenca($this->biz, $this->ana->id, '2026-11-25', '2026-12-08', true); // 6 dias em novembro
    G::licenca($this->biz, $this->ana->id, '2026-11-10', '2026-11-11');
    G::venda($this->biz, 500, '2026-11-12', $this->ana->id);
    folhaVerba($this, 'allowance', 200);
    folhaVerba($this, 'deduction', 6, null, 'percent');

    $p = folhaDe($this);
    expect(array_intersect_key($p, array_flip(['trabalhado', 'extra', 'banco', 'faltas', 'ferias', 'licencas'])))->toEqual(['trabalhado' => 1080, 'extra' => 60, 'banco' => 60, 'faltas' => 1, 'ferias' => 6, 'licencas' => 2])
        ->and($p['comissao'])->toEqual(50.0)->and($p['proventos'])->toEqual(200.0)->and($p['descontos'])->toEqual(180.0);
});

it('UC-FOLC-02: verba sem data repete todo mês; com data entra só no mês dela', function () {
    folhaVerba($this, 'deduction', 100);
    folhaVerba($this, 'deduction', 40, '2026-10-15');
    expect(folhaDe($this)['descontos'])->toEqual(100.0);
    $this->nov = CarbonImmutable::parse('2026-10-01');
    expect(folhaDe($this)['descontos'])->toEqual(140.0);
});

it('UC-FOLC-03: adiantamento aprovado sai como desconto do mês', function () {
    $s = app(Pessoas::class);
    $id = $s->pedir($this->ana, 'adiantamento', 'Vale', 300, CarbonImmutable::parse('2026-11-20'), null);
    expect(folhaDe($this)['adiantamentos'])->toEqual(0.0);
    $s->decidir($this->rh, $id, true);
    expect(folhaDe($this)['adiantamentos'])->toEqual(300.0);
});

it('UC-FOLC-04: a planilha abre no Excel com os números da tela, e baixar fica anotado', function () {
    G::dia($this->biz, $this->ana->id, '2026-11-03', ['prevista_carga_minutos' => 480, 'realizada_trabalhada_minutos' => 545, 'he_diurna_minutos' => 65]);
    $csv = $this->get('/gestao/folha/csv/resumo?mes=2026-11')->assertOk()->getContent();
    expect($csv)->toStartWith("\u{FEFF}Matrícula;Pessoa")->toContain('Ana Teste;Suporte;2024-02-01;;3000,00;09:05;01:05;')
        ->and(DB::table('gestao_acessos_sensiveis')->where('quem_id', $this->rh->id)->where('o_que', 'folha_planilha')->count())->toBe(1);
    $this->actingAs($this->ana)->get('/gestao/folha/csv/resumo?mes=2026-11')->assertForbidden();
});

it('UC-FOLC-05: arquivo por rubrica usa o código do contador e lista o que ficou sem código', function () {
    folhaVerba($this, 'allowance', 200);
    $this->post('/gestao/folha/rubricas', ['codigos' => ['salario' => '1001', 'proventos' => '']])->assertSessionHasNoErrors();
    $f = app(FolhaDoContador::class);
    $r = $f->porRubrica($this->biz, $f->resumo($this->biz, $this->nov));
    expect($r['csv'])->toContain('Ana Teste;1001;;;3000,00')->not->toContain('200,00')->and($r['sem_codigo'])->toContain('Outros proventos');
});

it('UC-FOLC-06: mês fechado fica como foi enviado, diz quem fechou e aponta quem mudou depois', function () {
    G::dia($this->biz, $this->ana->id, '2026-11-03', ['prevista_carga_minutos' => 480, 'realizada_trabalhada_minutos' => 480]);
    $f = app(FolhaDoContador::class);
    $this->post('/gestao/folha/fechar', ['mes' => '2026-11'])->assertSessionHasNoErrors();
    $this->post('/gestao/folha/fechar', ['mes' => '2026-11'])->assertSessionHasErrors('gestao');
    $this->post('/gestao/folha/fechar', ['mes' => '2026-12'])->assertSessionHasErrors('gestao'); // não terminou
    expect($f->resumo($this->biz, $this->nov)['mudou'])->toBe([]);
    G::dia($this->biz, $this->ana->id, '2026-11-04', ['prevista_carga_minutos' => 480, 'realizada_trabalhada_minutos' => 480]);
    $r = $f->resumo($this->biz, $this->nov);
    expect(collect($r['pessoas'])->firstWhere('user_id', $this->ana->id)['trabalhado'])->toBe(480)->and($r['mudou'])->toBe(['Ana Teste'])->and($r['fechado_por'])->toBe($this->rh->first_name);
});

it('UC-FOLC-07: custo da pessoa soma encargos informados e provisão, e o setor mostra o peso na receita', function () {
    app(CustoDaPessoa::class)->salvarConfig($this->biz, ['encargos_pct' => 10, 'provisao' => true, 'horas_mes' => 220]);
    $c = app(FolhaDoContador::class)->custo($this->biz, 36666.6);
    // 3000 + 13º 250 + férias 333,33 = 3583,33; 10% = 358,33
    $ana = collect($c['pessoas'])->firstWhere('user_id', $this->ana->id);
    expect($ana['total'])->toEqual(3941.66)->and($ana['decimo'])->toEqual(250.0)->and($ana['ferias'])->toEqual(333.33);
    $s = collect($c['setores'])->firstWhere('setor', 'Suporte');
    expect($s['total'])->toEqual(3941.66)->and($s['pct_receita'])->toEqual(10.8);
});

it('UC-FOLC-08: simular contratação e reajuste mostra o efeito sem gravar nada', function () {
    $antes = app(FolhaDoContador::class)->custo($this->biz, null)['total'];
    $s = app(FolhaDoContador::class)->simular($this->biz, 2000, 2, 5, CarbonImmutable::parse('2026-10-01'));
    expect($s['contratar_mes'])->toEqual(4000.0)->and($s['reajuste_mes'])->toEqual(round($antes * 0.05, 2))->and($s['meses'])->toBe(3)
        ->and($s['no_ano'])->toEqual(round((4000 + round($antes * 0.05, 2)) * 3, 2))->and(app(FolhaDoContador::class)->custo($this->biz, null)['total'])->toEqual($antes);
    $this->get('/gestao/folha?mes=2026-11&sim_salario=2000&sim_quantas=1')->assertOk();
});

it('UC-FOLC-09: faltas e licenças somam por setor, com o custo dos dias', function () {
    G::dia($this->biz, $this->ana->id, '2026-11-05', ['prevista_carga_minutos' => 480, 'realizada_trabalhada_minutos' => 0, 'falta_minutos' => 480]);
    G::licenca($this->biz, $this->ana->id, '2026-11-10', '2026-11-11');
    $s = collect(app(FolhaDoContador::class)->ausencias($this->biz, $this->nov, $this->nov->endOfMonth()))->firstWhere('setor', 'Suporte');
    expect($s['faltas'])->toBe(1)->and($s['licencas'])->toBe(2)->and($s['custo'])->toEqual(300.0);
});

it('UC-FOLC-10: quem saiu aparece no mês da saída e some no seguinte', function () {
    DB::table('ponto_colaborador_config')->where('user_id', $this->ana->id)->update(['desligamento' => '2026-11-10']);
    DB::table('users')->where('id', $this->ana->id)->update(['status' => 'terminated']);
    expect(folhaDe($this)['desligamento'])->toBe('2026-11-10');
    $this->nov = CarbonImmutable::parse('2026-12-01');
    expect(folhaDe($this))->toBeNull();
});

it('UC-FOLC-11: a folha final vira uma conta a pagar só, baixa quando é paga e some se a folha é apagada', function () {
    $dono = $this->usuarioComPermissoes(['essentials.view_all_payroll'], $this->t);
    $pessoa = G::pessoa($this->biz, 'Folha', null, 2000);
    $folha = fn () => App\Transaction::create(['business_id' => $this->biz, 'type' => 'payroll', 'status' => 'final', 'payment_status' => 'due', 'expense_for' => $pessoa->id, 'ref_no' => 'PR' . uniqid(), 'transaction_date' => '2026-11-01', 'total_before_tax' => 2000, 'final_total' => 1800, 'created_by' => $dono->id]);
    $titulos = fn ($tx) => DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'folha')->where('origem_id', $tx->id)->whereNull('deleted_at')->get();
    $servico = app(Modules\Financeiro\Services\TituloAutoService::class);

    app(App\Services\Gestao\FuncoesDaGestao::class)->mudar($this->biz, ['folha' => false]);
    $sem = $folha();
    $servico->sincronizarDeTransacao($sem);
    expect($titulos($sem))->toHaveCount(0); // função desligada: Financeiro igual a hoje

    G::ligar($this->biz, 'folha');
    $tx = $folha();
    $servico->sincronizarDeTransacao($tx->fresh());
    $servico->sincronizarDeTransacao($tx->fresh());
    $t = $titulos($tx);
    expect($t)->toHaveCount(1)->and($t[0]->tipo)->toBe('pagar')->and((float) $t[0]->valor_aberto)->toEqual(1800.0);

    App\TransactionPayment::create(['transaction_id' => $tx->id, 'business_id' => $this->biz, 'amount' => 1800, 'method' => 'cash', 'paid_on' => '2026-11-05', 'created_by' => $dono->id]);
    $tx->update(['payment_status' => 'paid']);
    $servico->sincronizarDeTransacao($tx->fresh());
    $t = $titulos($tx);
    expect($t)->toHaveCount(1)->and($t[0]->status)->toBe('quitado')->and((float) $t[0]->valor_aberto)->toEqual(0.0);

    $outra = $folha();
    $servico->sincronizarDeTransacao($outra->fresh());
    $servico->cancelarSeExistir($outra);
    expect($titulos($outra)->where('status', '!=', 'cancelado'))->toHaveCount(0);
});

it('UC-FOLC-12: o resumo traz o saldo do banco de horas de cada pessoa', function () {
    G::ligar($this->biz, 'folha');
    $p = G::pessoa($this->biz, 'Saldo', null, 2000, '2024-01-01');
    $c = DB::table('ponto_colaborador_config')->where('user_id', $p->id)->value('id');
    DB::table('ponto_banco_horas_saldo')->insert(['business_id' => $this->biz, 'colaborador_config_id' => $c, 'saldo_minutos' => -90, 'created_at' => now(), 'updated_at' => now()]);
    $r = app(App\Services\Gestao\FolhaDoContador::class)->resumo($this->biz, Carbon\CarbonImmutable::parse('2026-11-01'));
    expect(collect($r['pessoas'] ?? $r)->firstWhere('user_id', $p->id)['saldo_banco'])->toBe(-90);
});

it('UC-FOLC-13: a provisão de férias e décimo terceiro entra no resultado só de quem trabalhou no mês, com a função ligada', function () {
    $fonte = collect(app()->tagged(App\Contracts\Financeiro\LinhasDoResultado::TAG))->first(fn ($f) => $f instanceof App\Services\Gestao\ProvisaoNoResultado);
    $em = fn (string ...$meses) => array_column($fonte->doPeriodo($this->biz, $meses), 'centavos', 'mes');
    $mes = now()->format('Y-m');
    expect($em($mes))->toBe([]); // sem marcar a provisão

    app(CustoDaPessoa::class)->salvarConfig($this->biz, ['encargos_pct' => 0, 'provisao' => true, 'horas_mes' => 220]);
    $antes = $em($mes)[$mes];
    expect($antes)->toBe((int) round(app(FolhaDoContador::class)->custo($this->biz, null)['provisao'] * 100));
    $novo = G::pessoa($this->biz, 'Nova', null, 1200, now()->startOfMonth()->toDateString()); // 100 + 133,33
    $anterior = now()->startOfMonth()->subMonth()->format('Y-m');
    $seguinte = now()->startOfMonth()->addMonth()->format('Y-m');
    expect($em($mes)[$mes] - $antes)->toBe(23333)->and($em($seguinte))->toBe([]);
    $semNova = $em($anterior)[$anterior] ?? 0;
    DB::table('users')->where('id', $novo->id)->update(['essentials_salary' => 0]);
    expect($em($anterior)[$anterior] ?? 0)->toBe($semNova); // não trabalhava no mês anterior

    app(App\Services\Gestao\FuncoesDaGestao::class)->mudar($this->biz, ['folha' => false]);
    expect($em($mes))->toBe([]);
});
