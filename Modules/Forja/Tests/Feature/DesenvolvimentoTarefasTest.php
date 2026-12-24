<?php

declare(strict_types=1);
// @covers-us US-FORJA-030

use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Forja\Services\Desenvolvimento\Medidas;
use Modules\Forja\Services\Desenvolvimento\TarefasDaEquipe;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Entities\Mcp\McpTaskEvent;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;

require_once __DIR__ . '/../Support/desenvolvimento.php';

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** A tarefa na tela da Equipe: criar, mudar, conferir, ordenar e levar para planilha. */
beforeEach(fn () => dvPreparar('tarefa_na_tela'));

/** Como a gaveta: ao reescrever um texto, manda junto o que estava na tela (`vistos`). */
function dvTela(User $quem, string $url, array $corpo = []): TestResponse
{
    $textos = array_intersect(TarefasDaEquipe::TEXTOS, array_keys($corpo));
    if ($textos !== [] && ! isset($corpo['vistos']) && preg_match('#^/([A-Z0-9-]+)$#', $url, $m)) {
        $t = McpTask::where('task_id', $m[1])->first();
        $extras = (array) DB::table('mcp_task_extras')->where('task_id', $m[1])->first();
        $corpo['vistos'] = collect($textos)->mapWithKeys(fn (string $c): array => [$c => $extras[$c] ?? $t?->getAttribute($c)])->all();
    }

    return dvSess($quem)->postJson("/forja/tarefas{$url}", $corpo);
}

it('UC-DEV-20 — cria a tarefa pela tela, com tipo, prazo e quem faz; a pessoa escolhida é avisada', function () {
    $eu = dvEquipe();
    $ela = dvEquipe();
    $id = dvTela($eu, '', ['titulo' => 'Mostrar o saldo na venda', 'detalhes' => 'Perto do total', 'tipo' => 'bug', 'modulo' => 'Vendas', 'quem' => $ela->username, 'prioridade' => 'p1', 'prazo' => '2027-01-15'])
        ->assertOk()->json('id');

    $t = McpTask::where('task_id', $id)->firstOrFail();
    expect([$t->title, $t->type, $t->module, $t->owner, $t->priority, $t->due_date->toDateString(), $t->status])
        ->toBe(['Mostrar o saldo na venda', 'bug', 'Vendas', $ela->username, 'p1', '2027-01-15', 'todo'])
        ->and(McpTaskEvent::where('task_id', $id)->where('event_type', 'created')->value('author'))->toBe($eu->username)
        ->and(DB::table('mcp_inbox_notifications')->where('user_id', $ela->id)->where('type', 'assigned')->where('task_id', $id)->count())->toBe(1);

    dvTela($eu, '', ['titulo' => ''])->assertUnprocessable()->assertJsonPath('errors.titulo.0', 'Escreva o que precisa ser feito.');
    dvTela($eu, '', ['titulo' => 'De fora', 'quem' => dvUser([], $this->cliente)->username])->assertUnprocessable();
});

it('UC-DEV-21 — com a função desligada ou sem acesso à Equipe, nada responde', function () {
    dvT('X');
    dvSess(dvEquipe())->getJson('/forja/tarefas/DV-X')->assertOk();
    dvSess(dvUser([], $this->cliente))->getJson('/forja/tarefas/DV-X')->assertForbidden();
    Recursos::gravar('tarefa_na_tela', false);
    dvSess(dvEquipe())->getJson('/forja/tarefas/DV-X')->assertNotFound();
    dvTela(dvEquipe(), '', ['titulo' => 'Não cria'])->assertNotFound();
    expect(McpTask::where('title', 'Não cria')->exists())->toBeFalse();
});

