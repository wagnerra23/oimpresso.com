<?php

declare(strict_types=1);
// @covers-us US-FORJA-030

use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Entities\Mcp\McpCycle;
use Modules\Jana\Entities\Mcp\McpProject;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Entities\Mcp\McpTaskEvent;
use Modules\Jana\Mcp\Tools\CyclesCreateTool;
use Modules\Jana\Services\TaskRegistry\GitTaskLinkerService;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Casos do desenvolvimento, do pedido do cliente à versão no ar: o que dava resultado errado.
 *
 * Empresa 98 faz o papel da operadora e a 99 o de cliente (ADR 0358). Exige MySQL.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('mcp_tasks')) {
        $this->markTestSkipped('Exige o schema MySQL.');
    }
    $this->equipe = $this->seededTenant();
    $this->cliente = $this->seededSupportClientTenant();
    config(['constants.operator_business_id' => (int) $this->equipe->id]);
    DB::table('system')->where('key', 'desenvolvimento_recursos')->delete();
});

function dvUser(array $permissoes, $empresa = null, array $campos = []): User
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $u = test()->usuarioComPermissoes($permissoes, $empresa ?? test()->equipe);
    DB::table('users')->where('id', $u->id)->update($campos + ['username' => 'dv_'.uniqid(), 'user_type' => 'user', 'allow_login' => 1]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return User::findOrFail($u->id);
}

function dvSess(User $u)
{
    return test()->actingAs($u)->withSession([
        'user' => ['business_id' => (int) $u->business_id, 'id' => $u->id], 'business' => ['id' => (int) $u->business_id],
    ]);
}

function dvT(string $id, array $campos = []): McpTask
{
    $t = new McpTask();
    $t->forceFill($campos + [
        'task_id' => "DV-{$id}", 'identifier' => "DV-{$id}", 'title' => "Tarefa {$id}", 'module' => 'DvTeste',
        'status' => 'todo', 'type' => 'story', 'priority' => 'p2',
    ])->save();

    return $t;
}

function dvSituacao(string $id): string
{
    return (string) McpTask::where('task_id', "DV-{$id}")->value('status');
}

/** Relata, aceita como dono e devolve o número do chamado. */
function dvChamadoAceito(User $dono, User $relator, string $texto = 'O estoque ficou errado na troca.'): int
{
    $id = (int) dvSess($relator)->postJson('/voz-do-cliente/sinal', ['tipo' => 'problema', 'texto' => $texto, 'severidade' => 2, 'tela' => 'Estoque'])->json('id');
    dvSess($dono)->from('/voz-do-cliente')->post("/voz-do-cliente/{$id}/aceitar", ['titulo' => 'Corrigir o estoque na troca'])->assertSessionHasNoErrors();

    return $id;
}

function dvPr(string $titulo, string $acao = 'closed', bool $juntado = true, string $ramo = 'conserto'): void
{
    app(GitTaskLinkerService::class)->handlePullRequestEvent([
        'action' => $acao,
        'pull_request' => ['number' => random_int(1000, 99999), 'title' => $titulo, 'body' => '', 'merged' => $juntado, 'user' => ['login' => 'x'], 'head' => ['ref' => $ramo]],
        'repository' => ['full_name' => 'a/b'],
    ]);
}

it('UC-DEV-01 — código juntado não responde "Ficou pronto" ao cliente: o chamado espera a publicação', function () {
    $dono = dvUser(['superadmin']);
    $relator = dvUser([], $this->cliente);
    $id = dvChamadoAceito($dono, $relator);
    app('auth')->forgetGuards();

    // Só citado: fica o vínculo e nada muda.
    dvPr("Prepara a base, refs CHAM-{$id}");
    expect(McpTask::where('task_id', "CHAM-{$id}")->value('status'))->toBe('todo')
        ->and(DB::table('mcp_git_links')->where('task_id', "CHAM-{$id}")->count())->toBe(1);

    // Entregue: vai para revisão, e o chamado continua andando, sem resposta.
    dvPr("fix: acerta o estoque (CHAM-{$id})");
    expect(McpTask::where('task_id', "CHAM-{$id}")->value('status'))->toBe('review');
    expect((array) DB::table('voz_sinais')->where('id', $id)->first(['status', 'resposta', 'tem_novidade']))
        ->toBe(['status' => 'triaged', 'resposta' => null, 'tem_novidade' => 0]);

    // O commit no main também não fecha.
    app(GitTaskLinkerService::class)->handlePushEvent(['ref' => 'refs/heads/main', 'commits' => [['id' => str_repeat('a', 40), 'message' => "fix (CHAM-{$id})", 'author' => ['name' => 'x']]]]);
    expect(DB::table('voz_sinais')->where('id', $id)->value('status'))->toBe('triaged');
});

