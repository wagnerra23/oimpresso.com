<?php

declare(strict_types=1);
// @covers-us US-FORJA-030

use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\Support\Errors\Audience;
use App\Support\Errors\Classification;
use App\Support\Errors\ErrorGrouper;
use App\Support\Errors\Severity;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Forja\Services\Desenvolvimento\Defeitos;
use Modules\Forja\Services\Desenvolvimento\RegrasProntas;
use Modules\Jana\Entities\Mcp\McpCycle;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Entities\Mcp\McpToken;
use Modules\Jana\Services\TaskRegistry\RegrasDaTarefa;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;

require_once __DIR__ . '/../Support/desenvolvimento.php';

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** As regras da equipe valem por qualquer porta: quadro, linha do tempo, mesa, Claude, GitHub e rotina da noite. */
beforeEach(fn () => dvPreparar('tarefa_na_tela'));

function dvPorta(User $quem, string $url, array $corpo = [], string $metodo = 'POST'): TestResponse
{
    return dvSess($quem)->json($metodo, $url, $corpo);
}

/** @param  list<string>  $papeis */
function dvPapel(array $papeis): User
{
    $u = dvEquipe(['jana.mcp.tasks.read', 'jana.mcp.tasks.write']);
    DB::table('forja_dev_pessoas')->insert(['user_id' => $u->id, 'papeis' => json_encode($papeis)]);

    return $u;
}

it('UC-DEV-140 — quem só vê não muda nada por nenhuma porta, e quem faz não decide', function () {
    dvT('PV', ['status' => 'todo']);
    dvT('PD', ['status' => McpTask::AWAITING_HUMAN]);
    [$ve, $faz, $decide] = [dvPapel([]), dvPapel(['fazer']), dvPapel(['fazer', 'decidir'])];
    Recursos::gravar('papeis', true);

    foreach ([$ve, $faz] as $quem) {
        dvPorta($quem, '/forja/aprovacoes/DV-PD/decidir', ['destino' => 'todo'])->assertUnprocessable();
        dvPorta($quem, '/forja/roadmap-gantt/tasks/DV-PV/schedule', ['due_date' => '2027-03-10'], 'PATCH')->assertUnprocessable()->assertJsonValidationErrors('due_date');
    }
    dvPorta($ve, '/team-mcp/tasks/DV-PV/status', ['status' => 'doing'], 'PATCH')->assertUnprocessable()->assertJson(['error' => 'Seu papel na equipe é só ver.']);
    // O Claude da pessoa entra pelo mesmo serviço, com ela logada.
    $this->actingAs($ve);
    foreach ([
        fn () => app(TaskCrudService::class)->update('DV-PV', ['title' => 'Outro'], $ve->username),
        fn () => app(TaskCrudService::class)->comment('DV-PV', 'Oi', $ve->username),
        fn () => app(TaskCrudService::class)->create(['project' => 'DEV', 'title' => 'Nova', 'author' => $ve->username]),
    ] as $porta) {
        expect($porta)->toThrow(RuntimeException::class, 'só ver');
    }
    expect(McpTask::where('task_id', 'DV-PV')->first(['status', 'due_date', 'title'])->toArray())->toMatchArray(['status' => 'todo', 'due_date' => null, 'title' => 'Tarefa PV'])
        ->and(dvSituacao('PD'))->toBe(McpTask::AWAITING_HUMAN);

    dvPorta($faz, '/team-mcp/tasks/DV-PV/status', ['status' => 'doing'], 'PATCH')->assertOk();
    dvPorta($decide, '/forja/roadmap-gantt/tasks/DV-PV/schedule', ['due_date' => '2027-03-10'], 'PATCH')->assertRedirect();
    dvPorta($decide, '/forja/aprovacoes/DV-PD/decidir', ['destino' => 'todo'])->assertOk();
    // Desligada, vale só a permissão, como antes.
    Recursos::gravar('papeis', false);
    dvPorta($ve, '/team-mcp/tasks/DV-PD/status', ['status' => 'doing'], 'PATCH')->assertOk();
});

it('UC-DEV-140 — a regra pronta muda a prioridade mesmo quando quem mexeu na tarefa não decide prioridade', function () {
    Recursos::gravar('papeis', true);
    $faz = dvPapel(['fazer']);
    dvT('RP');
    app(RegrasProntas::class)->gravar(null, ['nome' => 'Sobe', 'situacao' => 'doing', 'acao' => 'prioridade', 'valor' => 'p0', 'ligada' => true], dvDono());
    $this->actingAs($faz);
    McpTask::where('task_id', 'DV-RP')->update(['status' => 'doing']);
    app(RegrasProntas::class)->aplicar(McpTask::where('task_id', 'DV-RP')->first());
    expect(McpTask::where('task_id', 'DV-RP')->value('priority'))->toBe('p0');
});