it('UC-DEV-22 — muda situação, prioridade e prazo pela tela, e o histórico diz quem mudou, de quê para quê', function () {
    $eu = dvEquipe();
    dvT('H', ['due_date' => '2027-01-10 00:00:00']);
    dvTela($eu, '/DV-H', ['status' => 'doing', 'priority' => 'p0', 'due_date' => '2027-01-20'])->assertOk();
    // Caminho que o quadro não permite.
    dvTela($eu, '/DV-H', ['status' => 'done'])->assertUnprocessable();

    $h = McpTaskEvent::where('task_id', 'DV-H')->orderBy('id')->get(['from_value', 'to_value', 'author']);
    expect($h->map(fn ($e) => [$e->from_value, $e->to_value, $e->author])->all())->toContain(['todo', 'doing', $eu->username], ['p2', 'p0', $eu->username])
        ->and(dvSituacao('H'))->toBe('doing');
    $d = dvSess($eu)->getJson('/forja/tarefas/DV-H')->assertOk()->json('tarefa');
    expect($d['prazo'])->toBe('2027-01-20')->and($d['historico'])->toHaveCount(3)->and($d['pode_ir'])->toContain('review');
});

it('UC-DEV-23 — duas pessoas mudam campos diferentes ao mesmo tempo e nenhuma mudança se perde', function () {
    dvT('D');
    // As duas leram a tarefa antes de qualquer gravação; cada uma manda só o que mudou.
    $ana = dvEquipe();
    $rui = dvEquipe();
    dvTela($ana, '/DV-D', ['priority' => 'p1'])->assertOk();
    dvTela($rui, '/DV-D', ['title' => 'Título novo'])->assertOk();
    $t = McpTask::where('task_id', 'DV-D')->first();
    expect([$t->priority, $t->title])->toBe(['p1', 'Título novo']);
});

it('UC-DEV-24 — comenta pela tela, e a pessoa chamada pelo nome é avisada', function () {
    $ela = dvEquipe();
    dvT('C');
    dvTela(dvEquipe(), '/DV-C/comentar', ['texto' => "Olha isto, @{$ela->username}."])->assertOk();
    expect(dvSess($ela)->getJson('/forja/tarefas/DV-C')->json('tarefa.comentarios.0.body'))->toContain('Olha isto')
        ->and(DB::table('mcp_inbox_notifications')->where('user_id', $ela->id)->where('type', 'mention')->count())->toBe(1);
});

it('UC-DEV-25 — com a conferência ligada, só termina com o teste escrito e o olhar de outra pessoa', function () {
    Recursos::gravar('conferencia', true);
    $faz = dvEquipe();
    $confere = dvEquipe();
    dvT('Q', ['status' => 'review', 'owner' => $faz->username]);

    dvTela($confere, '/DV-Q/conferir')->assertUnprocessable()->assertJsonPath('msg', 'Escreva como foi testado antes de terminar.');
    dvTela($faz, '/DV-Q', ['como_testado' => 'Vendi com cliente devendo e o saldo apareceu.'])->assertOk();
    dvTela($faz, '/DV-Q/conferir')->assertUnprocessable()->assertJsonPath('msg', 'Outra pessoa precisa conferir antes de terminar.');
    // Pelo Claude ou por outro caminho, a mesma regra.
    expect(fn () => app(TaskCrudService::class)->update('DV-Q', ['status' => 'done'], $faz->username))->toThrow(RuntimeException::class);
    expect(dvSituacao('Q'))->toBe('review');

    dvTela($confere, '/DV-Q/devolver', ['motivo' => 'Faltou o caso do cliente novo'])->assertOk();
    expect(dvSituacao('Q'))->toBe('doing')
        ->and(dvSess($faz)->getJson('/forja/tarefas/DV-Q')->json('tarefa.extras.devolvida_motivo'))->toBe('Faltou o caso do cliente novo');

    dvTela($faz, '/DV-Q', ['status' => 'review'])->assertOk();
    dvTela($confere, '/DV-Q/conferir')->assertOk();
    expect(dvSituacao('Q'))->toBe('done');
    // O código juntado também espera a conferência.
    dvT('77', ['status' => 'doing']);
    dvPr('fix: outra coisa (DV-77)');
    expect(dvSituacao('77'))->toBe('review');
});

