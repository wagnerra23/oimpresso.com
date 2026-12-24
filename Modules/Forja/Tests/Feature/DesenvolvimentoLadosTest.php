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
    $url = "/forja/desenvolvimento/ciclos?ciclo={$agora->id}";
    $r = dvSess($eu)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) dvSess($eu)->get($url)->assertOk()->viewData('page')['version'], 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Forja/Desenvolvimento/Index', 'X-Inertia-Partial-Data' => 'dados'])->get($url)->assertOk()->json('props.dados.ritmo');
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