it('UC-DEV-01 — tarefa interna segue terminando pelo merge, e a que espera o dono não anda pelo git', function () {
    $p = McpProject::firstOrCreate(['key' => 'DVGIT'], ['name' => 'Dv', 'status' => 'active']);
    foreach (['DVGIT-1' => 'doing', 'DVGIT-2' => McpTask::AWAITING_HUMAN, 'DVGIT-3' => 'doing'] as $id => $situacao) {
        (new McpTask())->forceFill(['task_id' => $id, 'identifier' => $id, 'project_id' => $p->id, 'title' => $id, 'module' => 'DvTeste', 'status' => $situacao, 'type' => 'task', 'priority' => 'p2'])->save();
    }
    dvPr('feat: closes DVGIT-1 e closes DVGIT-2');
    dvPr('chore: arruma', ramo: 'DVGIT-3-arruma');

    expect(McpTask::whereIn('task_id', ['DVGIT-1', 'DVGIT-2', 'DVGIT-3'])->orderBy('task_id')->pluck('status')->all())
        ->toBe(['done', McpTask::AWAITING_HUMAN, 'done']);
});

it('UC-DEV-02 — quem relata o mesmo texto de um colega recebe a mesma resposta', function () {
    $a = dvUser([], $this->cliente);
    $b = dvUser([], $this->cliente);
    $dono = dvUser(['superadmin']);
    $corpo = ['tipo' => 'problema', 'texto' => 'O total do pedido sai errado na impressão.', 'severidade' => 2, 'tela' => 'Vendas'];

    $id = (int) dvSess($a)->postJson('/voz-do-cliente/sinal', $corpo)->json('id');
    $doB = (int) dvSess($b)->postJson('/voz-do-cliente/sinal', $corpo)->assertCreated()->json('id');
    expect($doB)->not->toBe($id)
        // Repetir não cria outro, nem para quem veio depois nem para quem veio primeiro.
        ->and((int) dvSess($b)->postJson('/voz-do-cliente/sinal', $corpo)->assertOk()->json('id'))->toBe($doB)
        ->and((int) dvSess($a)->postJson('/voz-do-cliente/sinal', $corpo)->assertOk()->json('id'))->toBe($id)
        // A fila da equipe tem um só esperando.
        ->and(DB::table('voz_sinais')->whereIn('id', [$id, $doB])->where('status', 'pending')->pluck('id')->all())->toBe([$id]);
    expect(dvSess($b)->getJson('/voz-do-cliente/meus')->json('chamados.0'))->toMatchArray(['id' => $doB, 'fim' => 'Já estamos cuidando', 'pode_voltar' => false]);

    dvSess($dono)->from('/voz-do-cliente')->post("/voz-do-cliente/{$id}/fechar", ['motivo' => 'resolvido', 'resposta' => 'Corrigido na impressão.'])->assertSessionHasNoErrors();
    foreach ([$a, $b] as $pessoa) {
        expect(dvSess($pessoa)->getJson('/voz-do-cliente/meus')->json('chamados.0'))->toMatchArray(['resposta' => 'Corrigido na impressão.', 'nova' => true]);
    }
});

it('UC-DEV-03 — só o dono decide a tarefa que espera por ele, em qualquer tela', function (string $metodo, string $rota, array $corpo) {
    $equipe = dvUser(['jana.mcp.usage.all']);
    $dono = dvUser(['superadmin', 'jana.mcp.usage.all']);
    dvT('DONO', ['status' => McpTask::AWAITING_HUMAN]);
    dvT('OUTRA');
    Recursos::gravar('so_dono_decide', true);

    dvSess($equipe)->json($metodo, $rota, $corpo)->assertForbidden()->assertJson(['error' => McpTask::SO_O_DONO]);
    expect(dvSituacao('DONO'))->toBe(McpTask::AWAITING_HUMAN);

    dvSess($dono)->json($metodo, $rota, $corpo)->assertStatus(in_array('sem-motivo', $corpo, true) ? 422 : 200);
})->with([
    'mesa' => ['POST', '/forja/aprovacoes/DV-DONO/decidir', ['destino' => 'todo']],
    'quadro' => ['PATCH', '/team-mcp/tasks/DV-DONO/status', ['status' => 'todo']],
    'rejeitar (a recusa ainda pede motivo)' => ['POST', '/forja/DV-DONO/rejeitar', ['x' => 'sem-motivo']],
    'fundir (idem)' => ['POST', '/forja/DV-DONO/fundir', ['target_task_id' => 'DV-OUTRA', 'x' => 'sem-motivo']],
]);