it('UC-DEV-26 — quem está no limite termina uma antes de começar outra', function () {
    Recursos::gravar('limite_andamento', true);
    Recursos::gravarAjustes(['limite_por_pessoa' => 2]);
    $eu = dvEquipe();
    dvT('L1', ['status' => 'doing', 'owner' => $eu->username]);
    dvT('L2', ['status' => 'doing', 'owner' => $eu->username]);
    dvT('L3', ['owner' => $eu->username]);
    expect(dvTela($eu, '/DV-L3', ['status' => 'doing'])->assertUnprocessable()->json('msg'))->toContain('o limite é 2');
    dvTela($eu, '/DV-L1', ['status' => 'review'])->assertOk();
    dvTela($eu, '/DV-L3', ['status' => 'doing'])->assertOk();
});

it('UC-DEV-27 — a mudança sensível só termina com o sim de duas pessoas, e o mesmo sim não conta duas vezes', function () {
    Recursos::gravar('duas_aprovacoes', true);
    [$a, $b] = [dvEquipe(), dvEquipe()];
    dvT('S', ['status' => 'review']);
    dvTela($a, '/DV-S', ['sensivel' => true])->assertOk();
    dvTela($a, '/DV-S/aprovar')->assertOk();
    dvTela($a, '/DV-S/aprovar')->assertOk();
    dvTela($a, '/DV-S/conferir')->assertUnprocessable()->assertJsonPath('msg', 'Mudança sensível: falta 1 aprovação.');
    dvTela($b, '/DV-S/aprovar')->assertOk();
    dvTela($a, '/DV-S/conferir')->assertOk();
    expect(dvSituacao('S'))->toBe('done');
});

it('UC-DEV-28 — senha, chave ou cartão colado é recusado em tarefa e comentário; texto comum passa', function (string $texto, bool $recusa) {
    Recursos::gravar('senha_recusada', true);
    dvT('P');
    $eu = dvEquipe();
    foreach ([dvTela($eu, '/DV-P/comentar', ['texto' => $texto]), dvTela($eu, '/DV-P', ['description' => $texto]), dvTela($eu, '', ['titulo' => 'Nova tarefa', 'detalhes' => $texto])] as $r) {
        $recusa ? $r->assertUnprocessable() : $r->assertOk();
    }
    expect(DB::table('mcp_task_comments')->where('task_id', 'DV-P')->count())->toBe($recusa ? 0 : 1)
        // Nem o histórico guarda o segredo.
        ->and($recusa && DB::table('mcp_task_events')->where('to_value', 'like', '%' . mb_substr($texto, 0, 40) . '%')->exists())->toBeFalse();
})->with([
    ['A senha: Abc12345 do servidor', true], ['ghp_' . str_repeat('a1B2', 9), true], ['Cartão 4111 1111 1111 1111', true], ['-----BEGIN PRIVATE KEY-----', true],
    ['A senha do cliente não funciona na tela nova', false], ['O pedido 1234567890123 não abre', false], ['Trocar a cor do botão', false],
]);

it('UC-DEV-29 — com os papéis separados, quem só vê não muda, quem faz propõe e quem decide prioriza', function () {
    Recursos::gravar('papeis', true);
    [$ve, $faz, $decide] = [dvEquipe(), dvEquipe(), dvEquipe()];
    DB::table('forja_dev_pessoas')->insert([['user_id' => $faz->id, 'papeis' => '["fazer"]'], ['user_id' => $decide->id, 'papeis' => '["fazer","decidir"]']]);
    dvT('R');
    dvTela($ve, '/DV-R', ['title' => 'Outro nome'])->assertUnprocessable()->assertJsonPath('msg', 'Seu papel na equipe é só ver.');
    dvTela($faz, '/DV-R', ['title' => 'Outro nome'])->assertOk();
    dvTela($faz, '/DV-R', ['priority' => 'p0'])->assertUnprocessable()->assertJsonPath('msg', 'Só quem decide pode fazer isso.');
    dvTela($decide, '/DV-R', ['priority' => 'p0'])->assertOk();
    // Quem não decide propõe: a tarefa nasce esperando.
    expect(McpTask::where('task_id', dvTela($faz, '', ['titulo' => 'Uma ideia'])->json('id'))->value('status'))->toBe('pending_approval')
        ->and(McpTask::where('task_id', dvTela($decide, '', ['titulo' => 'Uma decisão'])->json('id'))->value('status'))->toBe('todo');
});

