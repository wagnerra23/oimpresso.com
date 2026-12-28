<?php

declare(strict_types=1);
// @covers-us US-ESS-016

use App\Services\Gestao\DadosParaFora;
use App\Services\Gestao\FolhaDoContador;
use App\Services\Gestao\FuncoesDaGestao;
use App\Services\Gestao\LucroPorCliente;
use App\Services\Gestao\PainelDoDono;
use App\Utils\ModuleUtil;
use App\Utils\TransactionUtil;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Essentials\Notifications\LeaveStatusNotification;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Services\FeriasService;
use Modules\Ponto\Services\ReportService;
use Spatie\Permission\Models\Role;
use Tests\Support\GestaoFixture as G;

uses(DatabaseTransactions::class);

/** Provas de gestão e pessoas que valiam pelo código e não tinham teste, e o acesso próprio para planilha e BI. */
beforeEach(function () {
    G::relogio('2026-11-10 09:00:00');
    $this->t = $this->seededTenant();
    $this->biz = (int) $this->t->id;
    $m = Mockery::mock(ModuleUtil::class)->makePartial();
    $m->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    $m->shouldReceive('isModuleInstalled')->andReturn(true);
    $m->shouldReceive('isQuotaAvailable')->andReturn(true);
    $m->shouldReceive('isSubscribed')->andReturn(true);
    app()->instance(ModuleUtil::class, $m);
    $this->json = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
});
afterEach(fn () => G::relogio(null));

function provaEntrar($t, array $permissoes)
{
    $u = $t->usuarioComPermissoes($permissoes, $t->t);
    $t->actingAs($u);

    return $u;
}

