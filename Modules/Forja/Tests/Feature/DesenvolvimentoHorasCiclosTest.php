<?php

declare(strict_types=1);
// @covers-us US-FORJA-030

use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Forja\Services\Desenvolvimento\Ciclos;
use Modules\Forja\Services\Desenvolvimento\Horas;
use Modules\Jana\Entities\Mcp\McpCycle;
use Modules\Jana\Entities\Mcp\McpCycleGoal;
use Modules\Jana\Entities\Mcp\McpTask;

require_once __DIR__ . '/../Support/desenvolvimento.php';

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Horas por cliente e ciclos de trabalho. O relógio fica parado numa quarta-feira. */
beforeEach(function () {
    dvPreparar('horas', 'ciclos');
    $this->travelTo('2027-03-17 10:00:00');
});

function dvAba(User $quem, string $url, array $corpo = [], string $como = 'postJson'): TestResponse
{
    return dvSess($quem)->{$como}("/forja/desenvolvimento{$url}", $corpo);
}

function dvHora(User $quem, int $minutos, array $mais = []): TestResponse
{
    return dvAba($quem, '/horas', $mais + ['minutos' => $minutos, 'dia' => '2027-03-16', 'cliente' => (int) test()->cliente->id]);
}

function dvPessoa(User $u, array $ficha): void
{
    DB::table('forja_dev_pessoas')->updateOrInsert(['user_id' => $u->id], $ficha);
}

it('UC-DEV-70 — lança horas da tarefa e vê o mês por cliente, separando o que se cobra', function () {
    $eu = dvEquipe();
    dvT('HR');
    dvHora($eu, 90, ['tarefa' => 'DV-HR', 'nota' => 'Saldo na venda'])->assertOk();
    dvHora($eu, 30, ['cobra' => false])->assertOk();
    dvAba($eu, '/horas', ['minutos' => 60, 'dia' => '2027-03-16'])->assertOk(); // sem cliente = interno, nunca se cobra
    $m = collect(app(Horas::class)->porCliente('2027-03', $eu))->keyBy('id');
    expect([$m[$this->cliente->id]['cobra'], $m[$this->cliente->id]['nao_cobra']])->toBe([90, 30])
        ->and([$m[$this->equipe->id]['cliente'], $m[$this->equipe->id]['cobra'], $m[$this->equipe->id]['nao_cobra']])->toBe(['Trabalho interno', 0, 60])
        ->and($m[$this->cliente->id]['custo'])->toBeNull();

    dvHora($eu, 0)->assertUnprocessable();
    dvHora($eu, 1400)->assertUnprocessable()->assertJsonPath('msg', 'O dia tem 24 horas. Confira o tempo lançado.');
    dvHora($eu, 60, ['dia' => '2027-03-18'])->assertUnprocessable();
    dvHora($eu, 60, ['tarefa' => 'NAO-EXISTE'])->assertUnprocessable();
});

it('UC-DEV-71 — cada um corrige e apaga só o próprio lançamento', function () {
    [$eu, $outra] = [dvEquipe(), dvEquipe()];
    $id = dvHora($eu, 60)->json('id');
    $novo = ['minutos' => 45, 'dia' => '2027-03-16', 'cliente' => (int) $this->cliente->id];
    dvAba($outra, "/horas/{$id}", $novo)->assertUnprocessable()->assertJsonPath('msg', 'Só dá para mudar as suas próprias horas.');
    dvAba($outra, "/horas/{$id}", [], 'deleteJson')->assertUnprocessable();
    dvAba($eu, "/horas/{$id}", $novo)->assertOk();
    expect(DB::table('forja_dev_horas')->where('id', $id)->value('minutos'))->toBe(45);
    dvAba($eu, "/horas/{$id}", [], 'deleteJson')->assertOk();
    expect(DB::table('forja_dev_horas')->where('id', $id)->exists())->toBeFalse();
});