it('UC-DEV-141 — o código juntado não termina tarefa sensível sem as aprovações nem a principal com subtarefa aberta', function () {
    dvT('81', ['status' => 'doing']);
    $mae = dvT('82', ['status' => 'doing']);
    dvT('83', ['parent_task_id' => $mae->id]);
    dvT('84', ['status' => 'doing']);
    Recursos::gravar('duas_aprovacoes', true);
    Recursos::gravar('subtarefas_primeiro', true);
    dvPorta(dvEquipe(), '/forja/tarefas/DV-81', ['sensivel' => true])->assertOk();
    app('auth')->forgetGuards();

    dvPr('fix: um (DV-81), outro (DV-82) e o comum (DV-84)');
    expect([dvSituacao('81'), dvSituacao('82'), dvSituacao('84')])->toBe(['review', 'review', 'done'])
        ->and(DB::table('mcp_task_events')->where('task_id', 'DV-81')->where('to_value', 'review')->value('note'))->toContain('faltam 2 aprovações')
        ->and(DB::table('mcp_task_events')->where('task_id', 'DV-82')->where('to_value', 'review')->value('note'))->toContain('Falta 1 subtarefa');
    // O commit direto no main também não.
    app(Modules\Jana\Services\TaskRegistry\GitTaskLinkerService::class)->handlePushEvent(['ref' => 'refs/heads/main', 'commits' => [['id' => str_repeat('c', 40), 'message' => 'fix (DV-81) (DV-82)', 'author' => ['name' => 'x']]]]);
    expect([dvSituacao('81'), dvSituacao('82')])->toBe(['review', 'review']);
    // Terminada a subtarefa, o próximo merge leva a principal.
    McpTask::where('task_id', 'DV-83')->update(['status' => 'done']);
    dvPr('fix: resto (DV-82)');
    expect(dvSituacao('82'))->toBe('done');
});

it('UC-DEV-142 — uma pessoa sozinha não desmarca a mudança sensível, e reescrever a tarefa zera os sins', function () {
    Recursos::gravar('duas_aprovacoes', true);
    [$a, $b] = [dvEquipe(), dvEquipe()];
    dvT('SX', ['status' => 'review', 'description' => 'Trocar a senha do banco']);
    dvPorta($a, '/forja/tarefas/DV-SX', ['sensivel' => true])->assertOk();
    dvPorta($a, '/forja/tarefas/DV-SX', ['sensivel' => false])->assertUnprocessable()->assertJsonPath('msg', 'Mudança sensível: só dá para desmarcar com as duas aprovações.');
    dvPorta($a, '/forja/tarefas/DV-SX/aprovar')->assertOk();
    dvPorta($b, '/forja/tarefas/DV-SX/aprovar')->assertOk();
    dvPorta($a, '/forja/tarefas/DV-SX', ['description' => 'Apagar a base', 'vistos' => ['description' => 'Trocar a senha do banco']])->assertOk();
    expect(DB::table('mcp_task_aprovacoes')->where('task_id', 'DV-SX')->count())->toBe(0);
    dvPorta($a, '/forja/tarefas/DV-SX/conferir')->assertUnprocessable();
    dvPorta($a, '/forja/tarefas/DV-SX/aprovar')->assertOk();
    dvPorta($b, '/forja/tarefas/DV-SX/aprovar')->assertOk();
    dvPorta($a, '/forja/tarefas/DV-SX', ['sensivel' => false])->assertOk();
});

it('UC-DEV-143 — a chave de programa segue o login da pessoa quando a regra está ligada', function (array $campos, bool $semARegra) {
    config(['copiloto.mcp.auth_cache_ttl' => 0, 'copiloto.mcp.token_cache_ttl' => 0]);
    $u = dvUser(['jana.mcp.use', 'jana.mcp.usage.all', 'jana.mcp.tasks.read']);
    $chave = collect(McpToken::gerar($u->id, 'teste'))->first(fn ($v) => is_string($v) && str_starts_with($v, 'mcp_'));
    $pedir = fn () => $this->getJson('/api/mcp/health/auth', ['Authorization' => "Bearer {$chave}"]);
    $pedir()->assertOk();
    DB::table('users')->where('id', $u->id)->update($campos);
    $pedir()->assertStatus($semARegra ? 200 : 401); // pessoa inativa já não entra, com ou sem a regra
    Recursos::gravar('acesso_por_programa', true);
    $pedir()->assertUnauthorized();
    DB::table('users')->where('id', $u->id)->update(['allow_login' => 1, 'status' => 'active']);
    $pedir()->assertOk();
})->with(['login desligado' => [['allow_login' => 0], true], 'pessoa inativa' => [['status' => 'inactive'], false]]);

