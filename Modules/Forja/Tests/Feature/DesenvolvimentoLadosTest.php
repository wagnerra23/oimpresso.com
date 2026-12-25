<?php

declare(strict_types=1);
// @covers-us US-FORJA-030

use App\Contracts\Ia\LimiteDeIa;
use App\Contracts\Tarefas\LiberacaoPorEtapas;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\Support\Errors\ErrorReporter;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Modules\Forja\Ai\Agents\AjudanteDaEquipeAgent;
use Modules\Forja\Services\Desenvolvimento\Defeitos;
use Modules\Forja\Services\Desenvolvimento\Horas;
use Modules\Forja\Services\Desenvolvimento\Versoes;
use Modules\Jana\Entities\Mcp\McpCycle;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;

require_once __DIR__ . '/../Support/desenvolvimento.php';

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** O mesmo fato visto de dois lados: fila e gaveta, cliente e equipe, versão e empresa, mês e pessoa. */
beforeEach(function () {
    dvPreparar('tarefa_na_tela');
    $this->travelTo('2027-03-17 10:00:00'); // quarta-feira
});

function dvLado(User $quem, string $url, array $corpo = [], string $como = 'postJson'): TestResponse
{
    return dvSess($quem)->{$como}("/forja{$url}", $corpo);
}

/** @return array<string, mixed>  o que a aba do painel recebe do servidor, do jeito que a tela pede */
function dvDados(User $quem, string $url): array
{
    test()->flushHeaders();
    $versao = (string) dvSess($quem)->get($url)->assertOk()->viewData('page')['version'];

    return dvSess($quem)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao, 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Forja/Desenvolvimento/Index', 'X-Inertia-Partial-Data' => 'dados'])->get($url)->assertOk()->json('props.dados');
}

/** @param  list<int>|null  $empresas */
function dvPublicada(string $numero, string $em, ?array $empresas = null, array $tarefas = [], string $situacao = 'publicada'): int
{
    $id = DB::table('forja_dev_versoes')->insertGetId(['produto' => 'online', 'numero' => $numero, 'situacao' => $situacao, 'publicada_em' => $em, 'empresas' => $empresas === null ? null : json_encode($empresas), 'created_at' => now(), 'updated_at' => now()]);
    foreach ($tarefas as $t) {
        DB::table('forja_dev_versao_tarefas')->insert(['versao_id' => $id, 'task_id' => $t]);
    }

    return (int) $id;
}

it('UC-DEV-152 — a tarefa aberta conta os mesmos clientes da fila: quem pediu e quem apoiou', function () {
    $dono = dvDono();
    $c = dvChamadoAceito($dono, dvUser([], $this->cliente));
    foreach ([[$this->cliente->id, 901], [$this->equipe->id, 902]] as [$empresa, $quem]) {
        DB::table('forja_dev_apoios')->insert(['business_id' => $empresa, 'task_id' => "CHAM-{$c}", 'user_id' => $quem]);
    }
    expect(dvLado($dono, "/tarefas/CHAM-{$c}", [], 'getJson')->assertOk()->json('tarefa.clientes'))->toBe(2);
});

it('UC-DEV-153 — o prazo novo avisa também quem relatou igual, e só nas empresas que veem o prazo', function () {
    $dono = dvDono();
    [$um, $outro] = [dvUser([], $this->cliente), dvUser([], $this->cliente)];
    $c = dvChamadoAceito($dono, $um);
    $igual = (int) dvSess($outro)->postJson('/voz-do-cliente/sinal', ['tipo' => 'problema', 'texto' => 'Estoque errado de novo.', 'severidade' => 2, 'tela' => 'Estoque'])->json('id');
    dvSess($dono)->from('/voz-do-cliente')->post("/voz-do-cliente/{$igual}/fechar", ['motivo' => 'duplicado', 'igual_a' => $c])->assertSessionHasNoErrors();
    $acesos = fn () => DB::table('voz_sinais')->whereIn('id', [$c, $igual])->where('tem_novidade', 1)->count();
    $prazo = function (string $dia) use ($dono, $c): void {
        DB::table('voz_sinais')->whereIn('triado_para_us', ["CHAM-{$c}"])->orWhere('igual_a', $c)->update(['tem_novidade' => 0]);
        dvLado($dono, "/tarefas/CHAM-{$c}", ['prazo_cliente' => $dia])->assertOk();
    };

    Recursos::gravar('cliente_prazo', [(int) $this->equipe->id]);
    $prazo('2027-04-01');
    expect($acesos())->toBe(0); // o prazo não aparece para essa empresa: nada a avisar
    Recursos::gravar('cliente_prazo', [(int) $this->cliente->id]);
    $prazo('2027-04-02');
    expect($acesos())->toBe(2);
    Recursos::gravar('cliente_prazo', true);
    $prazo('2027-04-03');
    expect($acesos())->toBe(2);
});