it('UC-DEV-72 — outra pessoa aprova as horas; devolvida e corrigida, volta para aprovar', function () {
    [$eu, $chefe] = [dvEquipe(), dvEquipe()];
    $id = dvHora($eu, 60)->json('id');
    dvAba($eu, '/horas/decidir', ['ids' => [$id], 'aprova' => true])->assertUnprocessable()->assertJsonPath('msg', 'Outra pessoa aprova as suas horas.');
    dvAba($chefe, '/horas/decidir', ['ids' => [$id], 'aprova' => false])->assertUnprocessable();
    dvAba($chefe, '/horas/decidir', ['ids' => [$id], 'aprova' => false, 'motivo' => 'Foi outra tarefa'])->assertOk();
    expect(DB::table('forja_dev_horas')->find($id)->situacao)->toBe('devolvida');
    dvAba($eu, "/horas/{$id}", ['minutos' => 50, 'dia' => '2027-03-16', 'cliente' => (int) $this->cliente->id])->assertOk();
    dvAba($chefe, '/horas/decidir', ['ids' => [$id], 'aprova' => true])->assertOk();
    expect((array) DB::table('forja_dev_horas')->where('id', $id)->first(['situacao', 'decidida_por', 'minutos']))->toBe(['situacao' => 'aprovada', 'decidida_por' => $chefe->id, 'minutos' => 50]);
});

it('UC-DEV-73 — mês fechado não aceita mudança nenhuma, e reabrir fica escrito com quem e por quê', function () {
    [$eu, $chefe] = [dvEquipe(), dvEquipe()];
    $id = dvHora($eu, 60)->json('id');
    dvAba($chefe, '/horas/mes/2027-03')->assertUnprocessable()->assertJsonPath('msg', 'Falta aprovar 1 lançamento deste mês.');
    dvAba($chefe, '/horas/decidir', ['ids' => [$id], 'aprova' => true])->assertOk();
    dvAba($chefe, '/horas/mes/2027-03')->assertOk();

    dvHora($eu, 10)->assertUnprocessable()->assertJsonPath('msg', 'Este mês está fechado.');
    dvAba($eu, "/horas/{$id}", ['minutos' => 5, 'dia' => '2027-03-16'])->assertUnprocessable();
    dvAba($eu, "/horas/{$id}", [], 'deleteJson')->assertUnprocessable();
    // Nem trazer hora de outro mês para dentro dele.
    $abril = dvAba($eu, '/horas', ['minutos' => 10, 'dia' => '2027-02-10'])->json('id');
    dvAba($eu, "/horas/{$abril}", ['minutos' => 10, 'dia' => '2027-03-10'])->assertUnprocessable();

    dvAba($chefe, '/horas/mes/2027-03', ['reabrir' => true, 'motivo' => 'Faltou um dia'])->assertUnprocessable(); // só o dono
    dvAba(dvDono(), '/horas/mes/2027-03', ['reabrir' => true])->assertUnprocessable();
    dvAba($dono = dvDono(), '/horas/mes/2027-03', ['reabrir' => true, 'motivo' => 'Faltou um dia'])->assertOk();
    dvHora($eu, 10)->assertOk();
    expect(app(Horas::class)->atos('2027-03')->pluck('acao')->all())->toBe(['reaberto', 'fechado'])
        ->and(DB::table('forja_dev_meses')->where('acao', 'reaberto')->first()->user_id)->toBe($dono->id);
});

it('UC-DEV-74 — o pacote de horas do contrato mostra o saldo e avisa ao chegar a 80%', function () {
    $eu = dvEquipe();
    dvAba($eu, "/contratos/{$this->cliente->id}", ['minutos_mes' => 600])->assertOk();
    $linha = fn () => collect(app(Horas::class)->porCliente('2027-03', $eu))->firstWhere('id', $this->cliente->id);
    dvHora($eu, 479)->assertOk();
    expect([$linha()['saldo'], $linha()['aviso']])->toBe([121, false]);
    dvHora($eu, 1)->assertOk();
    expect([$linha()['saldo'], $linha()['usado_pct'], $linha()['aviso']])->toBe([120, 80, true]);
    // O que não se cobra não gasta o pacote.
    dvHora($eu, 100, ['cobra' => false])->assertOk();
    expect($linha()['saldo'])->toBe(120);
});