it('UC-DEV-144 — reconhece senha e chave nos formatos comuns, e deixa passar o texto comum', function (string $texto, bool $segredo) {
    expect(RegrasDaTarefa::temSegredo($texto))->toBe($segredo);
})->with(fn () => [
    ['DB_PASSWORD=minhasenhasecreta', true], ['A senha: Florianopolis!', true], ['senha do servidor: Abc123xyz', true], ['senha Abc12345', true], ['A Senha do wi-fi: Casa2024', true],
    ['AIza' . str_repeat('aB3', 12), true], ['AKIA' . 'IOSFODNN7ABCDEFG', true], ['aws_secret_access_key = ' . 'wJalrXUtnFEMI/K7MDENG/' . 'bPxRfiCYzzzzzzKEYa', true],
    ['xoxb-' . '123456789012-abcdefghij', true], ['Authorization: Bearer ' . str_repeat('ab12', 6), true], ['mysql://root:' . 'segredo@10.0.0.1/db', true], ['senha é 123456', true],
    ['senha do banco Kiwi2024', true], ['a senha nova do servidor de teste Kiwi2024 já vale', true], ['pass=Kiwi2024', true], ['pwd: Kiwi2024', true], ['client_' . 'secret=abcDEF123456', true],
    ['{"pass' . 'word": "Kiwi2024"}', true], ["'tok" . "en' = 'a1b2c3d4'", true],
    ['A senha do Office365 não abre', false], ['A senha do cliente não entra no Windows2019', false], ['O limite max_tokens: 100000 não basta', false], ['bypass: 12 de 12 testes', false],
    ['senha: incorreta', false], ['DB_PASSWORD=', false], ['DB_PASSWORD=${SENHA}', false], ['senha errada 3 vezes', false], ['A tela de senha mostra erro: "Senha inválida."', false],
    ['http://localhost:8000/a@b', false], ['ver Modules/Forja/Services/Desenvolvimento/Horas.php linha 40', false], ['commit 6a4737ffd0a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5', false], ['O campo senha: precisa de 8 letras', false],
]);

it('UC-DEV-145 — duas pessoas no mesmo texto: a segunda é avisada, e o texto trocado fica inteiro no histórico', function () {
    $longo = str_repeat('Passo a passo da nota. ', 60);
    dvT('TX', ['description' => $longo]);
    [$ana, $rui] = [dvEquipe(), dvEquipe()];
    $visto = dvPorta($ana, '/forja/tarefas/DV-TX', metodo: 'GET')->json('tarefa.detalhes');
    dvPorta($ana, '/forja/tarefas/DV-TX', ['description' => 'Texto da Ana', 'vistos' => ['description' => $visto]])->assertOk();
    expect(dvPorta($rui, '/forja/tarefas/DV-TX', ['description' => 'Texto do Rui', 'vistos' => ['description' => $visto]])->assertUnprocessable()->json('msg'))->toContain(trim("{$ana->first_name} {$ana->last_name}") . ' mudou')->toContain('Detalhes');
    dvPorta($rui, '/forja/tarefas/DV-TX', ['description' => 'Texto do Rui'])->assertUnprocessable(); // sem dizer o que leu, também não
    expect(McpTask::where('task_id', 'DV-TX')->value('description'))->toBe('Texto da Ana');

    dvPorta($rui, '/forja/tarefas/DV-TX', ['priority' => 'p1', 'vistos' => ['priority' => 'p2']])->assertOk();
    $h = collect(dvPorta($rui, '/forja/tarefas/DV-TX', metodo: 'GET')->json('tarefa.historico'));
    expect($h->firstWhere('campo', 'Detalhes')['texto_antes'])->toBe($longo)
        ->and($h->firstWhere('campo', 'Prioridade'))->toMatchArray(['from_value' => 'p2', 'to_value' => 'p1', 'author' => trim("{$rui->first_name} {$rui->last_name}")]);
});

