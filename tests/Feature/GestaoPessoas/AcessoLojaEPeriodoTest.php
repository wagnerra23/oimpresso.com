<?php

declare(strict_types=1);
// @covers-us US-ESS-016

use App\Services\Gestao\DadosParaFora;
use App\Services\Gestao\Equipe;
use App\Services\Gestao\LucroPorCliente;
use App\Services\Gestao\Metas;
use App\Services\Gestao\PainelDoDono;
use App\Services\Gestao\Pessoas;
use App\Utils\ModuleUtil;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\EstoqueFixture;
use Tests\Support\GestaoFixture as G;

uses(DatabaseTransactions::class);

/** Quem vê salário e custo da hora, de que loja, em que período, e o que cada gestor decide na tela dele. */
beforeEach(function () {
    Notification::fake();
    G::relogio('2026-11-10 09:00:00');
    $this->t = $this->seededTenant();
    $this->biz = (int) $this->t->id;
    $m = Mockery::mock(ModuleUtil::class)->makePartial();
    $m->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    $m->shouldReceive('isModuleInstalled')->andReturn(true);
    app()->instance(ModuleUtil::class, $m);
    G::ligar($this->biz, 'painel', 'pessoas', 'metas', 'lucro_cliente', 'dados');
    $this->setor = G::categoria($this->biz, 'Suporte');
    $this->gestor = G::pessoa($this->biz, 'Gil', $this->setor, 0, '2021-01-10');
    $this->ana = G::pessoa($this->biz, 'Ana', $this->setor, 2200, '2024-02-01');
    G::responsavel($this->biz, $this->setor, $this->gestor->id);
    $this->rh = $this->usuarioComPermissoes(['user.view', 'user.update', 'essentials.view_all_payroll', 'essentials.access_sales_target', 'access_all_locations'], $this->t);
    $this->hoje = CarbonImmutable::parse('2026-11-10 09:00:00');
    $this->nov = [CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30')];
    $this->painel = app(PainelDoDono::class);
    $this->json = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
});
afterEach(fn () => G::relogio(null));

function alpOutraLoja(int $biz): int
{
    $l = (array) DB::table('business_locations')->where('id', EstoqueFixture::locationId($biz))->first();
    unset($l['id']);

    return (int) DB::table('business_locations')->insertGetId(['name' => 'Loja dois', 'location_id' => 'T' . uniqid()] + $l);
}

function alpOficina(int $biz, array $campos): int
{
    $v = DB::table('vehicles')->insertGetId(['business_id' => $biz, 'plate' => 'T' . random_int(100000, 999999), 'created_at' => now()]);

    return (int) DB::table('service_orders')->insertGetId($campos + ['business_id' => $biz, 'vehicle_id' => $v, 'status' => 'em_servico', 'created_at' => now(), 'updated_at' => now()]);
}

function alpBatida(int $biz, int $user, string $quando, string $tipo): void
{
    $c = DB::table('ponto_colaborador_config')->where('user_id', $user)->value('id');
    DB::table('ponto_marcacoes')->insert(['id' => (string) Str::uuid(), 'business_id' => $biz, 'colaborador_config_id' => $c, 'momento' => $quando, 'origem' => 'REP_P', 'tipo' => $tipo, 'nsr' => random_int(1, 999999999), 'hash' => hash('sha256', uniqid()), 'usuario_criador_id' => $user, 'created_at' => now()]);
}

function alpAjuste(int $biz, int $user): string
{
    $id = (string) Str::uuid();
    DB::table('ponto_intercorrencias')->insert(['id' => $id, 'business_id' => $biz, 'colaborador_config_id' => DB::table('ponto_colaborador_config')->where('user_id', $user)->value('id'), 'codigo' => 'T' . substr($id, 0, 8),
        'tipo' => 'CONSULTA_MEDICA', 'data' => '2026-11-09', 'intervalo_inicio' => '08:00', 'intervalo_fim' => '10:00', 'justificativa' => 'x', 'estado' => 'PENDENTE', 'solicitante_id' => $user, 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

// ---- salário e acesso ---------------------------------------------------------------------------

it('UC-PES-21: a cópia dos dados que o cadastro baixa não leva salário para quem não vê a folha', function () {
    app(Pessoas::class)->mudarCargo($this->rh, $this->ana->id, $this->hoje, null, 3777.0, 'x');
    $cadastro = $this->usuarioComPermissoes(['user.view', 'user.update'], $this->t);
    $semFolha = $this->actingAs($cadastro)->get("/gestao/pessoas/{$this->ana->id}/dados")->assertOk()->getContent();
    expect($semFolha)->not->toContain('3777')->not->toContain('2200')->not->toContain('essentials_salary')
        ->and($this->actingAs($this->rh)->get("/gestao/pessoas/{$this->ana->id}/dados")->assertOk()->getContent())->toContain('3777')
        ->and($this->actingAs($this->ana)->get("/gestao/pessoas/{$this->ana->id}/dados")->assertOk()->getContent())->toContain('3777');
});

it('UC-PES-22: abrir e mudar o salário no cadastro fica anotado, com o antes e o depois', function () {
    DB::table('system')->updateOrInsert(['key' => 'essentials_version'], ['value' => '1']); // módulo instalado, como na empresa que usa
    $this->actingAs($this->rh)->withHeaders($this->json);
    $this->get("/users/{$this->ana->id}/edit")->assertOk();
    $this->putJson("/users/{$this->ana->id}", ['first_name' => 'Ana', 'essentials_salary' => '9000'])->assertOk();
    $this->putJson("/users/{$this->ana->id}", ['first_name' => 'Ana', 'essentials_salary' => '9000'])->assertOk(); // sem mudar, sem registro
    expect(DB::table('gestao_acessos_sensiveis')->where('de_quem_id', $this->ana->id)->where('quem_id', $this->rh->id)->pluck('o_que')->all())->toBe(['salario', 'mudou_salario']);
    $r = app(Pessoas::class)->registros($this->rh, $this->ana->id, 'cargo');
    expect($r)->toHaveCount(1)->and($r[0]->dados['salario_antes'])->toEqual(2200)->and($r[0]->dados['salario'])->toEqual(9000);
});

it('UC-PES-23: quem é desativado ou desligado com a tela aberta perde o acesso no próximo clique', function (string $situacao) {
    $this->actingAs($this->gestor)->get('/gestao/pessoas')->assertOk();
    DB::table('users')->where('id', $this->gestor->id)->update(['status' => $situacao]);
    auth()->setUser($this->gestor->fresh());
    $this->get('/gestao/pessoas')->assertRedirect();
    $this->assertGuest();
})->with(['inactive', 'terminated']);

// ---- substituto e pedidos da equipe -------------------------------------------------------------

it('UC-PES-24: o substituto que começa depois do pedido vê e decide; com o responsável desligado, decide o RH', function () {
    $sub = G::pessoa($this->biz, 'Sueli', null, 0, '2024-02-01');
    DB::table('gestao_setor_responsaveis')->where('setor_id', $this->setor)->update(['substituto_id' => $sub->id, 'substituto_de' => '2026-11-12', 'substituto_ate' => '2026-11-20']);
    $p = app(Pessoas::class);
    $id = $p->pedir($this->ana, 'adiantamento', 'Farmácia', 100, $this->hoje, null);
    expect($p->esperando($this->gestor)->pluck('id'))->toContain($id)->and($p->esperando($sub)->pluck('id'))->not->toContain($id);
    G::relogio('2026-11-13 09:00:00');
    expect($p->esperando($sub)->pluck('id'))->toContain($id)->and($p->esperando($this->gestor)->pluck('id'))->not->toContain($id)
        ->and(collect($this->painel->espera($sub, CarbonImmutable::now()))->pluck('o_que'))->toContain('Reembolsos e adiantamentos');

    G::relogio('2026-11-25 09:00:00');
    DB::table('users')->where('id', $this->gestor->id)->update(['status' => 'terminated']);
    expect(app(Equipe::class)->aprovadores($this->biz, $this->ana->id))->toBe([])->and($p->esperando($this->rh)->pluck('id'))->toContain($id);
    $this->actingAs($this->rh)->post("/gestao/pessoas/pedidos/{$id}", ['aprova' => true])->assertSessionHasNoErrors();
    expect(DB::table('gestao_pessoa_registros')->where('id', $id)->value('situacao'))->toBe('aceito');
});

it('UC-PES-25: o responsável do setor decide licença e ajuste de ponto da equipe na tela dele, e só da equipe', function () {
    $fora = G::pessoa($this->biz, 'Beto', null, 0, '2024-02-01');
    $licenca = G::licenca($this->biz, $this->ana->id, '2026-12-01', '2026-12-02', false, 'pending');
    $recusada = G::licenca($this->biz, $this->ana->id, '2026-12-07', '2026-12-08', false, 'pending');
    $deFora = G::licenca($this->biz, $fora->id, '2026-12-01', '2026-12-02', false, 'pending');
    $ajuste = alpAjuste($this->biz, $this->ana->id);
    $espera = collect($this->painel->espera($this->gestor, $this->hoje))->keyBy('o_que');
    expect($espera['Pedidos de férias e licença']['onde'])->toBe('/gestao/pessoas?aba=pedidos');

    $this->actingAs($this->gestor);
    $daEquipe = collect($this->get('/gestao/pessoas?aba=pedidos')->assertOk()->viewData('page')['props']['da_equipe']);
    expect($daEquipe->pluck('id')->all())->toEqualCanonicalizing([(string) $licenca, (string) $recusada, $ajuste]);
    $this->post("/gestao/pessoas/equipe/licenca/{$licenca}", ['aprova' => true])->assertSessionHasNoErrors();
    $this->post("/gestao/pessoas/equipe/licenca/{$recusada}", ['aprova' => false])->assertSessionHasErrors('motivo');
    $this->post("/gestao/pessoas/equipe/licenca/{$recusada}", ['aprova' => false, 'motivo' => 'Semana cheia'])->assertSessionHasNoErrors();
    $this->post("/gestao/pessoas/equipe/ponto/{$ajuste}", ['aprova' => true])->assertSessionHasNoErrors();
    $this->post("/gestao/pessoas/equipe/licenca/{$deFora}", ['aprova' => true])->assertNotFound();
    $s = fn (int $id) => DB::table('essentials_leaves')->where('id', $id)->value('status');
    expect([$s($licenca), $s($recusada), $s($deFora)])->toBe(['approved', 'cancelled', 'pending'])->and(DB::table('ponto_intercorrencias')->where('id', $ajuste)->value('estado'))->not->toBe('PENDENTE');
});

// ---- custo da hora, loja e horas ----------------------------------------------------------------

it('UC-LCLI-10: quem vê o lucro e não vê a folha não recebe o custo da hora, na tela, na planilha nem na conversa', function () {
    $c = G::cliente($this->biz, 'Cliente Hora');
    G::venda($this->biz, 100, '2026-11-05', null, ['contact_id' => $c]);
    $this->actingAs($this->ana)->post('/gestao/lucro-por-cliente/horas', ['contact_id' => $c, 'data' => '2026-11-09', 'minutos' => 60])->assertSessionHasNoErrors();
    $lucro = $this->usuarioComPermissoes(['profit_loss_report.view', 'access_all_locations'], $this->t);
    $linha = fn ($u) => collect($this->actingAs($u)->get('/gestao/lucro-por-cliente?de=2026-11-01&ate=2026-11-10')->assertOk()->viewData('page')['props']['resultado']['clientes'])->firstWhere('id', $c);
    $dono = $this->usuarioComPermissoes(['profit_loss_report.view', 'essentials.view_all_payroll', 'access_all_locations'], $this->t);
    expect($linha($dono)['custo_horas'])->toBeGreaterThan(0);
    $sem = $linha($lucro);
    expect((float) $sem['custo_horas'])->toBe(0.0)->and($sem['minutos'])->toBe(60)->and($sem['lucro'])->toEqual($sem['receita'] - $sem['custo_vendido']);
    $conversa = fn ($u) => (new Modules\Jana\Ai\Tools\Gestao\GestaoNaConversaTool($this->biz, $u->id))->ver('lucro', null)['lucro'];
    expect($conversa($lucro) - $conversa($dono))->toBeGreaterThan(0)->and($conversa($lucro))->toEqual(app(LucroPorCliente::class)->noPeriodo($this->biz, $this->nov[0], $this->hoje, null, null, false)['lucro']);
});

it('UC-LCLI-11: lucro por cliente mostra só as vendas das lojas que a pessoa pode ver', function () {
    $dois = alpOutraLoja($this->biz);
    $c = G::cliente($this->biz, 'Cliente Loja');
    G::venda($this->biz, 100, '2026-11-05', null, ['contact_id' => $c]);
    G::venda($this->biz, 700, '2026-11-05', null, ['contact_id' => $c, 'location_id' => $dois]);
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => "location.{$dois}", 'guard_name' => 'web']);
    $u = $this->usuarioComPermissoes(['profit_loss_report.view'], $this->t);
    $u->givePermissionTo("location.{$dois}");
    $p = $this->actingAs($u)->get('/gestao/lucro-por-cliente?de=2026-11-01&ate=2026-11-30')->assertOk()->viewData('page')['props'];
    expect(collect($p['resultado']['clientes'])->firstWhere('id', $c)['receita'])->toEqual(700.0)->and($p['resultado']['so_vendas'])->toBeTrue();
    $csv = $this->get('/gestao/lucro-por-cliente/csv?de=2026-11-01&ate=2026-11-30')->assertOk();
    expect($csv->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $csv->streamedContent() : $csv->getContent())->toContain('700,00')->not->toContain('800,00');
});

it('UC-LCLI-12: cada um lança e apaga as próprias horas, o responsável vê as da equipe e o RH as de todos', function () {
    $c = G::cliente($this->biz, 'Cliente Tempo');
    $beto = G::pessoa($this->biz, 'Beto');
    foreach ([[$this->ana, 60], [$beto, 30]] as [$quem, $min]) {
        $this->actingAs($quem)->post('/gestao/lucro-por-cliente/horas', ['contact_id' => $c, 'data' => '2026-11-09', 'minutos' => $min])->assertSessionHasNoErrors();
    }
    $ve = fn ($u) => $this->actingAs($u)->get('/gestao/horas?de=2026-11-01&ate=2026-11-30')->assertOk()->viewData('page')['props'];
    expect(array_column($ve($this->ana)['linhas'], 'minutos', 'user_id'))->toBe([$this->ana->id => 60])
        ->and(array_column($ve($this->gestor)['linhas'], 'minutos', 'user_id'))->toBe([$this->ana->id => 60])
        ->and(array_column($ve($this->rh)['linhas'], 'minutos', 'user_id'))->toHaveKeys([$this->ana->id, $beto->id]);
    $dela = $ve($this->ana)['minhas'][0]->id;
    $this->actingAs($beto)->delete("/gestao/horas/{$dela}");
    expect(DB::table('gestao_horas')->where('id', $dela)->exists())->toBeTrue();
    $this->actingAs($this->ana)->delete("/gestao/horas/{$dela}")->assertSessionHasNoErrors();
    expect(DB::table('gestao_horas')->where('id', $dela)->exists())->toBeFalse();
});

it('UC-LCLI-13: lista no lugar da data é recusada com aviso, e não com erro do sistema', function () {
    $dono = $this->usuarioComPermissoes(['profit_loss_report.view', 'user.update', 'user.view', 'dashboard.data', 'essentials.crud_all_leave', 'access_all_locations'], $this->t);
    $this->actingAs($dono);
    $this->getJson('/gestao/lucro-por-cliente?de[]=2026-11-01')->assertStatus(422);
    $this->getJson('/gestao/painel?de[]=2026-11-01&ate=2026-11-02')->assertStatus(422);
    $this->postJson('/gestao/lucro-por-cliente/custos', ['contact_id' => 1, 'data' => ['2026-11-01'], 'descricao' => 'x', 'valor' => 1, 'repete_ate' => ['x']])->assertStatus(422);
    $this->putJson("/gestao/pessoas/setores/{$this->setor}", ['responsavel_id' => $this->gestor->id, 'substituto_de' => ['2026-11-01'], 'substituto_ate' => ['x']])->assertStatus(422);
});

// ---- metas --------------------------------------------------------------------------------------

it('UC-META-08: a entrega conta no mês em que foi feita, a da oficina também, e o atendimento no mês em que foi resolvido', function () {
    $this->actingAs($this->rh);
    $meta = function (string $indicador, string $mes) {
        $this->post('/gestao/metas', ['titulo' => $indicador . $mes, 'indicador' => $indicador, 'escopo' => 'pessoa', 'escopo_id' => $this->ana->id, 'mes' => $mes, 'alvo' => 5])->assertSessionHasNoErrors();
        $id = DB::table('gestao_metas')->where('business_id', $this->biz)->max('id');

        return fn () => collect(app(Metas::class)->doMes($this->rh, CarbonImmutable::parse("{$mes}-01")))->firstWhere('id', $id)['realizado'];
    };
    $entregasNov = $meta('os_entregues', '2026-11');
    $atendimentosNov = $meta('atendimentos', '2026-11');
    $feito = DB::table('repair_statuses')->insertGetId(['name' => 'Entregue T', 'business_id' => $this->biz, 'is_completed_status' => 1, 'created_at' => now()]);
    $os = DB::table('repair_job_sheets')->insertGetId(['business_id' => $this->biz, 'contact_id' => G::cliente($this->biz, 'C'), 'job_sheet_no' => 'T' . uniqid(), 'service_type' => 'carry_in', 'serial_no' => '1', 'status_id' => $feito,
        'service_staff' => $this->ana->id, 'created_by' => $this->ana->id, 'created_at' => '2026-10-10', 'updated_at' => '2026-11-05 10:00:00']);
    DB::table('activity_log')->insert(['description' => 'status_changed', 'subject_type' => 'Modules\\Repair\\Entities\\JobSheet', 'subject_id' => $os, 'properties' => '{}', 'created_at' => '2026-10-20 10:00:00', 'updated_at' => '2026-10-20 10:00:00']);
    expect($entregasNov())->toEqual(0.0); // entregue em outubro, anotada em novembro
    alpOficina($this->biz, ['status' => 'entregue', 'assigned_user_id' => $this->ana->id, 'completed_at' => '2026-11-06 10:00:00']);
    alpOficina($this->biz, ['status' => 'em_servico', 'assigned_user_id' => $this->ana->id]);
    expect($entregasNov())->toEqual(1.0);

    $conversa = fn (string $quando) => DB::table('whatsapp_atendimentos')->insert(['business_id' => $this->biz, 'conversation_id' => random_int(900000000, 999999999), 'aberto_em' => '2026-10-01', 'resolvido_em' => $quando, 'resolvido_por' => $this->ana->id, 'responsavel_id' => $this->ana->id, 'created_at' => now(), 'updated_at' => now()]);
    $conversa('2026-10-30 10:00:00');
    $conversa('2026-11-03 10:00:00');
    expect($atendimentosNov())->toEqual(1.0);
});

// ---- painel -------------------------------------------------------------------------------------

it('UC-PDON-13: venda devolvida sai do a receber, a folha final entra no a pagar e a mensalidade em aberto no a receber', function () {
    $antes = $this->painel->dinheiro($this->biz, $this->hoje, null);
    $loja = EstoqueFixture::locationId($this->biz);
    $v = G::venda($this->biz, 100, '2026-11-05', null, ['payment_status' => 'due']);
    DB::table('transaction_payments')->where('transaction_id', $v)->delete();
    $lanca = fn (array $c) => DB::table('transactions')->insertGetId($c + ['business_id' => $this->biz, 'location_id' => $loja, 'status' => 'final', 'payment_status' => 'due', 'transaction_date' => '2026-11-06 10:00:00', 'created_by' => $this->rh->id, 'created_at' => now(), 'total_before_tax' => 0]);
    expect(round($this->painel->dinheiro($this->biz, $this->hoje, null)['receber'] - $antes['receber'], 2))->toEqual(100.0);
    $lanca(['type' => 'sell_return', 'return_parent_id' => $v, 'final_total' => 100]);
    $lanca(['type' => 'payroll', 'expense_for' => $this->ana->id, 'final_total' => 1800]);
    DB::table('rb_invoices')->insert(['business_id' => $this->biz, 'contact_id' => G::cliente($this->biz, 'Mensal'), 'valor' => 250, 'status' => 'open', 'vencimento' => '2026-11-01', 'numero_documento' => 'T' . uniqid(), 'created_at' => now()]);
    $d = $this->painel->dinheiro($this->biz, $this->hoje, null);
    expect(round($d['receber'] - $antes['receber'], 2))->toEqual(250.0)->and(round($d['receber_atrasado'] - $antes['receber_atrasado'], 2))->toEqual(250.0)->and(round($d['pagar'] - $antes['pagar'], 2))->toEqual(1800.0)
        ->and($this->painel->dinheiro($this->biz, $this->hoje, [$loja])['mensalidade'])->toEqual(0.0);

    // Devolvida e reembolsada: a venda paga e devolvida com o dinheiro de volta não fica negativa nem a receber.
    $w = G::venda($this->biz, 80, '2026-11-05');
    DB::table('transaction_payments')->where('transaction_id', $w)->delete();
    $r = $lanca(['type' => 'sell_return', 'return_parent_id' => $w, 'final_total' => 80]);
    foreach ([$w, $r] as $id) {
        DB::table('transaction_payments')->insert(['transaction_id' => $id, 'business_id' => $this->biz, 'amount' => 80, 'method' => 'cash', 'paid_on' => '2026-11-06', 'is_return' => 0, 'created_by' => $this->rh->id]);
    }
    expect($this->painel->dinheiro($this->biz, $this->hoje, null)['receber'])->toEqual($d['receber']);
});

it('UC-PDON-14: a produção soma assistência, oficina e comunicação visual, com o atraso de cada uma', function () {
    $antes = $this->painel->producao($this->biz, $this->hoje, null);
    alpOficina($this->biz, ['expected_completion' => '2026-11-08 18:00:00']);
    alpOficina($this->biz, ['status' => 'orcamento']);
    alpOficina($this->biz, ['status' => 'entregue']);
    DB::table('cv_ordens_producao')->insert(['business_id' => $this->biz, 'codigo' => 'T' . uniqid(), 'prazo_prometido' => '2026-11-20 10:00:00', 'created_at' => now()]);
    DB::table('cv_ordens_producao')->insert(['business_id' => $this->biz, 'codigo' => 'T' . uniqid(), 'completed_at' => '2026-11-09', 'created_at' => now()]);
    $p = $this->painel->producao($this->biz, $this->hoje, null);
    expect($p['abertos'] - $antes['abertos'])->toBe(2)->and($p['atrasados'] - $antes['atrasados'])->toBe(1)->and(array_column($p['por_area'], 'area'))->toContain('Oficina', 'Comunicação visual')
        ->and($this->painel->producao($this->biz, $this->hoje, [0])['abertos'])->toBe(0);
});

it('UC-PDON-15: turno da noite completo não vira marcação esquecida, e a noite incompleta diz qual falta', function () {
    foreach (['2026-11-03' => '2026-11-04', '2026-11-04' => '2026-11-05', '2026-11-05' => '2026-11-06'] as $de => $ate) {
        alpBatida($this->biz, $this->ana->id, "{$de} 22:00:00", 'ENTRADA');
        alpBatida($this->biz, $this->ana->id, "{$ate} 06:00:00", 'SAIDA');
    }
    expect($this->painel->marcacaoFaltando($this->biz, [$this->ana->id], $this->hoje))->toBe([]);
    alpBatida($this->biz, $this->ana->id, '2026-11-07 22:01:00', 'ENTRADA');
    alpBatida($this->biz, $this->ana->id, '2026-11-09 22:00:00', 'ENTRADA'); // começou ontem e ainda está no turno
    $m = $this->painel->marcacaoFaltando($this->biz, [$this->ana->id], $this->hoje);
    expect($m)->toHaveCount(1)->and($m[0]['dia'])->toBe('2026-11-07')->and($m[0]['falta'])->toBe('a saída')->and($m[0]['hora'])->toBe('06:00');
});

it('UC-PDON-16: o painel olha o período escolhido e compara com o anterior do mesmo tamanho', function () {
    $dono = $this->usuarioComPermissoes(['dashboard.data', 'profit_loss_report.view', 'access_all_locations'], $this->t);
    $ver = fn () => ((array) $this->actingAs($dono)->get('/gestao/painel?de=2026-09-11&ate=2026-09-20')->assertOk()->viewData('page')['props']['cartoes'])['vendas'];
    $antes = $ver();
    G::venda($this->biz, 300, '2026-09-11');
    G::venda($this->biz, 200, '2026-09-20');
    G::venda($this->biz, 90, '2026-09-10');
    G::venda($this->biz, 1000, '2026-11-05');
    $v = $ver();
    expect(round($v['vendido'] - $antes['vendido'], 2))->toEqual(500.0)->and(round($v['mesmos_dias_antes'] - $antes['mesmos_dias_antes'], 2))->toEqual(90.0)->and($v['previsao'])->toBeNull();
    $this->get('/gestao/painel?de=2026-09-20&ate=2026-09-11')->assertSessionHasErrors('ate');
});

it('UC-PDON-17: o vendido que sai para planilha e BI desconta a devolução, como o painel', function () {
    $v = G::venda($this->biz, 100, '2026-11-05');
    DB::table('transactions')->insert(['type' => 'sell_return', 'return_parent_id' => $v, 'final_total' => 100, 'business_id' => $this->biz, 'location_id' => EstoqueFixture::locationId($this->biz), 'status' => 'final', 'payment_status' => 'paid', 'transaction_date' => '2026-11-05 11:00:00', 'created_by' => $this->rh->id, 'created_at' => now(), 'total_before_tax' => 100]);
    $csv = app(DadosParaFora::class)->planilha($this->biz, 'vendas', CarbonImmutable::parse('2026-11-01'), $this->hoje);
    $linhas = array_slice(array_filter(explode("\n", trim($csv))), 1);
    $total = array_sum(array_map(fn ($l) => (float) str_replace(['"', '.', ','], ['', '', '.'], trim((string) last(explode(';', $l)))), $linhas));
    expect($linhas)->not->toBeEmpty()->and(round($total, 2))->toEqual($this->painel->vendas($this->biz, $this->hoje, null)['vendido']);
});

it('UC-PES-26: quem saiu no meio do mês ainda tem o espelho daquele mês, e some do seguinte', function () {
    DB::table('ponto_colaborador_config')->where('user_id', $this->ana->id)->update(['desligamento' => '2026-11-10']);
    $u = $this->usuarioComPermissoes(['ponto.access', 'ponto.aprovacoes.manage', 'ponto.relatorios.view', 'ponto.colaboradores.manage', 'user.view', 'access_all_locations'], $this->t);
    G::relogio('2026-12-20 09:00:00');
    $versao = (string) $this->actingAs($u)->get('/ponto/espelho')->assertOk()->viewData('page')['version'];
    $tela = fn (string $mes) => $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao, 'X-Inertia-Partial-Component' => 'Ponto/Espelho/Index', 'X-Inertia-Partial-Data' => 'colaboradores'])
        ->get("/ponto/espelho?mes={$mes}")->assertOk()->getContent();
    expect($tela('2026-11'))->toContain('Ana Teste')->and($tela('2026-12'))->not->toContain('Ana Teste');
});