it('UC-DEV-75 — custo da hora e valor do contrato: só o dono vê e muda', function () {
    [$eu, $dono] = [dvEquipe(), dvDono()];
    dvPessoa($eu, ['custo_hora' => 40]);
    dvHora($eu, 90)->assertOk();
    $de = fn (User $q) => collect(app(Horas::class)->porCliente('2027-03', $q))->firstWhere('id', $this->cliente->id)['custo'];
    expect($de($dono))->toBe(60.0)->and($de($eu))->toBeNull();
    dvAba($eu, "/contratos/{$this->cliente->id}", ['valor_mes' => 1000])->assertUnprocessable();
    dvAba($dono, "/contratos/{$this->cliente->id}", ['valor_mes' => 1234])->assertOk();
    $lista = app(Modules\Forja\Services\Desenvolvimento\Contratos::class);
    expect(json_encode($lista->lista($eu)))->not->toContain('1234')->and(json_encode($lista->lista($dono)))->toContain('1234');
    dvAba($eu, "/ajustes/pessoas/{$eu->id}", ['custo_hora' => 1])->assertForbidden();
});

it('UC-DEV-76 — leva as horas do cliente para planilha, em horas e com vírgula', function () {
    $eu = dvEquipe();
    dvHora($eu, 90, ['nota' => 'Ajuste no saldo'])->assertOk();
    dvAba($eu, '/horas', ['minutos' => 60, 'dia' => '2027-03-15', 'nota' => 'Reunião interna'])->assertOk();
    $csv = dvSess($eu)->get("/forja/desenvolvimento/horas/planilha?mes=2027-03&cliente={$this->cliente->id}")->assertOk()->streamedContent();
    expect($csv)->toContain('16/03/2027')->toContain('"Ajuste no saldo"')->toContain(';1,5;Sim;')->not->toContain('Reunião interna');
});

it('UC-DEV-77 — compara o previsto com o feito', function () {
    $eu = dvEquipe();
    dvT('PF', ['estimate_h' => 2, 'status' => 'done', 'completed_at' => now()]);
    dvHora($eu, 180, ['tarefa' => 'DV-PF'])->assertOk();
    $p = app(Horas::class)->previstoEFeito(now()->toImmutable()->startOfMonth(), now()->toImmutable()->endOfMonth());
    expect(collect($p['tarefas'])->firstWhere('id', 'DV-PF'))->toBe(['id' => 'DV-PF', 'titulo' => 'Tarefa PF', 'previsto' => 2.0, 'feito' => 3.0]);
});

it('UC-DEV-80 — abre o ciclo com meta, escolhe o que entra e vê se cabe, com folga e fim de semana descontados', function () {
    [$a, $b] = [dvEquipe(), dvEquipe()];
    dvPessoa($a, ['horas_semana' => 40]);
    dvPessoa($b, ['horas_semana' => 20]);
    // Duas semanas: 10 dias úteis. B sai de folga 5 deles.
    DB::table('forja_dev_ausencias')->insert(['user_id' => $b->id, 'de' => '2027-03-20', 'ate' => '2027-03-26']);
    $id = dvAba($a, '/ciclos', ['nome' => 'Ciclo de março', 'de' => '2027-03-15', 'ate' => '2027-03-28', 'meta' => 'Cobrança sem erro', 'metas' => ['Zerar os defeitos da cobrança', '']])->assertOk()->json('id');
    dvT('C1', ['estimate_h' => 60]);
    dvT('C2', ['estimate_h' => 40]);
    dvT('C3');
    dvAba($a, "/ciclos/{$id}/tarefas", ['ids' => ['DV-C1', 'DV-C2', 'DV-C3'], 'entra' => true])->assertOk();
    $p = app(Ciclos::class)->painel($id);
    // 80 h de A + 20 h de B (5 dos 10 dias).
    expect([$p['cabe'], $p['previsto'], $p['passa'], $p['sem_previsao'], count($p['metas'])])->toBe([100.0, 100.0, false, 1, 1]);
    McpTask::where('task_id', 'DV-C3')->update(['estimate_h' => 1]);
    expect(app(Ciclos::class)->painel($id)['passa'])->toBeTrue();
    dvAba($a, '/ciclos', ['nome' => 'Ao contrário', 'de' => '2027-04-10', 'ate' => '2027-04-01', 'meta' => 'x'])->assertUnprocessable();
});