function provaFolha(int $biz, int $pessoa, int $autor, float $valor): int
{
    return (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'type' => 'payroll', 'status' => 'final', 'payment_status' => 'due', 'transaction_date' => '2026-11-01 00:00:00', 'expense_for' => $pessoa,
        'created_by' => $autor, 'essentials_duration' => 1, 'essentials_duration_unit' => 'Month', 'essentials_amount_per_unit_duration' => $valor, 'final_total' => $valor, 'total_before_tax' => $valor, 'ref_no' => 'PV-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
}

it('UC-PROV-01: a pessoa nova entra com cargo, setor, contato e data de entrada, e aparece completa na equipe', function () {
    G::ligar($this->biz, 'pessoas');
    provaEntrar($this, ['user.view', 'user.create', 'user.update', 'ponto.access', 'ponto.colaboradores.manage', 'essentials.view_all_payroll']);
    foreach (DB::table('business_locations')->where('business_id', $this->biz)->pluck('id') as $l) {
        \Spatie\Permission\Models\Permission::findOrCreate("location.{$l}", 'web');
    }
    DB::table('system')->updateOrInsert(['key' => 'essentials_version'], ['value' => '1']); // módulo instalado, como na empresa que usa
    $papel = Role::create(['name' => 'Papel' . uniqid() . '#' . $this->biz, 'business_id' => $this->biz, 'guard_name' => 'web']);
    $setor = G::categoria($this->biz, 'Suporte');
    $cargo = G::categoria($this->biz, 'Analista', 'hrm_designation');
    $r = $this->withHeaders($this->json)->postJson('/users', ['surname' => '', 'cmmsn_percent' => '', 'max_sales_discount_percent' => '', 'bank_details' => ['bank_name' => ''], 'essentials_salary' => '', 'essentials_pay_period' => 'month', 'first_name' => 'Nova', 'last_name' => 'Pessoa', 'email' => 'nova' . uniqid() . '@exemplo.test', 'role' => $papel->id, 'is_active' => 'active', 'allow_login' => 0,
        'access_all_locations' => 'access_all_locations', 'location_permissions' => [], 'contact_number' => '4800000000', 'essentials_department_id' => $setor, 'essentials_designation_id' => $cargo]);
    expect($r->json('success'))->toBeTrue((string) $r->getContent());
    $id = (int) $r->json('id');
    $config = Colaborador::where('business_id', $this->biz)->where('user_id', $id)->first() ?: Colaborador::forceCreate(['business_id' => $this->biz, 'user_id' => $id, 'admissao' => '2026-11-01', 'controla_ponto' => true]);
    $this->put("/ponto/colaboradores/{$config->id}", ['matricula' => 'N1', 'admissao' => '2026-11-03', 'controla_ponto' => 1, 'usa_banco_horas' => 0])->assertSessionHasNoErrors();

    $u = DB::table('users')->where('id', $id)->first();
    expect((int) $u->business_id)->toBe($this->biz)->and($u->contact_number)->toBe('4800000000');
    $linha = collect(app(\App\Services\Gestao\Pessoas::class)->lista(auth()->user()))->firstWhere('id', $id);
    expect($linha['setor'])->toBe('Suporte')->and($linha['cargo'])->toBe('Analista')->and(substr((string) $linha['admissao'], 0, 10))->toBe('2026-11-03');
});

it('UC-PROV-02: com a ficha ligada, quem não vê a folha não vê nem muda o salário no cadastro', function () {
    $p = G::pessoa($this->biz, 'Salario', null, 3210);
    provaEntrar($this, ['user.view', 'user.update']);
    $ler = fn () => $this->withHeaders($this->json)->get("/users/{$p->id}/edit")->assertOk();
    expect($ler()->json('usuario.rh.essentials_salary'))->toBe('3210'); // desligada: cadastro como hoje

    G::ligar($this->biz, 'pessoas');
    expect($ler()->json('usuario.rh.essentials_salary'))->toBe('')->and($ler()->json('opcoes.rh.salario_oculto'))->toBeTrue()->and($ler()->getContent())->not->toContain('3210');
    $this->withHeaders($this->json)->putJson("/users/{$p->id}", ['first_name' => 'Salario2', 'essentials_salary' => '1'])->assertOk();
    expect((float) DB::table('users')->where('id', $p->id)->value('essentials_salary'))->toEqual(3210.0)->and(DB::table('users')->where('id', $p->id)->value('first_name'))->toBe('Salario2');
    expect($this->withHeaders($this->json)->get("/users/{$p->id}")->getContent())->not->toContain('3210');
});

it('UC-PROV-03: a tarefa tem prazo, quem recebeu conclui e quem passou vê que foi feita', function () {
    $quem = provaEntrar($this, ['essentials.add_todos', 'essentials.edit_todos', 'essentials.assign_todos']);
    $ana = $this->usuarioComPermissoes(['essentials.edit_todos'], $this->t);
    $this->post('/essentials/todo', ['task' => 'Ligar para o fornecedor', 'date' => '2026-11-10', 'end_date' => '2026-11-12', 'users' => [$ana->id], 'priority' => 'high'])->assertSessionHasNoErrors();
    $t = DB::table('essentials_to_dos')->where('business_id', $this->biz)->where('task', 'Ligar para o fornecedor')->first();
    expect(substr((string) $t->end_date, 0, 10))->toBe('2026-11-12');

    $this->actingAs($ana)->put("/essentials/todo/{$t->id}", ['only_status' => 1, 'status' => 'completed']);
    $this->actingAs($quem)->get('/essentials/todo')->assertOk();
    $visto = \Modules\Essentials\Entities\ToDo::where('business_id', $this->biz)->where('created_by', $quem->id)->find($t->id);
    expect($visto->status)->toBe('completed');
});

it('UC-PROV-04: o espelho em PDF traz as batidas e os totais do mês', function () {
    $p = G::pessoa($this->biz, 'Espelho', null, 0, '2026-01-02');
    $c = Colaborador::where('business_id', $this->biz)->where('user_id', $p->id)->firstOrFail();
    foreach (['08:03' => 'ENTRADA', '17:21' => 'SAIDA'] as $h => $tipo) {
        app(\Modules\Ponto\Services\MarcacaoService::class)->registrar(['business_id' => $this->biz, 'colaborador_config_id' => $c->id, 'momento' => Carbon::parse("2026-11-03 {$h}"), 'origem' => 'REP_P', 'tipo' => $tipo, 'usuario_criador_id' => $p->id]);
    }
    G::dia($this->biz, $p->id, '2026-11-03', ['realizada_trabalhada_minutos' => 497, 'he_diurna_minutos' => 17]);
    $html = '';
    \Illuminate\Support\Facades\View::composer('*', function ($v) use (&$html) {
        if (str_contains($v->getName(), 'espelho-pdf')) {
            $html = $v->getName();
            test()->dados = $v->getData();
        }
    });
    $pdf = app(ReportService::class)->espelhoPdf($c->load(['user', 'escalaAtual']), '2026-11');
    expect(substr($pdf->output(), 0, 5))->toBe('%PDF-');
    $texto = view($html, $this->dados)->render();
    expect($texto)->toContain('Espelho Teste')->toContain('08:03')->toContain('17:21')->toContain('08:17')->toContain('00:17');
});

it('UC-PROV-05: o gestor aprova ou recusa a licença com motivo, e a pessoa recebe a resposta', function () {
    Notification::fake();
    $p = G::pessoa($this->biz, 'Pedinte');
    $sim = G::licenca($this->biz, $p->id, '2026-12-01', '2026-12-02', false, 'pending');
    $nao = G::licenca($this->biz, $p->id, '2026-12-20', '2026-12-21', false, 'pending');
    provaEntrar($this, ['essentials.approve_leave']);
    $this->postJson('/hrm/change-status', ['leave_id' => $sim, 'status' => 'approved', 'status_note' => 'Combinado com a equipe'])->assertOk()->assertJson(['success' => true]);
    $this->postJson('/hrm/change-status', ['leave_id' => $nao, 'status' => 'cancelled', 'status_note' => 'Fechamento do ano'])->assertOk()->assertJson(['success' => true]);
    expect(DB::table('essentials_leaves')->whereIn('id', [$sim, $nao])->orderBy('id')->pluck('status_note', 'status')->all())->toBe(['approved' => 'Combinado com a equipe', 'cancelled' => 'Fechamento do ano']);
    Notification::assertSentTo($p, LeaveStatusNotification::class);
});

it('UC-PROV-06: férias perto de vencer avisam antes do prazo, e não depois de tiradas', function () {
    // Entrou em 20/12/2024: o período fechado em 19/12/2025 vence em 19/12/2026, daqui a 39 dias.
    $p = G::pessoa($this->biz, 'Ferias', null, 0, '2024-12-20');
    $avisos = fn (int $dias) => collect(app(FeriasService::class)->alertas($this->biz, Carbon::parse('2026-11-10'), $dias))->where('matricula', 'T' . $p->id);
    expect($avisos(60))->toHaveCount(1)->and($avisos(60)->first()['periodo']['dias_para_vencer'])->toBe(39)->and($avisos(30))->toHaveCount(0);
    G::licenca($this->biz, $p->id, '2026-10-01', '2026-10-30', true);
    expect($avisos(60))->toHaveCount(0);
});

it('UC-PROV-07: venda cancelada deixa de dar comissão', function () {
    G::ligar($this->biz, 'comissao');
    $p = G::pessoa($this->biz, 'Vende', null, 0, null, ['cmmsn_percent' => 10]);
    G::venda($this->biz, 1000, '2026-11-05', $p->id);
    $cancelada = G::venda($this->biz, 500, '2026-11-06', $p->id, ['contact_id' => G::cliente($this->biz, 'Desistiu')]);
    $total = fn () => collect(app(\App\Services\Gestao\ComissaoDoMes::class)->doMes($this->biz, CarbonImmutable::parse('2026-11-01'))['pessoas'])->firstWhere('user_id', $p->id)['total'];
    expect($total())->toEqual(150.0);
    app(TransactionUtil::class)->deleteSale($this->biz, $cancelada);
    expect($total())->toEqual(100.0);
});

it('UC-PROV-08: a pessoa abre o próprio contracheque e não o do colega', function () {
    $eu = provaEntrar($this, []);
    $colega = G::pessoa($this->biz, 'Colega');
    $meu = provaFolha($this->biz, $eu->id, $eu->id, 2000);
    $dele = provaFolha($this->biz, $colega->id, $eu->id, 7777);
    $this->get("/hrm/payroll/{$meu}")->assertOk();
    $this->get("/hrm/payroll/{$dele}")->assertNotFound();
    $lista = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/hrm/my-payrolls')->assertOk()->getContent();
    expect($lista)->toContain('2000')->not->toContain('7777');
});

it('UC-PROV-09: vendas, lucro e a receber do painel são os mesmos do Lucro e prejuízo e das telas', function () {
    G::ligar($this->biz, 'painel', 'lucro_cliente');
    G::venda($this->biz, 1000, '2026-11-05', null, ['payment_status' => 'due']);
    G::venda($this->biz, 300, '2026-11-06', null, ['sub_type' => 'bonificacao', 'payment_status' => 'due']); // presente não é venda
    $de = CarbonImmutable::parse('2026-11-01');
    $hoje = CarbonImmutable::parse('2026-11-10 09:00:00');
    $tu = app(TransactionUtil::class);
    $relatorio = $tu->getSellTotals($this->biz, '2026-11-01', '2026-11-10');
    $devolvido = (float) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell_return')->where('status', 'final')->whereBetween('transaction_date', [$de, $hoje->endOfDay()])->sum('final_total');
    expect(app(PainelDoDono::class)->vendas($this->biz, $hoje, null)['vendido'])->toEqual(round((float) $relatorio['total_sell_inc_tax'] - $devolvido, 2));
    expect(app(PainelDoDono::class)->dinheiro($this->biz, $hoje, null)['receber'])->toEqual(round((float) DB::table('transactions as t')->where('t.business_id', $this->biz)->where('t.type', 'sell')->where('t.status', 'final')
        ->whereRaw("COALESCE(t.sub_type, '') <> 'bonificacao'")->whereIn('t.payment_status', ['due', 'partial'])
        ->sum(DB::raw('t.final_total - (SELECT COALESCE(SUM(IF(p.is_return = 1, -p.amount, p.amount)), 0) FROM transaction_payments p WHERE p.transaction_id = t.id)')), 2));
    $lucro = app(LucroPorCliente::class)->noPeriodo($this->biz, $de, $hoje);
    expect(round(array_sum(array_column($lucro['clientes'], 'receita')), 2))->toEqual($lucro['receita']);
});

it('UC-PROV-10: pagar a folha toda de uma vez fecha o grupo, soma o total e não mistura a conta de cada um', function () {
    $gestor = provaEntrar($this, ['essentials.create_payroll', 'essentials.update_payroll']);
    Notification::fake();
    $a = G::pessoa($this->biz, 'Paga A');
    $b = G::pessoa($this->biz, 'Paga B');
    $grupo = DB::table('essentials_payroll_groups')->insertGetId(['business_id' => $this->biz, 'name' => 'Folha T', 'status' => 'final', 'payment_status' => 'due', 'gross_total' => 5000, 'created_by' => $gestor->id, 'created_at' => now(), 'updated_at' => now()]);
    $conta = DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Conta T', 'account_number' => uniqid(), 'created_by' => $gestor->id, 'created_at' => now(), 'updated_at' => now()]);
    $tx = [$a->id => provaFolha($this->biz, $a->id, $gestor->id, 3000), $b->id => provaFolha($this->biz, $b->id, $gestor->id, 2000)];
    foreach ($tx as $id) {
        DB::table('essentials_payroll_group_transactions')->insert(['payroll_group_id' => $grupo, 'transaction_id' => $id]);
    }
    $e = DB::table('business')->where('id', $this->biz)->first();
    $quando = now()->format(($e->date_format ?: 'm/d/Y') . ' ' . ((int) $e->time_format === 12 ? 'h:i A' : 'H:i'));
    $linha = fn (int $id, string $v, ?int $c) => ['transaction_id' => $id, 'final_total' => $v, 'method' => 'cash', 'account_id' => $c, 'card_holder_name' => null, 'card_transaction_number' => null, 'card_type' => null, 'card_month' => null, 'card_year' => null, 'cheque_number' => null, 'bank_account_number' => null, 'paid_on' => $quando];
    $this->post('/hrm/post-payment-payroll-group', ['payroll_group_id' => $grupo, 'payments' => [$a->id => $linha($tx[$a->id], '3000', $conta), $b->id => $linha($tx[$b->id], '2000', null)]])->assertRedirect();

    $pagos = DB::table('transaction_payments')->whereIn('transaction_id', $tx)->get()->keyBy('transaction_id');
    expect((float) $pagos->sum('amount'))->toEqual(5000.0)->and(DB::table('essentials_payroll_groups')->where('id', $grupo)->value('payment_status'))->toBe('paid')
        ->and((int) $pagos[$tx[$a->id]]->account_id)->toBe((int) $conta)->and($pagos[$tx[$b->id]]->account_id)->toBeNull();
});

it('UC-PROV-11: com mais de cem pessoas no mês, as telas não fazem uma consulta por pessoa', function () {
    G::ligar($this->biz, 'folha', 'pessoas', 'painel');
    $u = provaEntrar($this, ['essentials.view_all_payroll', 'user.view', 'user.update', 'ponto.access', 'dashboard.data', 'access_all_locations']);
    $medir = function () use ($u) {
        $r = [];
        foreach (['folha' => fn () => app(FolhaDoContador::class)->resumo($this->biz, CarbonImmutable::parse('2026-11-01')), 'pessoas' => fn () => app(\App\Services\Gestao\Pessoas::class)->lista($u),
            'equipe' => fn () => app(PainelDoDono::class)->equipeHoje($u, CarbonImmutable::parse('2026-11-10 09:00:00')), 'espelho' => fn () => $this->get('/ponto/espelho?mes=2026-11')->assertOk(),
            'ferias' => fn () => app(FeriasService::class)->alertas($this->biz, Carbon::parse('2026-11-10'))] as $nome => $abre) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $abre();
            $r[$nome] = count(DB::getQueryLog());
            DB::disableQueryLog();
        }

        return $r;
    };
    $criar = function (int $n) {
        $setor = G::categoria($this->biz, 'Setor ' . uniqid());
        for ($i = 0; $i < $n; $i++) {
            $p = G::pessoa($this->biz, 'Cem' . $i, $setor, 1000, '2025-01-02');
            $c = DB::table('ponto_colaborador_config')->where('user_id', $p->id)->value('id');
            DB::table('ponto_apuracao_dia')->insert(array_map(fn ($d) => ['business_id' => $this->biz, 'colaborador_config_id' => $c, 'data' => sprintf('2026-11-%02d', $d), 'estado' => 'CALCULADO', 'realizada_trabalhada_minutos' => 480, 'created_at' => now(), 'updated_at' => now()], range(1, 9)));
        }
    };
    $criar(5);
    $medir(); // aquece o que fica em memória
    $poucas = $medir();
    $criar(120);
    $ini = microtime(true);
    $muitas = $medir();
    expect(microtime(true) - $ini)->toBeLessThan(10.0);
    foreach ($poucas as $tela => $n) {
        expect($muitas[$tela])->toBeLessThanOrEqual($n + 3, "{$tela}: {$n} consultas com poucas pessoas, {$muitas[$tela]} com 120");
    }
});