it('UC-DEV-04 — o aviso de tarefa é só para gente da equipe, nunca para usuário de empresa cliente', function () {
    dvUser([], $this->cliente, ['first_name' => 'Zuleide']);
    dvUser([], $this->cliente, ['username' => 'zuleide']);
    $s = app(TaskCrudService::class);
    dvT('AVISO');
    $avisados = fn () => DB::table('mcp_inbox_notifications')->where('task_id', 'DV-AVISO')->orderBy('id')->pluck('user_id')->all();

    $s->comment('DV-AVISO', '@zuleide veja isto', 'fulano');
    expect($avisados())->toBe([]);

    $certa = dvUser(['jana.mcp.usage.all'], null, ['first_name' => 'Zuleide']);
    $s->update('DV-AVISO', ['owner' => 'zuleide'], 'fulano');
    $s->comment('DV-AVISO', 'Pronto, @Zuleide. Escreva para contato@zuleide.com', 'fulano');
    expect($avisados())->toBe([$certa->id, $certa->id]);

    // Duas com o mesmo primeiro nome: não adivinha. Pelo usuário, com ponto, chega.
    $ponto = dvUser(['jana.mcp.usage.all'], null, ['first_name' => 'Zuleide', 'username' => 'zuleide.lima']);
    $s->comment('DV-AVISO', '@zuleide e @zuleide.lima, vejam.', 'fulano');
    expect($avisados())->toBe([$certa->id, $certa->id, $ponto->id]);
});

it('UC-DEV-05 — nem usuário comum nem dono de empresa cliente abre tela interna da plataforma', function () {
    $dono = dvUser([], $this->cliente);
    $dono->assignRole(Role::firstOrCreate(['name' => 'Admin#'.$this->cliente->id, 'guard_name' => 'web'], ['business_id' => $this->cliente->id]));
    $dono = User::findOrFail($dono->id);
    $comum = dvUser([], $this->cliente);
    dvT('ALVO');
    // Desligada, a tela segue como hoje; ligada, fecha.
    dvSess($comum)->get('/ads/admin/graph')->assertOk();
    Recursos::gravar('telas_so_equipe', true);

    $abertas = [];
    $rotas = collect(app('router')->getRoutes())->filter(fn ($r) => preg_match('#^(forja|team-mcp|project-mgmt|ads)(/|$)#', $r->uri())
        && ! str_starts_with($r->uri(), 'forja/motor') // o motor é da empresa, com permissão própria
        && in_array('auth', $r->gatherMiddleware(), true));
    expect($rotas->count())->toBeGreaterThan(40);
    foreach ($rotas as $rota) {
        $uri = '/'.preg_replace(['/\{(taskId|tarefa)\??\}/', '/\{[^}]+\}/'], ['DV-ALVO', '1'], $rota->uri());
        foreach (array_diff($rota->methods(), ['HEAD', 'OPTIONS']) as $metodo) {
            foreach (['dono' => $dono, 'comum' => $comum] as $quem => $pessoa) {
                $r = dvSess($pessoa)->call($metodo, $uri);
                if (! in_array($r->getStatusCode(), [403, 404, 301], true)) {
                    $abertas[] = "{$quem} {$metodo} {$uri} {$r->getStatusCode()} {$r->headers->get('location')}";
                }
            }
        }
    }
    expect($abertas)->toBe([]);
    expect(dvSituacao('ALVO'))->toBe('todo');
});

it('UC-DEV-06 — reabrir apaga o término, e terminar de novo grava a data nova', function () {
    dvT('DATA', ['status' => 'review']);
    $s = app(TaskCrudService::class);
    $termino = fn () => McpTask::where('task_id', 'DV-DATA')->first()->completed_at;

    $this->travelTo(now()->startOfDay()->subDays(20));
    $s->update('DV-DATA', ['status' => 'done', 'acceptance_ref' => 'teste'], 'a');
    expect($termino()->toDateString())->toBe(now()->toDateString());
    $this->travelBack();

    $s->update('DV-DATA', ['status' => 'review'], 'a');
    expect($termino())->toBeNull();
    $s->update('DV-DATA', ['status' => 'done'], 'a');
    expect($termino()->isToday())->toBeTrue();
});