it('UC-DEV-154 — o erro da rotina, sem empresa, não conta como uma empresa atingida', function () {
    DB::table('error_groups')->delete();
    Recursos::gravar('defeitos', true);
    $erro = fn () => new LogicException('x');
    $dar = function (?User $quem) use ($erro): void {
        $quem === null ? auth()->logout() : $this->actingAs($quem);
        session()->flush();
        app(ErrorReporter::class)->report($erro());
    };
    $dar(null);
    $l = app(Defeitos::class)->lista()->first();
    expect([$l['vezes'], $l['empresas']])->toBe([1, 0]);
    $dar(dvUser([], $this->cliente));
    $dar(dvUser([], $this->equipe));
    $l = app(Defeitos::class)->lista()->first();
    expect([$l['vezes'], $l['empresas']])->toBe([3, 2]);

    // O grupo que já existia sem dizer de onde veio passa a dizer.
    DB::table('error_groups')->update(['sample_payload' => json_encode(['exception' => LogicException::class, 'local' => 'x'])]);
    $dar(null);
    expect(DB::table('error_groups')->whereNotNull('sample_payload->sem_empresa')->count())->toBe(1);
});

it('UC-DEV-155 — depois de uma regra mexer, a mudança seguinte de situação ainda dispara as outras', function () {
    Recursos::gravar('regras_prontas', true);
    $dono = dvDono();
    $testa = dvEquipe();
    dvLado($dono, '/desenvolvimento/ajustes/regras', ['nome' => 'Conferir', 'situacao' => 'review', 'acao' => 'quem', 'valor' => $testa->username, 'ligada' => true])->assertOk();
    dvLado($dono, '/desenvolvimento/ajustes/regras', ['nome' => 'Subir', 'situacao' => 'done', 'acao' => 'prioridade', 'valor' => 'p1', 'ligada' => true])->assertOk();
    dvT('155', ['status' => 'doing']);
    app(TaskCrudService::class)->update('DV-155', ['status' => 'review'], 'ana');
    expect(McpTask::where('task_id', 'DV-155')->value('owner'))->toBe($testa->username);
    dvPr('fix: conserto (DV-155)'); // o código juntado termina a tarefa
    expect(McpTask::where('task_id', 'DV-155')->first(['status', 'priority'])->toArray())->toMatchArray(['status' => 'done', 'priority' => 'p1']);
});

it('UC-DEV-156 — equipe sem projeto tem fila vazia, e o ritmo do ciclo é só o da equipe dele', function () {
    foreach (['fila_por_resultado', 'ciclos'] as $r) {
        Recursos::gravar($r, true);
    }
    $eu = dvEquipe();
    dvT('EQ');
    $sem = DB::table('forja_dev_equipes')->insertGetId(['nome' => 'Nova', 'projetos' => json_encode([])]);
    expect(dvLado($eu, "/tarefas/fila?equipe={$sem}", [], 'getJson')->assertOk()->json('fila'))->toBe([]);

    $dev = (int) DB::table('mcp_jira_projects')->where('key', 'DEV')->value('id');
    $outro = (int) DB::table('mcp_jira_projects')->where('key', '!=', 'DEV')->value('id');
    McpCycle::query()->update(['status' => 'planning']);
    $ciclo = fn (int $p, string $k, string $s, string $de, string $ate) => McpCycle::create(['project_id' => $p, 'key' => $k, 'name' => $k, 'start_date' => $de, 'end_date' => $ate, 'goal' => 'm', 'status' => $s]);
    foreach ([[$dev, 'RT1', 2], [$outro, 'RT2', 6]] as [$p, $k, $n]) {
        $c = $ciclo($p, $k, 'closed', '2027-03-01', '2027-03-12');
        foreach (range(1, $n) as $i) {
            dvT("{$k}{$i}", ['cycle_id' => $c->id, 'project_id' => $p, 'status' => 'done', 'completed_at' => '2027-03-10 10:00:00']);
        }
    }
    $agora = $ciclo($dev, 'RT3', 'active', '2027-03-15', '2027-03-26');
    $r = dvDados($eu, "/forja/desenvolvimento/ciclos?ciclo={$agora->id}")['ritmo'];
    expect(array_column($r['ciclos'], 'nome'))->toBe(['RT1'])->and((float) $r['tarefas'])->toBe(2.0);
});