it('UC-DEV-81 — um ciclo ativo por equipe: o segundo espera, e começa quando o primeiro fecha levando o que sobrou', function () {
    $eu = dvEquipe();
    $abrir = fn (string $n, string $de, string $ate) => dvAba($eu, '/ciclos', ['nome' => $n, 'de' => $de, 'ate' => $ate, 'meta' => 'm'])->assertOk()->json('id');
    $um = $abrir('Um', '2027-03-08', '2027-03-19');
    $dois = $abrir('Dois', '2027-03-22', '2027-04-02');
    expect(McpCycle::find($um)->status)->toBe('active')->and(McpCycle::find($dois)->status)->toBe('planning');
    dvT('S1', ['cycle_id' => $um, 'status' => 'done', 'estimate_h' => 5, 'completed_at' => now()]);
    dvT('S2', ['cycle_id' => $um, 'status' => 'doing']);
    dvT('S3', ['cycle_id' => $um, 'status' => 'cancelled']);
    expect(dvAba($eu, "/ciclos/{$um}/fechar", ['proximo' => $dois, 'bom' => 'Combinar antes ajudou'])->assertOk()->json('msg'))->toBe('Ciclo fechado: 1 entregues, 1 foram para o próximo.');
    expect(McpTask::where('task_id', 'DV-S2')->value('cycle_id'))->toBe($dois)
        ->and(McpTask::where('task_id', 'DV-S1')->value('cycle_id'))->toBe($um)
        ->and(McpCycle::find($dois)->status)->toBe('active')
        ->and(McpCycle::find($um)->retro['sobra'])->toBe(['DV-S2'])
        ->and(DB::table('mcp_task_events')->where('task_id', 'DV-S2')->where('to_value', (string) $dois)->value('author'))->toBe($eu->username);
    dvAba($eu, "/ciclos/{$um}/fechar")->assertUnprocessable();
    // O ritmo é a média dos fechados.
    expect(app(Ciclos::class)->ritmo((int) McpCycle::find($um)->project_id, 1))->toMatchArray(['tarefas' => 1.0, 'horas' => 5.0]);
});

it('UC-DEV-82 — vê quanto falta no ciclo dia a dia, sem inventar os dias que não chegaram', function () {
    $eu = dvEquipe();
    $id = dvAba($eu, '/ciclos', ['nome' => 'D', 'de' => '2027-03-15', 'ate' => '2027-03-19', 'meta' => 'm'])->json('id');
    dvT('D1', ['cycle_id' => $id, 'status' => 'done', 'completed_at' => '2027-03-15 17:00:00']);
    dvT('D2', ['cycle_id' => $id, 'status' => 'done', 'completed_at' => '2027-03-17 09:00:00']);
    dvT('D3', ['cycle_id' => $id]);
    dvT('D4', ['cycle_id' => $id]);
    $dias = app(Ciclos::class)->painel($id)['dias'];
    expect(array_column($dias, 'faltam'))->toBe([3, 3, 2, null, null])->and(end($dias)['ideal'])->toEqual(0);
});