it('UC-PROV-12: a planilha ou o BI lê só o que o acesso permite, e para quando é cortado, vence ou a função é desligada', function () {
    provaEntrar($this, ['business_settings.access', 'profit_loss_report.view']);
    $this->post('/gestao/acessos', ['nome' => 'BI', 'conjuntos' => ['vendas'], 'dias' => 30])->assertNotFound(); // desligada
    G::ligar($this->biz, 'dados');
    G::venda($this->biz, 1234, '2026-11-05');
    $this->post('/gestao/acessos', ['nome' => 'BI', 'conjuntos' => ['vendas', 'lucro_por_cliente'], 'dias' => 30])->assertSessionHasNoErrors();
    $chave = session('gestao_chave');
    $acesso = DB::table('gestao_acessos_dados')->where('business_id', $this->biz)->latest('id')->first();
    expect($chave)->toHaveLength(48)->and(json_encode($acesso))->not->toContain($chave);

    auth()->logout();
    $ler = fn (string $c, string $k, string $q = '') => $this->withHeaders(['Authorization' => "Bearer {$k}"])->get("/gestao/dados/{$c}.csv?de=2026-11-01&ate=2026-11-30{$q}");
    $csv = $ler('vendas', $chave)->assertOk()->getContent();
    $vendido = (float) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->where('status', 'final')->whereRaw("COALESCE(sub_type, '') <> 'bonificacao'")->whereDate('transaction_date', '2026-11-05')->sum('final_total');
    expect($csv)->toContain('2026-11-05')->toContain(number_format($vendido, 2, ',', ''));
    $ler('lucro_por_cliente', $chave)->assertOk();
    $ler('metas', $chave)->assertNotFound(); // não faz parte deste acesso
    $ler('vendas', 'chave-errada')->assertNotFound();
    $this->get('/gestao/dados/salarios.csv?chave=' . $chave)->assertNotFound();

    app(FuncoesDaGestao::class)->mudar($this->biz, ['dados' => false]);
    $ler('vendas', $chave)->assertNotFound();
    G::ligar($this->biz, 'dados');
    G::relogio('2026-12-11 09:00:00');
    $ler('vendas', $chave)->assertNotFound(); // venceu
    G::relogio('2026-11-10 09:00:00');
    app(DadosParaFora::class)->cortar(99, (int) $acesso->id); // a vizinha não corta
    $ler('vendas', $chave)->assertOk();
    app(DadosParaFora::class)->cortar($this->biz, (int) $acesso->id);
    $ler('vendas', $chave)->assertNotFound();
});