it('UC-DEV-30 — muda várias de uma vez; a que não pode volta com o motivo e as outras mudam', function () {
    dvT('V1');
    dvT('V2');
    dvT('V3', ['status' => 'cancelled']);
    $r = dvTela(dvEquipe(), '/varias', ['ids' => ['DV-V1', 'DV-V2', 'DV-V3'], 'status' => 'doing'])->assertOk()->json();
    expect($r['mudadas'])->toBe(2)->and(array_keys($r['recusadas']))->toBe(['DV-V3'])->and(dvSituacao('V1'))->toBe('doing')->and(dvSituacao('V3'))->toBe('cancelled');
});

it('UC-DEV-31 — depender de outra mostra a trava, e um laço entre duas é recusado', function () {
    $eu = dvEquipe();
    dvT('A');
    dvT('B');
    dvTela($eu, '/DV-A/depender', ['de' => 'DV-B'])->assertOk();
    dvTela($eu, '/DV-B/depender', ['de' => 'DV-A'])->assertUnprocessable();
    expect(dvSess($eu)->getJson('/forja/tarefas/DV-A')->json('tarefa.travada_por'))->toBe(['DV-B']);
    McpTask::where('task_id', 'DV-B')->update(['status' => 'done']);
    expect(dvSess($eu)->getJson('/forja/tarefas/DV-A')->json('tarefa.travada_por'))->toBe([]);
});

it('UC-DEV-32 — a tarefa mostra quantos clientes esperam, e a fila põe na frente o que ajuda mais', function () {
    Recursos::gravar('fila_por_resultado', true);
    $dono = dvDono();
    $a = dvChamadoAceito($dono, dvUser([], $this->cliente), 'A nota não sai com desconto.');
    $b = dvChamadoAceito($dono, dvUser([], $this->equipe), 'Quero mudar a cor do botão azul.');
    // O mesmo problema em outra empresa, juntado ao primeiro.
    DB::table('voz_sinais')->insert(['business_id' => $this->equipe->id, 'user_id' => $dono->id, 'texto' => 'Nota com desconto', 'canal' => 'sistema', 'status' => 'closed', 'igual_a' => $a, 'severidade' => 3, 'hash_origem' => str_repeat('b', 64), 'created_at' => now()]);
    dvT('TRAVA', ['type' => 'bug', 'priority' => 'p3']);
    dvTela($dono, '/DV-TRAVA', ['gravidade' => 4])->assertOk();
    McpTask::where('task_id', "CHAM-{$a}")->update(['estimate_h' => 2]);
    McpTask::where('task_id', "CHAM-{$b}")->update(['estimate_h' => 100]);

    $fila = collect(dvSess($dono)->getJson('/forja/tarefas/fila')->assertOk()->json('fila'));
    expect(dvSess($dono)->getJson("/forja/tarefas/CHAM-{$a}")->json('tarefa.clientes'))->toBe(2)
        ->and($fila->first()['id'])->toBe('DV-TRAVA')->and($fila->first()['na_frente'])->toBeTrue()
        ->and($fila->search(fn ($f) => $f['id'] === "CHAM-{$a}"))->toBeLessThan($fila->search(fn ($f) => $f['id'] === "CHAM-{$b}"));
    $conta = $fila->firstWhere('id', "CHAM-{$a}");
    // 2 clientes (20) + gravidade 3 (30) + prioridade média (5), trabalho pequeno vale inteiro.
    expect($conta['pontos'])->toEqual(55)->and(array_column($conta['conta'], 'nome'))->toBe(['2 clientes esperam', 'Gravidade 3', 'Prioridade escolhida']);
});