it('UC-DEV-83 — a meta do ciclo mostra o progresso das tarefas ligadas a ela', function () {
    $eu = dvEquipe();
    $id = dvAba($eu, '/ciclos', ['nome' => 'M', 'de' => '2027-03-15', 'ate' => '2027-03-26', 'meta' => 'm', 'metas' => ['Nota sem erro']])->json('id');
    $meta = (int) McpCycleGoal::where('cycle_id', $id)->value('id');
    dvT('M1', ['cycle_id' => $id, 'status' => 'done', 'completed_at' => now()]);
    dvT('M2', ['cycle_id' => $id]);
    dvT('M3');
    foreach (['DV-M1', 'DV-M2'] as $t) {
        dvAba($eu, '/metas/ligar', ['tarefa' => $t, 'meta' => $meta])->assertOk();
    }
    dvAba($eu, '/metas/ligar', ['tarefa' => 'DV-M3', 'meta' => $meta])->assertUnprocessable(); // de fora do ciclo
    expect(app(Ciclos::class)->painel($id)['metas'][0])->toMatchArray(['tarefas' => 2, 'prontas' => 1]);
    dvAba($eu, "/metas/{$meta}", ['situacao' => 'done', 'resultado' => 'Zero erros'])->assertOk();
    expect(McpCycleGoal::find($meta)->achieved_value)->toBe('Zero erros');
});

it('UC-DEV-84 — parte do ciclo fica para manutenção, e a tela diz quanto foi usado', function () {
    $eu = dvEquipe();
    dvPessoa($eu, ['horas_semana' => 40]);
    Recursos::gravarAjustes(['manutencao_pct' => 25]);
    Recursos::gravar('tarefa_na_tela', true);
    $id = dvAba($eu, '/ciclos', ['nome' => 'R', 'de' => '2027-03-15', 'ate' => '2027-03-19', 'meta' => 'm'])->json('id');
    dvT('R1', ['cycle_id' => $id, 'estimate_h' => 6]);
    dvT('R2', ['cycle_id' => $id, 'estimate_h' => 9]);
    dvSess($eu)->postJson('/forja/tarefas/DV-R1', ['manutencao' => true])->assertOk();
    expect(app(Ciclos::class)->painel($id)['manutencao'])->toBe(['reservado' => 10.0, 'usado' => 6.0]);
});

it('UC-DEV-85 — cada equipe tem as próprias pessoas e o próprio ciclo', function () {
    $dono = dvDono();
    [$a, $b] = [dvEquipe(), dvEquipe()];
    $p2 = (string) DB::table('mcp_jira_projects')->where('key', '!=', 'DEV')->value('key');
    dvAba($dono, '/ajustes/equipes', ['nome' => 'Online', 'projetos' => ['DEV']])->assertOk();
    dvAba($dono, '/ajustes/equipes', ['nome' => 'Online'])->assertUnprocessable();
    $equipe = (int) DB::table('forja_dev_equipes')->where('nome', 'Online')->value('id');
    dvAba($dono, "/ajustes/pessoas/{$a->id}", ['horas_semana' => 40, 'equipe_id' => $equipe])->assertOk();
    dvAba($dono, "/ajustes/pessoas/{$b->id}", ['horas_semana' => 40])->assertOk();
    $abrir = fn (string $p) => dvAba($a, '/ciclos', ['nome' => $p, 'de' => '2027-03-15', 'ate' => '2027-03-19', 'meta' => 'm', 'projeto' => $p])->assertOk()->json('id');
    [$x, $y] = [$abrir('DEV'), $abrir($p2)];
    expect(app(Ciclos::class)->painel($x)['cabe'])->toBe(40.0)->and(app(Ciclos::class)->painel($y)['cabe'])->toBe(80.0)
        ->and(McpCycle::find($y)->status)->toBe('active');
});