it('UC-DEV-145 — a dependência nova não apaga a que outra pessoa pôs no meio do caminho', function () {
    $eu = dvEquipe();
    foreach (['DA', 'DB', 'DC'] as $t) {
        dvT($t);
    }
    // Outra pessoa grava entre a leitura e a gravação desta.
    $feito = false;
    DB::listen(function ($q) use (&$feito): void {
        if (! $feito && str_contains($q->sql, 'from `mcp_tasks`') && in_array('DV-DC', $q->bindings, true)) {
            $feito = true;
            DB::table('mcp_tasks')->where('task_id', 'DV-DA')->update(['blocked_by' => json_encode(['DV-DB'])]);
        }
    });
    dvPorta($eu, '/forja/tarefas/DV-DA/depender', ['de' => 'DV-DC'])->assertOk();
    expect($feito)->toBeTrue()->and(McpTask::where('task_id', 'DV-DA')->first()->blocked_by)->toBe(['DV-DB', 'DV-DC']);
});

it('UC-DEV-146 — quem fez não confere, nem sem nome na tarefa nem tirando o próprio nome', function () {
    Recursos::gravar('conferencia', true);
    [$faz, $outra] = [dvEquipe(), dvEquipe()];
    dvT('SD');
    $id = 'DV-SD';
    $mudar = fn (User $u, array $c) => dvPorta($u, "/forja/tarefas/{$id}", $c);
    $mudar($faz, ['status' => 'doing'])->assertOk();
    $mudar($faz, ['como_testado' => 'Emiti e saiu certo.'])->assertOk();
    $mudar($faz, ['status' => 'review'])->assertOk();
    dvPorta($faz, "/forja/tarefas/{$id}/conferir")->assertUnprocessable()->assertJsonPath('msg', 'Outra pessoa precisa conferir antes de terminar.');
    $mudar($faz, ['owner' => $faz->username])->assertOk();
    $mudar($faz, ['owner' => null])->assertOk();
    dvPorta($faz, "/forja/tarefas/{$id}/conferir")->assertUnprocessable();
    dvPorta($outra, "/forja/tarefas/{$id}/conferir")->assertOk();
    expect(dvSituacao('SD'))->toBe('done');
    // Ninguém sabe quem fez: a tela pede o nome em vez de aceitar qualquer um.
    dvT('NS', ['status' => 'review', 'acceptance_ref' => 'x']);
    dvPorta($outra, '/forja/tarefas/DV-NS/conferir')->assertUnprocessable()->assertJsonPath('msg', 'Diga quem fez a tarefa antes de conferir.');
});

it('UC-DEV-147 — o erro que volta reabre e avisa mesmo com a pessoa no limite, e o resumo da semana sai', function () {
    Recursos::gravar('defeitos', true);
    Recursos::gravar('limite_andamento', true);
    Recursos::gravarAjustes(['limite_por_pessoa' => 1]);
    $faz = dvEquipe();
    $erro = fn () => app(ErrorGrouper::class)->record(new Classification(Severity::S1, Audience::CONSTRUTOR, 'app', sha1('dv147'), ''), ['exception' => 'App\\Exceptions\\Dv147', 'local' => 'Dv147.php:1']);
    $erro();
    $a = Defeitos::assinatura(['exception' => 'App\\Exceptions\\Dv147', 'local' => 'Dv147.php:1'], '');
    $id = app(Defeitos::class)->virarTarefa($a, $faz->username, $faz);
    McpTask::where('task_id', $id)->update(['status' => 'done', 'completed_at' => now()]);
    app(Defeitos::class)->cuidar();
    dvT('OC', ['status' => 'doing', 'owner' => $faz->username]);
    $this->travel(3)->hours();
    $erro();
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    expect(McpTask::where('task_id', $id)->value('status'))->toBe('doing')
        ->and(DB::table('mcp_inbox_notifications')->where('user_id', $faz->id)->where('body', "O defeito {$id} voltou")->count())->toBe(1);
});