// ---- painel e Financeiro ------------------------------------------------------------------------

function alpTitulo(int $biz, string $tipo, float $total, float $aberto, array $campos = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId($campos + ['business_id' => $biz, 'numero' => 'T' . substr(uniqid(), -8), 'tipo' => $tipo, 'status' => $aberto > 0 ? ($aberto < $total ? 'parcial' : 'aberto') : 'quitado', 'valor_total' => $total, 'valor_aberto' => $aberto,
        'emissao' => '2026-11-05', 'vencimento' => '2026-11-05', 'competencia_mes' => '2026-11', 'origem' => 'manual', 'created_by' => DB::table('users')->where('business_id', $biz)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
}

function alpBaixa(int $biz, int $titulo, float $valor, string $dia = '2026-11-06', string $meio = 'pix'): void
{
    $conta = DB::table('accounts')->where('business_id', $biz)->value('id');
    DB::table('fin_titulo_baixas')->insert(['business_id' => $biz, 'titulo_id' => $titulo, 'conta_bancaria_id' => DB::table('fin_contas_bancarias')->where('business_id', $biz)->value('id') ?? $conta ?? 1, 'valor_baixa' => $valor, 'data_baixa' => $dia, 'meio_pagamento' => $meio,
        'idempotency_key' => (string) Str::uuid(), 'created_by' => DB::table('users')->where('business_id', $biz)->value('id'), 'created_at' => now()]);
}

it('UC-PDON-18: o painel conta o que foi recebido, pago ou lançado direto no Financeiro, cada dinheiro uma vez', function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    $ver = fn (?array $lojas = null) => $this->painel->dinheiro($this->biz, $this->hoje, $lojas);
    $dif = fn (array $de, string $k) => round($ver()[$k] - $de[$k], 2);
    $resumo = fn () => $this->painel->gerarResumo($this->biz, 'mes', $this->nov[0])['numeros'];
    $loja = EstoqueFixture::locationId($this->biz);
    $antes = $ver();
    $resumoAntes = $resumo();

    // Venda de 200 com 150 recebidos no Financeiro, em duas baixas: a segunda dividiu o título.
    $v = G::venda($this->biz, 200, '2026-11-05', null, ['payment_status' => 'partial']);
    DB::table('transaction_payments')->where('transaction_id', $v)->delete();
    $t = alpTitulo($this->biz, 'receber', 100, 50, ['origem' => 'venda', 'origem_id' => $v]);
    alpBaixa($this->biz, $t, 50);
    alpBaixa($this->biz, alpTitulo($this->biz, 'receber', 100, 0, ['titulo_pai_id' => $t]), 100);
    expect($dif($antes, 'receber'))->toEqual(50.0)->and($dif($antes, 'receber_atrasado'))->toEqual(50.0);

    // Despesa de 70 com 30 pagos no Financeiro, e folha de 1.000 com 400.
    $conta = fn (string $tipo, float $valor) => DB::table('transactions')->insertGetId(['type' => $tipo, 'final_total' => $valor, 'business_id' => $this->biz, 'location_id' => $loja, 'status' => 'final', 'payment_status' => 'due', 'transaction_date' => '2026-11-05 10:00:00', 'created_by' => $this->rh->id, 'created_at' => now(), 'total_before_tax' => $valor]);
    alpBaixa($this->biz, alpTitulo($this->biz, 'pagar', 70, 40, ['origem' => 'despesa', 'origem_id' => $conta('expense', 70)]), 30);
    alpBaixa($this->biz, alpTitulo($this->biz, 'pagar', 1000, 600, ['origem' => 'folha', 'origem_id' => $conta('payroll', 1000)]), 400);
    expect($dif($antes, 'pagar'))->toEqual(640.0);

    // Contas lançadas direto no Financeiro, dos dois lados; a quitada e a da vizinha não contam.
    alpTitulo($this->biz, 'pagar', 500, 500, ['vencimento' => '2026-11-20']);
    alpTitulo($this->biz, 'receber', 90, 90);
    alpTitulo($this->biz, 'receber', 33, 0);
    alpTitulo(99, 'pagar', 777, 777);
    expect($dif($antes, 'pagar'))->toEqual(1140.0)->and($dif($antes, 'pagar_atrasado'))->toEqual(640.0)->and($dif($antes, 'receber'))->toEqual(140.0);
    // Sem loja no Financeiro: quem vê só uma loja recebe o saldo das contas dela.
    expect(round($ver([$loja])['pagar'], 2))->toEqual(round($ver()['pagar'] - 500, 2));

    // Entrou 150 e saiu 430 no mês; o que foi perdoado não é dinheiro.
    alpBaixa($this->biz, $t, 10, '2026-11-07', 'perda');
    $r = $resumo();
    expect(round($r['recebido'] - $resumoAntes['recebido'], 2))->toEqual(150.0)->and(round($r['pago'] - $resumoAntes['pago'], 2))->toEqual(430.0);
});

it('UC-PDON-19: devolução já compensada no Financeiro sai do a receber uma vez só', function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    $antes = $this->painel->dinheiro($this->biz, $this->hoje, null)['receber'];
    $v = G::venda($this->biz, 100, '2026-11-05', null, ['payment_status' => 'due']);
    DB::table('transaction_payments')->where('transaction_id', $v)->delete();
    DB::table('transactions')->insert(['type' => 'sell_return', 'return_parent_id' => $v, 'final_total' => 40, 'business_id' => $this->biz, 'location_id' => EstoqueFixture::locationId($this->biz), 'status' => 'final', 'payment_status' => 'due', 'transaction_date' => '2026-11-06 10:00:00', 'created_by' => $this->rh->id, 'created_at' => now(), 'total_before_tax' => 40]);
    $t = alpTitulo($this->biz, 'receber', 100, 60, ['origem' => 'venda', 'origem_id' => $v]);
    alpBaixa($this->biz, $t, 40, '2026-11-06', 'compensacao');
    $falta = fn () => round($this->painel->dinheiro($this->biz, $this->hoje, null)['receber'] - $antes, 2);
    expect($falta())->toEqual(60.0);
    alpBaixa($this->biz, $t, 25);
    DB::table('fin_titulos')->where('id', $t)->update(['valor_aberto' => 35]);
    expect($falta())->toEqual(35.0);
    alpBaixa($this->biz, $t, 10, '2026-11-08', 'perda'); // perdoado: ninguém mais cobra
    DB::table('fin_titulos')->where('id', $t)->update(['valor_aberto' => 25]);
    expect($falta())->toEqual(25.0);
});