it('UC-DEV-33 — o valor do contrato pesa quando o dono liga o peso, e só ele vê que é o contrato', function () {
    Recursos::gravar('fila_por_resultado', true);
    $dono = dvDono();
    $a = dvChamadoAceito($dono, dvUser([], $this->cliente));
    DB::table('forja_dev_contratos')->insert(['business_id' => $this->cliente->id, 'valor_mes' => 900]);
    $conta = fn (User $quem) => collect(dvSess($quem)->getJson('/forja/tarefas/fila')->json('fila'))->firstWhere('id', "CHAM-{$a}");
    $sem = $conta($dono)['pontos'];
    Recursos::gravarAjustes(['peso_contrato' => 10]);
    expect($conta($dono)['pontos'])->toBeGreaterThan($sem)
        ->and(array_column($conta($dono)['conta'], 'nome'))->toContain('Valor do contrato')
        ->and(array_column($conta(dvEquipe())['conta'], 'nome'))->toContain('Outros')->not->toContain('Valor do contrato')
        ->and(json_encode($conta(dvEquipe())))->not->toContain('900');
});

it('UC-DEV-34 — leva todas as tarefas para planilha, sem deixar texto virar fórmula', function () {
    dvT('=CMD()', ['title' => '=HYPERLINK("x")', 'due_date' => '2027-02-01 00:00:00']);
    $csv = dvSess(dvEquipe())->get('/forja/tarefas/planilha')->assertOk()->streamedContent();
    expect($csv)->toStartWith("\xEF\xBB\xBF")->toContain("'=HYPERLINK")->toContain('01/02/2027')
        ->and(substr_count($csv, "\n"))->toBe(McpTask::count() + 1);
});

it('UC-DEV-35 — traz tarefas de outro sistema por planilha; de novo, não repete', function () {
    $ela = dvEquipe();
    $csv = "Issue key;Summary;Issue Type;Priority;Assignee;Due date\nJIR-1;Cobrança em dobro;Bug;Highest;{$ela->username};31/01/2027\nJIR-2;;Task;Low;;\nJIR-3;Relatório novo;Task;Low;ninguém;\n";
    $mandar = fn () => dvSess(dvEquipe())->post('/forja/tarefas/planilha', ['arquivo' => UploadedFile::fake()->createWithContent('jira.csv', mb_convert_encoding($csv, 'Windows-1252', 'UTF-8'))], ['Accept' => 'application/json'])->assertOk()->json();
    $r = $mandar();
    expect([$r['criadas'], $r['repetidas'], $r['recusadas']])->toBe([2, 0, ['3' => 'sem título']]);
    $t = McpTask::where('title', 'Cobrança em dobro')->sole();
    expect([$t->type, $t->priority, $t->owner, $t->due_date->toDateString()])->toBe(['bug', 'p0', $ela->username, '2027-01-31']);
    $r = $mandar();
    expect([$r['criadas'], $r['repetidas']])->toBe([0, 2])->and(McpTask::where('title', 'Relatório novo')->count())->toBe(1);
});