it('UC-DEV-148 — a noite fecha o ciclo vencido levando toda a sobra para o próximo, e o próximo começa', function () {
    $projeto = (int) DB::table('mcp_jira_projects')->where('key', 'DEV')->value('id');
    $ciclo = fn (string $k, string $s, int $de, int $ate) => McpCycle::create(['project_id' => $projeto, 'key' => $k, 'name' => $k, 'start_date' => now()->addDays($de)->toDateString(), 'end_date' => now()->addDays($ate)->toDateString(), 'goal' => 'm', 'status' => $s]);
    [$um, $dois] = [$ciclo('DVN-1', 'active', -14, -1), $ciclo('DVN-2', 'planning', 0, 13)];
    foreach (['todo', 'doing', 'backlog', 'done', 'cancelled'] as $s) {
        dvT("N{$s}", ['cycle_id' => $um->id, 'project_id' => $projeto, 'status' => $s, 'estimate_h' => 2]);
    }
    Recursos::gravar('ciclos', true);
    Recursos::gravar('papeis', true);
    $this->artisan('jana:cycles:auto-close-expired --no-auto-create-next')->assertSuccessful();
    $r = $um->fresh()->retro;
    sort($r['sobra']);
    expect($um->fresh()->status)->toBe('closed')->and($dois->fresh()->status)->toBe('active')
        ->and([$r['entregues'], $r['sobraram'], $r['proximo'], $r['sobra']])->toBe([1, 3, $dois->id, ['DV-Nbacklog', 'DV-Ndoing', 'DV-Ntodo']])
        ->and(McpTask::where('cycle_id', $dois->id)->count())->toBe(3)
        ->and(McpTask::where('cycle_id', $um->id)->count())->toBe(2);
});

it('UC-DEV-149 — a planilha não traz a mesma tarefa duas vezes, nem a que saiu daqui, e respeita a pronta', function () {
    $dono = dvDono();
    $trazer = fn (string $csv) => dvSess($dono)->post('/forja/tarefas/planilha', ['arquivo' => UploadedFile::fake()->createWithContent('a.csv', $csv)], ['Accept' => 'application/json'])->assertOk()->json();
    $sem = "Título;Tipo\nTrocar o carimbo da nota;Task\nTrocar o carimbo do boleto;Task\n";
    expect($trazer($sem)['criadas'])->toBe(2)->and($trazer($sem))->toMatchArray(['criadas' => 0, 'repetidas' => 2]);

    McpTask::query()->whereNotIn('title', ['Trocar o carimbo da nota', 'Trocar o carimbo do boleto'])->delete();
    dvT('IDA', ['title' => '=soma(1)']);
    $nossa = dvSess($dono)->get('/forja/tarefas/planilha')->streamedContent();
    expect($trazer($nossa))->toMatchArray(['criadas' => 0, 'repetidas' => 3, 'recusadas' => []]);

    $r = $trazer("Issue key;Summary;Status;Resolved\nJ-1;Já feita;Done;10/02/2027\nJ-2;Andando;In Progress;\nJ-3;Estranha;Limbo;\n");
    expect([$r['criadas'], $r['recusadas']])->toBe([2, ['4' => 'não conheço a situação "Limbo"']]);
    $t = McpTask::where('title', 'Já feita')->sole();
    expect([$t->status, $t->completed_at->toDateString(), McpTask::where('title', 'Andando')->value('status')])->toBe(['done', '2027-02-10', 'doing']);
});

it('UC-DEV-150 — passar tarefa em andamento para quem está no limite é recusado', function () {
    Recursos::gravar('limite_andamento', true);
    Recursos::gravarAjustes(['limite_por_pessoa' => 1]);
    [$eu, $ela] = [dvEquipe(), dvEquipe()];
    dvT('G1', ['status' => 'doing', 'owner' => $ela->username]);
    dvT('G2', ['status' => 'doing', 'owner' => $eu->username]);
    dvT('G3', ['owner' => $eu->username]);
    expect(dvPorta($eu, '/forja/tarefas/DV-G2', ['owner' => $ela->username])->assertUnprocessable()->json('msg'))->toContain('o limite é 1');
    dvPorta($eu, '/forja/tarefas/DV-G3', ['owner' => $ela->username])->assertOk(); // ainda não começou
    dvPorta($eu, '/forja/tarefas/DV-G3', ['owner' => $eu->username])->assertOk();
    dvPorta($eu, '/forja/tarefas/DV-G2', ['owner' => null])->assertOk();
});

it('UC-DEV-151 — endereço com lixo no mês abre no mês de hoje, sem erro', function (string $url) {
    foreach (['defeitos', 'ciclos', 'versoes', 'novidades', 'horas', 'medidas'] as $r) {
        Recursos::gravar($r, true);
    }
    expect(dvSess(dvDono())->get($url)->getStatusCode())->toBeLessThan(500);
})->with(['/forja/desenvolvimento?aba=horas&mes[]=x', '/forja/desenvolvimento?mes[]=x', '/forja/desenvolvimento/horas/planilha?mes[]=x', '/forja/desenvolvimento?aba[]=x', '/forja/desenvolvimento/clientes/99/relatorio?mes[]=x']);
