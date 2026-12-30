<?php
// @covers-us US-CRM-112
// @covers-us US-CRM-111

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/_ajuda.php';
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa do MySQL.');
    }
    vdEmpresas();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
});

use Modules\Crm\Services\Vendas\MigracaoService;
use Modules\Crm\Services\Vendas\SaudeDoCliente;

/** A operadora de mentira é a 98: a de verdade (1) nunca entra em teste. */
beforeEach(function () {
    config(['constants.operator_business_id' => 98, 'officeimpresso.mensalidade_business_id' => 0]);
    vdLigar(['fila_de_migracao', 'implantacao', 'primeiros_90_dias']);
});

function vdOperador(): \App\User
{
    return vdPessoa('operador', ['crm.implantacao.ver', 'crm.implantacao.editar', 'officeimpresso.access', 'superadmin']);
}

/** @param array<string, mixed> $x */
function vdMigracao(array $x = [], int $empresa = 99): int
{
    return (int) DB::table('crm_migracoes')->insertGetId($x + ['business_id' => 98, 'empresa_id' => $empresa, 'situacao' => 'fila', 'created_at' => now(), 'updated_at' => now()]);
}

/** @param array<string, mixed> $x */
function vdVenda(array $x = [], int $biz = 99): int
{
    return (int) DB::table('transactions')->insertGetId($x + ['business_id' => $biz, 'type' => 'sell', 'status' => 'final', 'contact_id' => vdContato([], $biz), 'transaction_date' => now(), 'final_total' => 50, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
}

function vdMuda(int $id, array $x): \Illuminate\Testing\TestResponse
{
    return test()->actingAs(vdOperador())->post("/crm/migracao/{$id}/situacao", $x);
}

it('UC-VDMIG-01 · a fila só existe para a operadora e para quem é dela com acesso às licenças [T0]', function () {
    $this->actingAs(vdOperador())->get('/crm/migracao')->assertOk();
    $this->actingAs(vdPessoa('semlic', ['crm.implantacao.editar']))->get('/crm/migracao')->assertForbidden();
    $this->flushSession();
    DB::table('crm_recursos')->insert(['business_id' => 99, 'recurso' => 'fila_de_migracao', 'ligado' => true]);
    $this->actingAs(vdPessoa('eva', ['crm.implantacao.editar', 'officeimpresso.access'], 99))->get('/crm/migracao')->assertNotFound();
    expect(fn () => app(\Modules\Crm\Services\Vendas\RecursosDeVendas::class)->definir(99, 'fila_de_migracao', true, null))->toThrow(DomainException::class);
});

it('UC-VDMIG-02 · quem usa o programa instalado entra na fila uma vez, em ordem de onda, prioridade e uso', function () {
    DB::table('business')->where('id', 99)->update(['is_officeimpresso' => 1, 'is_active' => 1]);
    $s = app(MigracaoService::class);
    $s->preencher(98);
    expect($s->preencher(98))->toBe(0)->and(DB::table('crm_migracoes')->where('empresa_id', 99)->count())->toBe(1);
    $id = (int) DB::table('crm_migracoes')->where('empresa_id', 99)->value('id');
    $this->actingAs(vdOperador())->patch("/crm/migracao/{$id}", ['onda' => 1, 'prioridade' => 50])->assertSessionHasNoErrors();
    expect($s->fila(98)[0]['empresa_id'])->toBe(99);
});

it('UC-VDMIG-09 · a fila diz quem é o responsável pelo número, e salvar sem mudar nada mantém o registro inteiro', function () {
    [$ana, $outra] = [vdPessoa('ana'), vdPessoa('ana2')];
    foreach ([$ana, $outra] as $u) {
        DB::table('users')->where('id', $u->id)->update(['first_name' => 'Ana Clara']);
    }
    $id = vdMigracao(['onda' => 2, 'prioridade' => 5, 'responsavel_id' => $outra->id]);
    $antes = (array) DB::table('crm_migracoes')->find($id);
    $l = collect(vdProp(vdOperador(), '/crm/migracao', 'Crm/Migracao/Index', 'fila'))->firstWhere('id', $id);
    expect($l['responsavel_id'])->toBe((string) $outra->id)->and($l['responsavel'])->toBe('Ana Clara');
    $this->actingAs(vdOperador())->patch("/crm/migracao/{$id}", ['onda' => $l['onda'], 'prioridade' => $l['prioridade'], 'responsavel_id' => (int) $l['responsavel_id']])->assertSessionHasNoErrors();
    expect(array_diff_key((array) DB::table('crm_migracoes')->find($id), ['updated_at' => 1]))->toEqual(array_diff_key($antes, ['updated_at' => 1]));
});

it('UC-VDMIG-03 · simulada só com os totais batendo, e não dá para pular passo', function () {
    $id = vdMigracao(['situacao' => 'preparando']);
    vdMuda($id, ['para' => 'marcada', 'virada_em' => today()->addDays(3)->toDateString()])->assertSessionHasErrors('geral');
    vdMuda($id, ['para' => 'simulada'])->assertSessionHasErrors('geral');
    vdVenda(['ref_no' => '9001', 'final_total' => 80.5]);
    $aqui = $this->actingAs(vdOperador())->getJson("/crm/migracao/{$id}/totais")->assertOk()->json('totais');
    expect(array_keys($aqui))->toBe(['Clientes', 'Fornecedores', 'Produtos', 'Peças em estoque', 'Vendas', 'Valor das vendas', 'A receber em aberto', 'A pagar em aberto']);
    $iguais = array_map(fn ($v) => ['antigo' => $v], $aqui);
    // faltar um total, digitar um diferente ou inventar o lado novo não passa
    vdMuda($id, ['para' => 'simulada', 'totais' => array_slice($iguais, 0, 7)])->assertSessionHasErrors(['geral' => 'Informe do programa antigo: A pagar em aberto.']);
    vdMuda($id, ['para' => 'simulada', 'totais' => ['Clientes' => ['antigo' => 98765, 'novo' => 98765]] + $iguais])->assertSessionHasErrors(['geral' => 'Os totais não batem: Clientes.']);
    vdMuda($id, ['para' => 'simulada', 'totais' => $iguais])->assertSessionHasNoErrors();
    $m = DB::table('crm_migracoes')->where('id', $id)->first();
    expect($m->situacao)->toBe('simulada')->and(json_decode($m->conferencia, true)['totais']['Vendas']['novo'])->toEqual($aqui['Vendas'])->and($aqui['Vendas'])->toBeGreaterThanOrEqual(1);
});

it('UC-VDMIG-04 · ondas: a semana tem limite de viradas', function () {
    vdAjuste('migracao', ['por_semana' => 1]);
    $dia = today()->addWeeks(2)->startOfWeek();
    vdMigracao(['situacao' => 'marcada', 'virada_em' => $dia->toDateString()], 1);
    $id = vdMigracao(['situacao' => 'simulada']);
    vdMuda($id, ['para' => 'marcada', 'virada_em' => $dia->copy()->addDays(2)->toDateString()])->assertSessionHasErrors('geral');
    vdMuda($id, ['para' => 'marcada', 'virada_em' => today()->toDateString()])->assertSessionHasErrors('geral');
    vdMuda($id, ['para' => 'marcada', 'virada_em' => $dia->copy()->addWeek()->toDateString()])->assertSessionHasNoErrors();
    vdMuda($id, ['para' => 'virada'])->assertSessionHasErrors('geral'); // ainda não chegou o dia
});

it('UC-VDMIG-05 · dia da virada: aponta o que ficou do lado errado e o que entrou nos dois, e só confirma limpo e depois de 30 dias', function () {
    $corte = today()->subDays(40);
    $id = vdMigracao(['situacao' => 'virada', 'virada_em' => $corte->toDateString()]);
    $c = vdContato([], 99);
    vdVenda(['ref_no' => '501', 'transaction_date' => $corte->copy()->subDay()]); // antiga, antes: certo
    vdVenda(['transaction_date' => $corte->copy()->addDay()]); // nova, depois: certo
    expect(app(MigracaoService::class)->conferir(98, $id)['pendencias'])->toBe([]);
    $errada = vdVenda(['transaction_date' => $corte->copy()->subDays(2)]);
    $tarde = vdVenda(['ref_no' => '777', 'transaction_date' => $corte->copy()->addDays(3), 'contact_id' => $c]);
    $dobro = vdVenda(['transaction_date' => $corte->copy()->addDays(3), 'contact_id' => $c]);
    $r = $this->actingAs(vdOperador())->getJson("/crm/migracao/{$id}/conferir")->assertOk()->json();
    expect($r['feitas_antes'])->toBe(1)->and($r['vindas_depois'])->toBe(1)->and($r['em_dobro'][0])->toEqual(['data' => $corte->copy()->addDays(3)->format('d/m/Y'), 'aqui' => $dobro, 'antigo' => '777']);
    vdMuda($id, ['para' => 'confirmada'])->assertSessionHasErrors('geral');
    DB::table('transactions')->whereIn('id', [$errada, $tarde])->delete();
    DB::table('crm_migracoes')->where('id', $id)->update(['virada_em' => today()->subDays(10)->toDateString()]);
    vdMuda($id, ['para' => 'confirmada'])->assertSessionHasErrors(['geral' => 'Espere 20 dia(s). Até lá o cliente ainda pode voltar.']);
    DB::table('crm_migracoes')->where('id', $id)->update(['virada_em' => $corte->toDateString()]);
    vdMuda($id, ['para' => 'confirmada'])->assertSessionHasNoErrors();
});

it('UC-VDMIG-06 · voltar atrás exige o programa antigo liberado, diz o que refazer e para as próximas viradas até liberar', function () {
    $id = vdMigracao(['situacao' => 'virada', 'virada_em' => today()->subDays(3)->toDateString()]);
    vdVenda(['created_at' => now()->subDay()]);
    DB::table('business')->where('id', 99)->update(['officeimpresso_bloqueado' => 1]);
    vdMuda($id, ['para' => 'voltou', 'motivo' => 'Nota não saiu'])->assertSessionHasErrors('geral');
    DB::table('business')->where('id', 99)->update(['officeimpresso_bloqueado' => 0]);
    vdMuda($id, ['para' => 'voltou'])->assertSessionHasErrors('geral');
    vdMuda($id, ['para' => 'voltou', 'motivo' => 'Nota não saiu'])->assertSessionHasNoErrors();
    $h = json_decode(DB::table('crm_migracoes')->where('id', $id)->value('historico'), true);
    expect(end($h)['nota'])->toContain('Nota não saiu')->toContain('1 lançamento');
    $outra = vdMigracao(['situacao' => 'simulada'], 1);
    vdMuda($outra, ['para' => 'marcada', 'virada_em' => today()->addDays(9)->toDateString()])->assertSessionHasErrors('geral');
    $this->actingAs(vdOperador())->post('/crm/migracao/liberar')->assertRedirect();
    vdMuda($outra, ['para' => 'marcada', 'virada_em' => today()->addDays(9)->toDateString()])->assertSessionHasNoErrors();
    expect((int) DB::table('business')->where('id', 99)->value('officeimpresso_bloqueado'))->toBe(0);
});

it('UC-VDMIG-07 · painel: quantos faltam, prontos, virados e desistentes', function () {
    DB::table('crm_migracoes')->where('business_id', 98)->delete();
    vdMigracao(['situacao' => 'virada']);
    $d = vdMigracao(['situacao' => 'simulada'], 1);
    vdMuda($d, ['para' => 'desistiu'])->assertSessionHasErrors('geral');
    vdMuda($d, ['para' => 'desistiu', 'motivo' => 'Fechou a loja'])->assertSessionHasNoErrors();
    $p = app(MigracaoService::class)->painel(98);
    expect($p['total'])->toBe(2)->and($p['faltam'])->toBe(1)->and($p['por_situacao']['virada'])->toBe(1)->and($p['por_situacao']['desistiu'])->toBe(1);
});

it('UC-VDCLI-04 · quem parou de usar aparece em risco, com o porquê, e a carga antiga não conta como uso', function () {
    $s = app(SaudeDoCliente::class);
    DB::table('transactions')->where('business_id', 99)->delete();
    vdVenda(['ref_no' => '12', 'created_at' => now()]);
    expect($s->de(98, 99)['nivel'])->toBe('risco')->and($s->de(98, 99)['motivos'])->toBe(['Nunca usou']);
    vdVenda(['created_at' => now()->subDays(20)]);
    expect($s->de(98, 99)['motivos'])->toBe(['Não usa há 20 dias']);
    vdVenda(['created_at' => now()]);
    expect($s->de(98, 99)['nivel'])->toBe('bem')->and($s->de(98, null)['nivel'])->toBe('sem_dados');
    foreach (range(1, 12) as $i) {
        vdVenda(['created_at' => now()->subDays(40)]);
    }
    expect($s->de(98, 99)['motivos'])->toContain('O uso caiu mais da metade no último mês');
    $this->withoutExceptionHandling();
    expect(fn () => $s->de(99, 98))->toThrow(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
});

it('UC-VDCLI-05 · cliente em risco vira um contato para o responsável, uma vez, e o comando não faz nada com a função desligada', function () {
    DB::table('transactions')->where('business_id', 99)->delete();
    $u = vdOperador();
    $id = app(\Modules\Crm\Services\Vendas\ImplantacaoService::class)->criar(98, ['contact_id' => vdContato(), 'titulo' => 'Loja', 'ramo' => 'geral', 'inicio' => '2026-11-02', 'responsavel_id' => $u->id], $u->id);
    DB::table('crm_implantacoes')->where('id', $id)->update(['entrou_em_uso' => '2026-12-01']);
    $this->actingAs($u)->post("/crm/implantacoes/{$id}/acao", ['acao' => 'ligar_empresa', 'empresa_id' => 99])->assertSessionHasNoErrors();
    $n = fn () => DB::table('crm_implantacao_registros')->where('implantacao_id', $id)->where('titulo', 'Cliente em risco')->count();
    DB::table('crm_recursos')->where('recurso', 'primeiros_90_dias')->update(['ligado' => false]);
    $this->artisan('crm:cuidar-dos-clientes')->assertSuccessful();
    expect($n())->toBe(0);
    vdLigar('primeiros_90_dias');
    $this->artisan('crm:cuidar-dos-clientes')->assertSuccessful();
    $this->artisan('crm:cuidar-dos-clientes')->assertSuccessful();
    expect($n())->toBe(1)->and((int) DB::table('crm_implantacao_registros')->where('titulo', 'Cliente em risco')->where('implantacao_id', $id)->value('responsavel_id'))->toBe($u->id);
});

it('UC-VDCLI-06 · tempo da venda ao primeiro uso real, e só gente da operadora liga a implantação à empresa', function () {
    DB::table('transactions')->where('business_id', 99)->delete();
    $u = vdOperador();
    $id = app(\Modules\Crm\Services\Vendas\ImplantacaoService::class)->criar(98, ['contact_id' => vdContato(), 'titulo' => 'Loja', 'ramo' => 'geral', 'inicio' => today()->toDateString(), 'responsavel_id' => $u->id], $u->id);
    DB::table('crm_implantacoes')->where('id', $id)->update(['created_at' => now()->subDays(12), 'empresa_id' => 99]);
    vdVenda(['created_at' => now()->subDays(2)]);
    expect(vdProp($u, "/crm/implantacoes/{$id}", 'Crm/Implantacoes/Ficha', 'saude')['dias_ate_usar'])->toBe(10);
    $this->actingAs(vdGerente())->post("/crm/implantacoes/{$id}/acao", ['acao' => 'ligar_empresa', 'empresa_id' => 99])->assertForbidden();
    $this->actingAs(vdGerente())->get("/crm/implantacoes/{$id}")->assertInertia(fn ($p) => $p->component('Crm/Implantacoes/Ficha', false)->where('saude', null)->where('implantacao.empresa_id', null));
});