it('UC-DEV-36 — com dez mil tarefas a lista abre, os números continuam certos e a fila responde', function () {
    Recursos::gravar('fila_por_resultado', true);
    McpTask::query()->delete();
    $agora = now();
    foreach (array_chunk(range(1, 10000), 1000) as $lote) {
        DB::table('mcp_tasks')->insert(array_map(fn (int $n): array => ['task_id' => "MIL-{$n}", 'identifier' => "MIL-{$n}", 'title' => "Tarefa {$n}", 'module' => 'Mil', 'status' => $n % 10 === 0 ? 'doing' : 'todo',
            'type' => 'task', 'priority' => $n % 100 === 0 ? 'p0' : 'p2', 'source_path' => 'x', 'parsed_at' => $agora, 'created_at' => $agora, 'updated_at' => $agora], $lote));
    }
    $eu = dvEquipe();
    DB::enableQueryLog();
    $k = app(Modules\Forja\Services\TrabalhoService::class)->build(Modules\Forja\Services\TrabalhoService::filtrosPadrao())['kpis'];
    expect([$k['total'], $k['p0'], $k['fazendo']])->toBe([10000, 100, 1000])->and(count(DB::getQueryLog()))->toBeLessThan(8);
    $antes = microtime(true);
    dvSess($eu)->getJson('/forja/tarefas/fila')->assertOk()->assertJsonCount(200, 'fila');
    expect(microtime(true) - $antes)->toBeLessThan(5.0);
});

it('UC-DEV-37 — acha pedidos parecidos antes de criar outro, sem gastar IA', function () {
    dvT('SALDO', ['title' => 'Mostrar o saldo devedor na venda']);
    dvT('OUTRA', ['title' => 'Trocar a cor do relatório']);
    $r = dvTela(dvEquipe(), '/parecidos', ['texto' => 'queria ver o saldo devedor do cliente na hora da venda'])->assertOk()->json('parecidos');
    expect(array_column($r, 'id'))->toContain('DV-SALDO')->not->toContain('DV-OUTRA');
});

it('UC-DEV-38 — previsão de entrega sai do que a equipe entregou, com a data boa e a fraca', function () {
    McpTask::query()->update(['status' => 'cancelled']);
    expect(app(Medidas::class)->previsao(['DV-1']))->toBe(['por_semana' => 0.0, 'datas' => []]);
    foreach (range(0, 7) as $semana) {
        foreach (range(1, $semana % 2 ? 2 : 4) as $n) {
            dvT("F{$semana}-{$n}", ['status' => 'done', 'completed_at' => now()->subDays($semana * 7 + 1)]);
        }
    }
    $p = app(Medidas::class)->previsao(['DV-1', 'DV-2', 'DV-3', 'DV-4']);
    expect($p['por_semana'])->toBe(3.0)
        ->and($p['datas']['DV-4'])->toBe(['cedo' => now()->addDays(7)->toDateString(), 'tarde' => now()->addDays(14)->toDateString()]);
});

it('UC-DEV-39 — recusar pede o motivo, e a tarefa de quem saiu da equipe aparece sem dono', function () {
    $sai = dvEquipe();
    dvT('N', ['status' => 'pending_approval']);
    dvTela(dvDono(), '/DV-N', ['status' => 'cancelled'])->assertUnprocessable();
    dvTela(dvDono(), '/DV-N', ['status' => 'cancelled', 'motivo_recusa' => 'Já existe na tela de vendas'])->assertOk();
    dvT('Z', ['owner' => $sai->username, 'status' => 'doing']);
    expect(array_column(app(Medidas::class)->semDono(), 'id'))->not->toContain('DV-Z');
    DB::table('users')->where('id', $sai->id)->update(['allow_login' => 0]);
    expect(dvSess(dvEquipe())->getJson('/forja/tarefas/DV-Z')->json('tarefa.dono_saiu'))->toBeTrue()
        ->and(array_column(app(Medidas::class)->semDono(), 'id'))->toContain('DV-Z');
});

it('UC-DEV-40 — ninguém consegue mudar nem apagar o histórico da tarefa', function () {
    dvT('I');
    dvTela(dvEquipe(), '/DV-I', ['priority' => 'p1'])->assertOk();
    $e = DB::table('mcp_task_events')->where('task_id', 'DV-I');
    expect(fn () => (clone $e)->update(['author' => 'outro']))->toThrow(Illuminate\Database\QueryException::class)
        ->and(fn () => (clone $e)->delete())->toThrow(Illuminate\Database\QueryException::class);
});