it('UC-DEV-07 — mudar o prazo na linha do tempo grava a pessoa que mudou', function () {
    $u = dvUser(['jana.mcp.usage.all', 'jana.mcp.tasks.read', 'jana.mcp.tasks.write']);
    dvT('PRAZO');
    dvSess($u)->patch('/forja/roadmap-gantt/tasks/DV-PRAZO/schedule', ['due_date' => '2027-03-10'])->assertSessionHasNoErrors();

    expect(McpTaskEvent::where('task_id', 'DV-PRAZO')->pluck('author')->unique()->all())->toBe([$u->username]);
});

it('UC-DEV-08 — um projeto tem um ciclo ativo só', function () {
    $p = McpProject::firstOrCreate(['key' => 'DVCIC'], ['name' => 'Dv', 'status' => 'active']);
    $this->actingAs(dvUser(['superadmin', 'jana.mcp.cycles.manage']));
    Recursos::gravar('um_ciclo_ativo', true);
    $criar = fn (string $key, string $status) => (string) app(CyclesCreateTool::class)->handle(new \Laravel\Mcp\Request([
        'project' => 'DVCIC', 'key' => $key, 'name' => $key, 'end_date' => now()->addDays(14)->toDateString(), 'status' => $status,
    ]))->content();

    expect($criar('C-1', 'active'))->toContain('criado')
        ->and($criar('C-2', 'active'))->toContain('já tem o cycle C-1 ativo')
        ->and($criar('C-2', 'planning'))->toContain('criado');
    expect(McpCycle::where('project_id', $p->id)->where('status', 'active')->pluck('key')->all())->toBe(['C-1']);
});

it('UC-DEV-09 — a tarefa principal só termina com as subtarefas terminadas', function () {
    Recursos::gravar('subtarefas_primeiro', true);
    $s = app(TaskCrudService::class);
    $mae = dvT('MAE', ['status' => 'review']);
    dvT('FILHA', ['parent_task_id' => $mae->id, 'status' => 'review']);
    dvT('CANCELADA', ['parent_task_id' => $mae->id, 'status' => 'cancelled']);

    expect(fn () => $s->update('DV-MAE', ['status' => 'done'], 'a'))->toThrow(RuntimeException::class, 'Falta 1 subtarefa');
    expect(dvSituacao('MAE'))->toBe('review');
    $s->update('DV-FILHA', ['status' => 'done'], 'a');
    $s->update('DV-MAE', ['status' => 'done'], 'a');
    expect(dvSituacao('MAE'))->toBe('done');
});

it('UC-DEV-10 — prioridade ou tipo que não existe é recusado e não apaga o que havia', function (string $campo, string $valor) {
    dvT('VALOR', ['priority' => 'p1', 'type' => 'bug']);
    expect(fn () => app(TaskCrudService::class)->update('DV-VALOR', [$campo => $valor], 'a'))->toThrow(RuntimeException::class);
    expect((array) DB::table('mcp_tasks')->where('task_id', 'DV-VALOR')->first(['priority', 'type']))->toBe(['priority' => 'p1', 'type' => 'bug']);
})->with([['priority', 'urgente'], ['type', 'defeito']]);

it('UC-DEV-11 — regra nova nasce desligada, e cada uma liga e desliga sozinha', function () {
    foreach (array_keys(Recursos::CATALOGO) as $r) {
        expect(Recursos::ligado($r))->toBeFalse();
    }
    Recursos::gravar('so_dono_decide', true);
    Recursos::gravar('um_ciclo_ativo', true);
    Recursos::gravar('so_dono_decide', false);
    expect(Recursos::todos())->toBe(['um_ciclo_ativo' => true])
        ->and(fn () => Recursos::gravar('inventado', true))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Recursos::gravar('um_ciclo_ativo', [99]))->toThrow(InvalidArgumentException::class);

    // Desligada: quem é da equipe segue aprovando, como hoje.
    dvT('HOJE', ['status' => McpTask::AWAITING_HUMAN]);
    dvSess(dvUser(['jana.mcp.usage.all']))->postJson('/forja/aprovacoes/DV-HOJE/decidir', ['destino' => 'todo'])->assertOk();
});