it('UC-PROV-13: o resumo soma horas, faltas e saldo do banco por setor', function () {
    G::ligar($this->biz, 'folha');
    $setor = G::categoria($this->biz, 'Setor Soma');
    foreach ([60, 90] as $i => $extra) {
        $p = G::pessoa($this->biz, "Soma{$i}", $setor, 1000, '2025-01-02');
        G::dia($this->biz, $p->id, '2026-11-03', ['realizada_trabalhada_minutos' => 480 + $extra, 'he_diurna_minutos' => $extra]);
        DB::table('ponto_banco_horas_saldo')->insert(['business_id' => $this->biz, 'colaborador_config_id' => DB::table('ponto_colaborador_config')->where('user_id', $p->id)->value('id'), 'saldo_minutos' => 30, 'created_at' => now(), 'updated_at' => now()]);
    }
    $r = collect(FolhaDoContador::porSetor(app(FolhaDoContador::class)->resumo($this->biz, CarbonImmutable::parse('2026-11-01'))['pessoas']))->firstWhere('setor', 'Setor Soma');
    expect($r['pessoas'])->toBe(2)->and($r['extra'])->toBe(150)->and($r['saldo_banco'])->toBe(60)->and($r)->not->toHaveKey('salario');
});

it('UC-PROV-14: o limite do primeiro aprovador é salvo por quem configura a empresa', function () {
    G::ligar($this->biz, 'pessoas');
    $s = app(\App\Services\Gestao\Pessoas::class);
    expect($s->limitePrimeiroNivel($this->biz))->toBe(INF);
    provaEntrar($this, ['business_settings.access']);
    $this->post('/gestao/limite', ['limite' => 500])->assertSessionHasNoErrors();
    expect($s->limitePrimeiroNivel($this->biz))->toEqual(500.0);
    $this->post('/gestao/limite', ['limite' => null])->assertSessionHasNoErrors();
    expect($s->limitePrimeiroNivel($this->biz))->toBe(INF);
    provaEntrar($this, []);
    $this->post('/gestao/limite', ['limite' => 1])->assertForbidden();
});