it('UC-DEV-157 — quem está em qual versão: todas as empresas no online, contando as etapas, e o computador com a data dele', function () {
    Recursos::gravar('versoes', true);
    DB::table('forja_dev_versoes')->delete();
    dvPublicada('8.0', '2027-03-01 08:00:00');
    dvPublicada('7.0', '2027-02-01 08:00:00', [(int) $this->cliente->id]); // etapa antiga, já passou
    dvPublicada('8.1', '2027-03-10 08:00:00', [(int) $this->cliente->id]);
    dvPublicada('8.2', '2027-03-12 08:00:00', [(int) $this->cliente->id], [], 'desfeita');
    foreach ([['7.40', '2027-03-09 08:00:00'], ['7.40', '2027-03-11 09:30:00'], ['7.12', '2027-03-16 08:00:00']] as $i => [$v, $em]) {
        DB::table('licenca_computador')->insert(['business_id' => $this->cliente->id, 'hd' => "HD{$i}", 'versao_exe' => $v, 'dt_ultimo_acesso' => $em]);
    }
    DB::table('licenca_computador')->insert(['business_id' => $this->equipe->id, 'hd' => 'HDx', 'versao_exe' => '7.1', 'dt_ultimo_acesso' => null]);
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    DB::table('forja_dev_versoes')->where('numero', 'like', '2027.%')->delete(); // a da própria máquina de teste
    $l = app(Versoes::class)->porEmpresa();
    $de = fn ($empresa) => $l->where('business_id', $empresa->id)->mapWithKeys(fn ($x) => [$x->produto => [$x->numero, $x->visto_em]])->all();
    expect($de($this->cliente))->toBe(['instalado' => ['7.40', '2027-03-11 09:30:00'], 'online' => ['8.1', null]])
        ->and($de($this->equipe))->toBe(['instalado' => ['7.1', null], 'online' => ['8.0', null]]);
});

it('UC-DEV-158 — a mudança escrita para esperar a versão chega primeiro às empresas escolhidas, depois a todas, e volta se der problema', function () {
    Recursos::gravar('versoes', true);
    Route::middleware(['web', 'auth', 'na_versao:DV-ETAPA'])->get('/_dv/mudanca', fn () => 'nova');
    dvT('ETAPA', ['status' => 'review']);
    [$dela, $nossa] = [dvUser([], $this->cliente), dvUser([], $this->equipe)];
    $abre = function (User $u): int {
        app()->forgetInstance(LiberacaoPorEtapas::class);

        return dvSess($u)->get('/_dv/mudanca')->getStatusCode();
    };
    expect([$abre($dela), $abre($nossa)])->toBe([404, 404]);
    $v = dvPublicada('9.1', now()->toDateTimeString(), [(int) $this->cliente->id], ['DV-ETAPA']);
    expect([$abre($dela), $abre($nossa)])->toBe([200, 404]);
    dvLado(dvDono(), "/desenvolvimento/versoes/{$v}/liberar")->assertOk();
    expect([$abre($dela), $abre($nossa)])->toBe([200, 200]);
    dvLado(dvDono(), "/desenvolvimento/versoes/{$v}/desfazer", ['motivo' => 'Travou a venda'])->assertOk();
    expect([$abre($dela), $abre($nossa)])->toBe([404, 404]);
});

it('UC-DEV-159 — antes de aceitar, acha o parecido também na Entrada, e a IA acha o escrito com outras palavras', function () {
    Recursos::gravar('ia', true);
    $dono = dvDono();
    $relator = dvUser([], $this->cliente);
    $sinal = fn (string $t) => (int) dvSess($relator)->postJson('/voz-do-cliente/sinal', ['tipo' => 'problema', 'texto' => $t, 'severidade' => 2, 'tela' => 'Vendas'])->json('id');
    $a = $sinal('A nota sai sem o desconto da venda. Meu fone é (48) 99999-1234');
    $b = $sinal('Desconto da venda não aparece na nota');
    dvT('ABAT', ['title' => 'Abatimento some ao emitir documento fiscal']);

    $r = dvLado($dono, '/tarefas/parecidos', ['texto' => 'Desconto da venda não aparece na nota', 'chamado' => $b])->assertOk()->json('parecidos');
    expect(array_column($r, 'id'))->toContain("chamado {$a}")->not->toContain("chamado {$b}")->and(json_encode($r))->not->toContain('99999');
    // Quem é da equipe e não tria chamado não recebe o relato.
    expect(array_column(dvLado(dvEquipe(), '/tarefas/parecidos', ['texto' => 'Desconto da venda não aparece na nota'])->assertOk()->json('parecidos'), 'id'))->not->toContain("chamado {$a}");

    $limite = Mockery::mock(LimiteDeIa::class);
    $limite->shouldReceive('usar')->once()->with((int) $this->equipe->id, 'desenvolvimento.parecidos', Mockery::any(), Mockery::any())->andReturnUsing(fn ($e, $f, callable $chamada) => $chamada());
    app()->instance(LimiteDeIa::class, $limite);
    $visto = '';
    AjudanteDaEquipeAgent::fake(function (string $p) use (&$visto) {
        $visto = $p;
        preg_match('/^(\d+)\. Abatimento some/m', $p, $m);

        return "```json\n{\"iguais\": [{$m[1]}, 9999, \"x\"]}\n```";
    });
    $r = dvLado($dono, '/tarefas/parecidos-ia', ['texto' => 'Desconto da venda não aparece na nota', 'chamado' => $b])->assertOk()->json('parecidos');
    expect(array_column($r, 'id'))->toBe(['DV-ABAT'])->and($visto)->toContain('A nota sai sem o desconto')->not->toContain('99999');
    Recursos::gravar('ia', false);
    dvLado($dono, '/tarefas/parecidos-ia', ['texto' => 'x'])->assertNotFound();
});

it('UC-DEV-160 — quem pediu para sair some também da nota, do apoio e do que a equipe escreveu na tarefa', function () {
    Recursos::gravar('apagar_relator', true);
    $dono = dvDono();
    $quem = dvUser([], $this->cliente, ['first_name' => 'Marlene']);
    $c = dvChamadoAceito($dono, $quem);
    $id = "CHAM-{$c}";
    DB::table('voz_sinais')->where('id', $c)->update(['autor_nome' => 'Marlene', 'status' => 'closed']);
    McpTask::where('task_id', $id)->update(['title' => 'Nota da Marlene não sai', 'description' => 'Ligar para (48) 99999-1234']);
    DB::table('mcp_task_comments')->insert(['task_id' => $id, 'author' => 'ana', 'body' => 'Falei com a Marlene, marlene@x.com.br', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('forja_dev_avaliacoes')->insert(['business_id' => $this->cliente->id, 'task_id' => $id, 'user_id' => $quem->id, 'nota' => 5, 'texto' => 'Marlene gostou', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('forja_dev_apoios')->insert(['business_id' => $this->cliente->id, 'task_id' => $id, 'user_id' => $quem->id]);

    dvSess($dono)->post("/voz-do-cliente/{$c}/esquecer")->assertSessionHasNoErrors();
    $tudo = json_encode([McpTask::where('task_id', $id)->first(['title', 'description']), DB::table('mcp_task_comments')->where('task_id', $id)->get(), DB::table('mcp_task_events')->where('task_id', $id)->get(), $n = DB::table('forja_dev_avaliacoes')->where('task_id', $id)->first()], JSON_UNESCAPED_UNICODE);
    expect($tudo)->not->toContain('Marlene')->not->toContain('99999')->not->toContain('marlene@')->toContain('não sai')->toContain('gostou')
        ->and([$n->user_id, $n->nota])->toBe([null, 5])
        ->and(DB::table('forja_dev_apoios')->where('user_id', $quem->id)->exists())->toBeFalse();
});

it('UC-DEV-160 — quem pediu para sair some do histórico e de todo campo que a equipe escreveu pela tela', function () {
    foreach (['apagar_relator', 'defeitos', 'horas'] as $r) {
        Recursos::gravar($r, true);
    }
    $dono = dvDono();
    $c = dvChamadoAceito($dono, dvUser([], $this->cliente, ['first_name' => 'Conceição']));
    $id = "CHAM-{$c}";
    DB::table('voz_sinais')->where('id', $c)->update(['autor_nome' => 'Conceição']);
    $dela = 'da Conceição, (48) 99999-1234';
    $comeco = str_repeat('Passo a passo. ', 16); // o nome cai no corte do histórico, aos 250
    foreach (['title' => "Nota {$dela}", 'description' => "{$comeco}Conceição ligou", 'como_testado' => "Venda {$dela}", 'resultado_esperado' => "Nota {$dela}", 'resultado_obtido' => "Saiu {$dela}",
        'titulo_publico' => "Nota {$dela}", 'motivo_recusa' => "Pedido {$dela}", 'prazo_cliente' => '2027-04-20'] as $campo => $v) {
        $era = in_array($campo, ['title', 'description'], true) ? ['vistos' => [$campo => McpTask::where('task_id', $id)->value($campo)]] : [];
        dvLado($dono, "/tarefas/{$id}", [$campo => $v] + $era)->assertOk();
        if ($era !== []) {
            dvLado($dono, "/tarefas/{$id}", [$campo => 'Texto sem a pessoa', 'vistos' => [$campo => $v]])->assertOk();
        }
    }
    dvLado($dono, "/tarefas/{$id}/comentar", ['texto' => str_repeat('Falei ', 19) . $dela])->assertOk();
    dvLado($dono, "/tarefas/{$id}", ['status' => 'doing'])->assertOk();
    dvLado($dono, "/tarefas/{$id}/devolver", ['motivo' => "Falta ligar {$dela}"])->assertOk();
    dvPr("fix: nota {$dela} (CHAM-{$c})");
    DB::table('forja_dev_horas')->insert(['business_id' => $this->cliente->id, 'task_id' => $id, 'user_id' => $dono->id, 'dia' => '2027-03-16', 'minutos' => 30, 'nota' => "Ligação {$dela}"]);
    expect(DB::table('voz_sinais')->where('id', $c)->value('status'))->toBe('closed');

    dvSess($dono)->post("/voz-do-cliente/{$c}/esquecer")->assertSessionHasNoErrors()
        ->assertSessionHas('status.msg', fn (string $m): bool => str_contains($m, 'guarda o registro antigo, sem acesso pelas telas'));
    $tudo = '';
    foreach (['mcp_tasks', 'mcp_task_extras', 'mcp_task_comments', 'mcp_git_links', 'forja_dev_horas'] as $tabela) {
        $tudo .= json_encode(DB::table($tabela)->where('task_id', $id)->get(), JSON_UNESCAPED_UNICODE);
    }
    // O histórico é auditoria e o banco não deixa mudar: nenhuma tela, nem o Claude, mostra os textos dele.
    $gaveta = dvLado($dono, "/tarefas/{$id}", [], 'getJson')->assertOk();
    $tudo .= json_encode([$gaveta->json(), dvLado($dono, "/{$id}/dossier", [], 'getJson')->assertOk()->json(), dvSess($dono)->getJson("/team-mcp/tasks/{$id}/detail")->assertOk()->json()], JSON_UNESCAPED_UNICODE);
    $tudo .= app(Modules\Jana\Mcp\Tools\TasksDetailTool::class)->handle(new Laravel\Mcp\Request(['task_id' => $id]))->content();
    expect($tudo)->not->toContain('Conce')->not->toContain('99999')->not->toContain('u00e7')->toContain('Falta ligar da [nome]')->toContain('2027-04-20')
        ->and(collect($gaveta->json('tarefa.historico'))->where('author', trim("{$dono->first_name} {$dono->last_name}"))->count())->toBeGreaterThan(10)
        ->and($gaveta->json('tarefa.historico.0.note'))->toContain('o registro antigo fica guardado')
        ->and(McpTask::where('task_id', $id)->first()->custom_fields)->toBe([McpTask::REFUSAL_REASON_KEY => 'Pedido da [nome], [telefone]']);
});

it('UC-DEV-172 — a senha no motivo de cancelar é recusada nas duas telas, e o texto antigo não trava outra mudança', function () {
    $dono = dvDono();
    dvT('172');
    dvT('173', ['status' => 'pending_approval', 'custom_fields' => ['nota' => 'DB_PASSWORD=Kiwi2024x']]);
    Recursos::gravar('senha_recusada', true);
    $corpo = ['status' => 'cancelled', 'motivo_recusa' => 'Era só DB_PASSWORD=Kiwi2024x'];
    dvLado($dono, '/tarefas/DV-172', $corpo)->assertUnprocessable();
    dvLado($dono, '/aprovacoes/DV-173/decidir', ['destino' => 'cancelled', 'motivo' => $corpo['motivo_recusa']])->assertUnprocessable();
    expect(McpTask::whereIn('task_id', ['DV-172', 'DV-173'])->where('status', 'cancelled')->count())->toBe(0)
        ->and(DB::table('mcp_task_events')->whereIn('task_id', ['DV-172', 'DV-173'])->where('to_value', 'like', '%Kiwi%')->exists())->toBeFalse();
    dvLado($dono, '/aprovacoes/DV-173/decidir', ['destino' => 'cancelled', 'motivo' => 'Já existe outra'])->assertOk();
    dvLado($dono, '/tarefas/DV-172', ['title' => 'Outro nome', 'vistos' => ['title' => ['x']]])->assertUnprocessable();
});

it('UC-DEV-161 — o custo do mês fechado não muda quando a ficha da pessoa muda; reabrir volta a contar', function () {
    Recursos::gravar('horas', true);
    [$dono, $eu, $sem] = [dvDono(), dvEquipe(), dvEquipe()];
    DB::table('forja_dev_pessoas')->insert(['user_id' => $eu->id, 'papeis' => '[]', 'custo_hora' => 40]);
    foreach ([$eu, $sem] as $u) {
        dvLado($u, '/desenvolvimento/horas', ['minutos' => 60, 'dia' => '2027-03-16', 'cliente' => $this->cliente->id, 'nota' => 'x'])->assertOk();
    }
    DB::table('forja_dev_horas')->update(['situacao' => 'aprovada']);
    $custo = fn () => collect(app(Horas::class)->porCliente('2027-03', $dono))->firstWhere('id', $this->cliente->id)['custo'];
    expect($custo())->toBe(40.0);
    app(Horas::class)->fecharMes('2027-03', $dono);
    DB::table('forja_dev_pessoas')->where('user_id', $eu->id)->update(['custo_hora' => 90]);
    DB::table('forja_dev_pessoas')->insert(['user_id' => $sem->id, 'papeis' => '[]', 'custo_hora' => 10]);
    expect($custo())->toBe(40.0);
    app(Horas::class)->reabrirMes('2027-03', 'Faltou uma hora', $dono);
    expect($custo())->toBe(100.0);
});

it('UC-DEV-162 — com só o dono decidindo, a tarefa que outra pessoa cria nasce esperando', function () {
    Recursos::gravar('so_dono_decide', true);
    $nova = fn (User $u) => McpTask::where('task_id', dvLado($u, '/tarefas', ['titulo' => 'Relatório por dia da semana'])->assertOk()->json('id'))->value('status');
    expect($nova(dvEquipe()))->toBe(McpTask::AWAITING_HUMAN)->and($nova(dvDono()))->not->toBe(McpTask::AWAITING_HUMAN);
});

it('UC-DEV-163 — a tarefa que a tela oferece para a versão é a que entra nela', function () {
    Recursos::gravar('versoes', true);
    $eu = dvEquipe();
    dvT('PRONTA', ['status' => 'review', 'title' => 'Peso certo na etiqueta']);
    $v = dvLado($eu, '/desenvolvimento/versoes', ['produto' => 'online', 'numero' => '9.4'])->json('id');
    $oferece = collect(dvDados($eu, '/forja/desenvolvimento/versoes')['prontas'])->firstWhere('titulo', 'Peso certo na etiqueta');
    expect($oferece)->toBe(['id' => 'DV-PRONTA', 'titulo' => 'Peso certo na etiqueta', 'situacao' => 'review']);
    dvLado($eu, "/desenvolvimento/versoes/{$v}/incluir", ['tarefas' => [$oferece['id']]])->assertOk();
    expect(DB::table('forja_dev_versao_tarefas')->where('versao_id', $v)->pluck('task_id')->all())->toBe(['DV-PRONTA']);
});

it('UC-DEV-164 — a conversa e o histórico mostram a hora daqui, também quando o banco está em outro fuso', function () {
    $eu = dvEquipe();
    dvT('HORA');
    dvT('ANTES');
    DB::statement("SET time_zone = '+09:00'");
    dvLado($eu, '/tarefas/DV-HORA/comentar', ['texto' => 'Vi o erro'])->assertOk();
    expect(dvLado($eu, '/tarefas/DV-HORA/depender', ['de' => 'dv-antes'])->assertOk()->json('msg'))->toBe('DV-HORA espera DV-ANTES.');
    $t = dvLado($eu, '/tarefas/DV-HORA', [], 'getJson')->assertOk()->json('tarefa');
    expect($t['comentarios'][0]['created_at'])->toBe('2027-03-17 10:00:00')
        ->and($t['historico'][0]['occurred_at'])->toBe('2027-03-17 10:00:00')
        ->and($t['historico'][0]['note'])->toBe('disse que esta espera a DV-ANTES')
        ->and((string) DB::table('mcp_task_events')->where('task_id', 'DV-HORA')->value('occurred_at'))->toBe('2027-03-17 10:00:00');
    DB::statement("SET time_zone = 'SYSTEM'");
    // O término vem do GitHub na hora de Londres.
    dvT('901', ['status' => 'review']);
    app(Modules\Jana\Services\TaskRegistry\GitTaskLinkerService::class)->handlePullRequestEvent([
        'action' => 'closed', 'repository' => ['full_name' => 'a/b'],
        'pull_request' => ['number' => 77, 'title' => 'fix: conserto (DV-901)', 'body' => '', 'merged' => true, 'updated_at' => '2027-04-01T01:30:00Z', 'user' => ['login' => 'x'], 'head' => ['ref' => 'c']],
    ]);
    expect(McpTask::where('task_id', 'DV-901')->first()->completed_at->toDateTimeString())->toBe('2027-03-31 22:30:00');
});

it('UC-DEV-165 — o aviso de prazo novo some depois de lido; a pergunta sem resposta continua', function () {
    Recursos::gravar('cliente_prazo', true);
    $dono = dvDono();
    $quem = dvUser([], $this->cliente);
    [$c, $p] = [dvChamadoAceito($dono, $quem), dvChamadoAceito($dono, $quem, 'O relatório não abre.')];
    dvLado($dono, "/tarefas/CHAM-{$c}", ['prazo_cliente' => '2027-04-02'])->assertOk();
    dvSess($dono)->from('/voz-do-cliente')->post("/voz-do-cliente/{$p}/perguntar", ['pergunta' => 'Qual relatório?'])->assertSessionHasNoErrors();
    $nova = fn () => collect(dvSess($quem)->getJson('/voz-do-cliente/meus')->json('chamados'))->pluck('nova', 'id')->all();
    expect($nova()[$c])->toBeTrue()->and($nova()[$p])->toBeTrue();
    dvSess($quem)->postJson('/voz-do-cliente/meus/lidos')->assertOk();
    expect($nova()[$c])->toBeFalse()->and($nova()[$p])->toBeTrue();
});

it('UC-DEV-166 — no plano, pronto é o que chegou a esta empresa: versão desfeita ou só de outras ainda está em andamento', function () {
    Recursos::gravar('cliente_plano', true);
    $quem = dvUser([], $this->cliente);
    foreach (['SEMVERSAO', 'DESFEITA', 'OUTRAS', 'DELA'] as $t) {
        dvT($t, ['status' => 'done', 'completed_at' => now()]);
        DB::table('mcp_task_extras')->insert(['task_id' => "DV-{$t}", 'titulo_publico' => $t]);
    }
    dvPublicada('9.1', '2027-03-16 08:00:00', null, ['DV-DESFEITA'], 'desfeita');
    dvPublicada('9.2', '2027-03-16 08:00:00', [(int) $this->equipe->id], ['DV-OUTRAS']);
    dvPublicada('9.3', '2027-03-16 08:00:00', [(int) $this->cliente->id], ['DV-DELA']);
    $plano = collect(dvSess($quem)->getJson('/novidades')->assertOk()->json('plano'))->keyBy('titulo');
    expect($plano->map->situacao->only(['SEMVERSAO', 'DESFEITA', 'OUTRAS', 'DELA'])->all())->toEqual(['SEMVERSAO' => 'Pronto', 'DESFEITA' => 'Em andamento', 'OUTRAS' => 'Em andamento', 'DELA' => 'Pronto']);
    // O que ainda não chegou aceita apoio; o que chegou, não.
    dvSess($quem)->postJson("/novidades/plano/{$plano['DESFEITA']['id']}")->assertOk();
    expect(dvSess($quem)->postJson("/novidades/plano/{$plano['DELA']['id']}")->getStatusCode())->toBeGreaterThanOrEqual(400);
});

it('UC-DEV-167 — o rascunho da versão vai para todos quando há tarefa sem módulo, e só para quem usa quando todas têm', function () {
    foreach (['versoes', 'novidades'] as $r) {
        Recursos::gravar($r, true);
    }
    $dono = dvDono();
    $rascunho = function (string $numero, array $tarefas) use ($dono): array {
        $v = dvPublicada($numero, '2027-03-16 08:00:00', null, $tarefas);
        dvLado($dono, "/desenvolvimento/novidades/da-versao/{$v}")->assertOk();

        return json_decode(DB::table('forja_dev_novidades')->where('versao_id', $v)->value('modulos') ?? '[]', true);
    };
    dvT('M1', ['module' => 'Vendas']);
    dvT('M2', ['module' => 'Financeiro']);
    dvT('M3', ['module' => 'DEV']); // a sigla do projeto entra sozinha quando ninguém escolhe o módulo
    expect($rascunho('9.5', ['DV-M1', 'DV-M2']))->toEqualCanonicalizing(['Vendas', 'Financeiro'])->and($rascunho('9.6', ['DV-M1', 'DV-M3']))->toBe([]);
});

it('UC-DEV-168 — o ciclo fechado conta como terminou e guarda o que a equipe escreveu', function () {
    Recursos::gravar('ciclos', true);
    $dono = dvDono();
    $dev = (int) DB::table('mcp_jira_projects')->where('key', 'DEV')->value('id');
    McpCycle::query()->update(['status' => 'planning']);
    [$um, $dois] = array_map(fn (string $n) => McpCycle::create(['project_id' => $dev, 'key' => $n, 'name' => $n, 'start_date' => '2027-03-15', 'end_date' => '2027-03-26', 'goal' => 'm', 'status' => 'planning']), ['FIM1', 'FIM2']);
    dvT('F1', ['cycle_id' => $um->id, 'project_id' => $dev, 'status' => 'done', 'completed_at' => now()]);
    dvT('F2', ['cycle_id' => $um->id, 'project_id' => $dev]);
    dvLado($dono, "/desenvolvimento/ciclos/{$um->id}/fechar", ['proximo' => $dois->id, 'bom' => 'Bom ritmo', 'ruim' => null])->assertOk();
    expect(dvDados($dono, "/forja/desenvolvimento/ciclos?ciclo={$um->id}")['ciclo']['fim'])->toBe(['entregues' => 1, 'sobraram' => 1, 'proximo' => 'FIM2', 'bom' => 'Bom ritmo', 'ruim' => null])
        ->and(dvDados($dono, "/forja/desenvolvimento/ciclos?ciclo={$dois->id}")['ciclo']['fim'])->toBeNull();
});

it('UC-DEV-169 — a planilha sai com as palavras da tela, e as mesmas palavras são entendidas na volta', function () {
    $dono = dvDono();
    foreach (['backlog', 'todo', 'doing', 'review', 'blocked', 'done', 'cancelled', 'pending_approval'] as $s) {
        dvT("W{$s}", ['status' => $s, 'type' => 'chore', 'priority' => 'p1', 'title' => 'Linha ' . strtoupper($s)]);
    }
    $csv = dvSess($dono)->get('/forja/tarefas/planilha')->assertOk()->streamedContent();
    expect($csv)->toContain('"Manutenção por dentro";"Em conferência";Alta')->not->toContain(';pending_approval;')->not->toContain(';chore;');
    McpTask::query()->delete();
    $r = dvSess($dono)->post('/forja/tarefas/planilha', ['arquivo' => Illuminate\Http\UploadedFile::fake()->createWithContent('a.csv', $csv)], ['Accept' => 'application/json'])->assertOk()->json();
    expect([$r['criadas'], $r['recusadas'], $r['msg']])->toBe([8, [], '8 tarefas criadas.'])
        ->and(McpTask::where('title', 'Linha REVIEW')->first(['status', 'type', 'priority'])->toArray())->toMatchArray(['status' => 'review', 'type' => 'chore', 'priority' => 'p1'])
        ->and(McpTask::where('title', 'Linha PENDING_APPROVAL')->value('status'))->toBe('pending_approval');
});

it('UC-DEV-173 — a planilha baixada antes de renomear a tarefa não cria outra na volta', function () {
    $dono = dvDono();
    dvT('RN', ['title' => 'Nome de antes']);
    $csv = dvSess($dono)->get('/forja/tarefas/planilha')->assertOk()->streamedContent();
    dvLado($dono, '/tarefas/DV-RN', ['title' => 'Nome de agora', 'vistos' => ['title' => 'Nome de antes']])->assertOk();
    $n = McpTask::count();
    $r = dvSess($dono)->post('/forja/tarefas/planilha', ['arquivo' => Illuminate\Http\UploadedFile::fake()->createWithContent('a.csv', $csv)], ['Accept' => 'application/json'])->assertOk()->json();
    expect([$r['criadas'], McpTask::count()])->toBe([0, $n]);
});

it('UC-DEV-174 — a tela chama a pessoa pelo nome; o login fica só por dentro', function () {
    foreach (['defeitos', 'medidas', 'ciclos', 'versoes'] as $r) {
        Recursos::gravar($r, true);
    }
    $dono = dvDono();
    $beto = dvUser(['jana.mcp.usage.all'], null, ['first_name' => 'Beto', 'last_name' => 'Modelo']);
    $saiu = dvUser([], null, ['first_name' => 'Nina', 'last_name' => 'Que Saiu', 'allow_login' => 0]);
    dvT('NM', ['owner' => $beto->username, 'status' => 'done', 'completed_at' => now()->subHour()]);
    dvT('NS', ['owner' => $saiu->username]);
    dvT('NP', ['owner' => 'BETO', 'status' => 'done', 'completed_at' => now()->subHour()]);
    dvT('NC', ['owner' => 'claude', 'status' => 'done', 'completed_at' => now()->subHour()]);

    $medidas = dvDados($dono, '/forja/desenvolvimento/medidas');
    $quem = collect($medidas['semana']['saiu'])->pluck('quem', 'id');
    expect([$quem['DV-NM'], $quem['DV-NP'], $quem['DV-NC']])->toBe(['Beto Modelo', 'Beto Modelo', 'claude'])
        ->and(json_encode($medidas))->toContain('Nina Que Saiu')->not->toContain($beto->username);

    $v = dvLado($dono, '/desenvolvimento/versoes', ['produto' => 'online', 'numero' => '9.9', 'para' => '2027-03-20'])->assertOk()->json('id');
    dvLado($beto, "/desenvolvimento/versoes/{$v}/conferir", ['item' => 0, 'feito' => true]);
    dvLado($dono, "/desenvolvimento/versoes/{$v}/conferir", ['item' => 1, 'feito' => true])->assertOk();
    expect(json_encode(dvDados($dono, '/forja/desenvolvimento/versoes')))->not->toContain($dono->username)->not->toContain($beto->username);

    dvLado($dono, '/tarefas/DV-NS', ['owner' => $beto->username, 'vistos' => ['owner' => $saiu->username]])->assertOk();
    $t = dvSess($dono)->getJson('/forja/tarefas/DV-NS')->assertOk()->json('tarefa');
    // A escolha "Quem faz" continua gravando o login; o que se lê é o nome.
    expect([$t['quem'], $t['quem_nome']])->toBe([$beto->username, 'Beto Modelo'])
        ->and(json_encode([$t['historico'], $t['comentarios']]))->toContain('Beto Modelo')->not->toContain($beto->username)->not->toContain($dono->username);

    test()->flushHeaders();
    $recursos = dvSess($dono)->get('/forja/trabalho')->assertOk()->viewData('page')['props']['recursos'];
    expect(((array) $recursos['nomes'])[$beto->username])->toBe('Beto Modelo');
});
