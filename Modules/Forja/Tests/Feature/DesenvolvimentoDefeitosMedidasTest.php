<?php

declare(strict_types=1);
// @covers-us US-FORJA-030

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\Support\Errors\Audience;
use App\Support\Errors\Classification;
use App\Support\Errors\ErrorGrouper;
use App\Support\Errors\Severity;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Forja\Ai\Agents\AjudanteDaEquipeAgent;
use Modules\Forja\Services\Desenvolvimento\Contratos;
use Modules\Forja\Services\Desenvolvimento\Defeitos;
use Modules\Forja\Services\Desenvolvimento\HorasUteis;
use Modules\Forja\Services\Desenvolvimento\Medidas;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;

require_once __DIR__ . '/../Support/desenvolvimento.php';

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Defeitos no ar, medidas, contrato, regras prontas, ajustes e IA. */
beforeEach(function () {
    dvPreparar('defeitos', 'medidas');
    $this->travelTo('2027-03-17 10:00:00'); // quarta-feira
    DB::table('error_groups')->delete();
});

function dvAcao(User $quem, string $url, array $corpo = [], string $como = 'postJson'): TestResponse
{
    return dvSess($quem)->{$como}("/forja/desenvolvimento{$url}", $corpo);
}

/** O mesmo erro, no mesmo lugar, em cada empresa: um grupo por empresa, como o classificador faz. */
function dvErro(array $empresas = [98, 99], Severity $s = Severity::S1, string $local = 'VendaController.php:120', int $vezes = 1): string
{
    foreach ($empresas as $e) {
        for ($i = 0; $i < $vezes; $i++) {
            app(ErrorGrouper::class)->record(new Classification($s, Audience::CONSTRUTOR, 'app', sha1("{$local}{$e}"), ''), ['exception' => 'App\\Exceptions\\EstoqueNegativo', 'local' => $local]);
        }
    }

    return Defeitos::assinatura(['exception' => 'App\\Exceptions\\EstoqueNegativo', 'local' => $local], '');
}

it('UC-DEV-90 — o mesmo erro em várias empresas é um só, com quantas vezes e quantas empresas pegou', function () {
    $a = dvErro([98, 99, 97], vezes: 4);
    dvErro([98], Severity::S3, 'Outro.php:1');
    $l = app(Defeitos::class)->lista();
    expect($l)->toHaveCount(2)->and($l->first())->toMatchArray(['assinatura' => $a, 'erro' => 'EstoqueNegativo', 'local' => 'VendaController.php:120', 'vezes' => 12, 'empresas' => 3, 'gravidade' => 3, 'tarefa' => null]);
});

it('UC-DEV-91 — o erro vira tarefa num clique, com prazo pela gravidade; o segundo clique leva à mesma', function () {
    $a = dvErro();
    [$eu, $ela] = [dvEquipe(), dvEquipe()];
    $id = dvAcao($eu, "/defeitos/{$a}/tarefa", ['quem' => $ela->username])->assertOk()->json('id');
    expect(dvAcao($ela, "/defeitos/{$a}/tarefa")->assertOk()->json('id'))->toBe($id)->and(McpTask::where('title', 'like', 'EstoqueNegativo em%')->count())->toBe(1);
    $t = McpTask::where('task_id', $id)->first();
    // Gravidade 3 = 24 horas úteis: quarta 10h → 8 h hoje, 10 h quinta, 6 h sexta.
    expect([$t->type, $t->priority, $t->owner])->toBe(['bug', 'p1', $ela->username])
        ->and(DB::table('forja_dev_defeitos')->value('prazo_em'))->toBe('2027-03-19 14:00:00')
        ->and($t->description)->toContain('Empresas atingidas: 2');
    dvAcao($eu, '/defeitos/' . str_repeat('0', 40) . '/tarefa')->assertUnprocessable();
});

it('UC-DEV-92 — o erro que volta depois do conserto reabre a tarefa e avisa quem fez e o dono, uma vez só', function () {
    $a = dvErro();
    [$faz, $dono] = [dvEquipe(), dvDono()];
    $id = dvAcao($dono, "/defeitos/{$a}/tarefa", ['quem' => $faz->username])->json('id');
    McpTask::where('task_id', $id)->update(['status' => 'done', 'completed_at' => now()]);
    expect(app(Defeitos::class)->cuidar())->toBe(['resolvidos' => 1, 'voltaram' => 0, 'estouraram' => 0]);

    $this->travel(3)->hours();
    dvErro([99]);
    expect(app(Defeitos::class)->cuidar()['voltaram'])->toBe(1)->and(app(Defeitos::class)->cuidar()['voltaram'])->toBe(0)
        ->and(McpTask::where('task_id', $id)->value('status'))->toBe('doing')
        ->and(McpTask::where('task_id', $id)->value('completed_at'))->toBeNull();
    foreach ([$faz, $dono] as $u) {
        expect(DB::table('mcp_inbox_notifications')->where('user_id', $u->id)->where('body', "O defeito {$id} voltou")->count())->toBe(1);
    }
});

it('UC-DEV-93 — o erro que aparece entre o conserto e a versão no ar ainda é o antigo', function () {
    $a = dvErro();
    $id = dvAcao(dvEquipe(), "/defeitos/{$a}/tarefa")->json('id');
    McpTask::where('task_id', $id)->update(['status' => 'done', 'completed_at' => now()]);
    $this->travel(5)->hours();
    dvErro([98]);
    $this->travel(1)->hours();
    $v = DB::table('forja_dev_versoes')->insertGetId(['produto' => 'online', 'numero' => 'x1', 'situacao' => 'publicada', 'publicada_em' => now()]);
    DB::table('forja_dev_versao_tarefas')->insert(['versao_id' => $v, 'task_id' => $id]);
    expect(app(Defeitos::class)->cuidar()['voltaram'])->toBe(0);
    $this->travel(1)->hours();
    dvErro([98]);
    expect(app(Defeitos::class)->cuidar()['voltaram'])->toBe(1);
});

it('UC-DEV-94 — o prazo estourado avisa uma vez, e mudar a gravidade refaz o prazo', function () {
    $dono = dvDono();
    $a = dvErro(s: Severity::S0);
    $id = dvAcao($dono, "/defeitos/{$a}/tarefa")->json('id');
    expect(McpTask::where('task_id', $id)->value('priority'))->toBe('p0')->and(DB::table('forja_dev_defeitos')->value('prazo_em'))->toBe('2027-03-17 14:00:00');
    $this->travelTo('2027-03-17 14:01:00');
    expect(app(Defeitos::class)->cuidar()['estouraram'])->toBe(1)->and(app(Defeitos::class)->cuidar()['estouraram'])->toBe(0)
        ->and(app(Defeitos::class)->lista()->first()['estourou'])->toBeTrue();
    dvAcao($dono, "/defeitos/{$a}", ['gravidade' => 1])->assertOk();
    expect(app(Defeitos::class)->lista()->first()['estourou'])->toBeFalse();
});

it('UC-DEV-95 — guarda o que aconteceu, o que evita de novo e a versão que trouxe o defeito', function () {
    $v = DB::table('forja_dev_versoes')->insertGetId(['produto' => 'online', 'numero' => 'x2', 'situacao' => 'publicada', 'publicada_em' => now()->subDay()]);
    $a = dvErro();
    $eu = dvEquipe();
    dvAcao($eu, "/defeitos/{$a}", ['o_que_houve' => 'x'])->assertUnprocessable();
    dvAcao($eu, "/defeitos/{$a}/tarefa")->assertOk();
    dvAcao($eu, "/defeitos/{$a}", ['o_que_houve' => 'Duas vendas ao mesmo tempo', 'o_que_evita' => 'Travar a linha do estoque'])->assertOk();
    expect(app(Defeitos::class)->lista()->first())->toMatchArray(['versao' => 'x2', 'versao_id' => $v, 'o_que_houve' => 'Duas vendas ao mesmo tempo', 'o_que_evita' => 'Travar a linha do estoque']);
});

it('UC-DEV-96 — hora útil pula noite, fim de semana e feriado do RH', function () {
    $h = app(HorasUteis::class);
    $sexta = CarbonImmutable::parse('2027-03-19 17:00:00');
    expect($h->entre($sexta, CarbonImmutable::parse('2027-03-22 09:00:00')))->toBe(2.0)
        ->and($h->depois($sexta, 2)->toDateTimeString())->toBe('2027-03-22 09:00:00')
        ->and($h->entre(CarbonImmutable::parse('2027-03-20 08:00'), CarbonImmutable::parse('2027-03-21 20:00')))->toBe(0.0);
});

it('UC-DEV-100 — o relatório do cliente mostra pedidos, entregas, horas e prazo cumprido, só dele', function () {
    $dono = dvDono();
    dvAcao($dono, '/contratos/' . $this->cliente->id)->assertNotFound(); // Horas desligada
    Recursos::gravar('horas', true);
    dvAcao($dono, '/contratos/' . $this->cliente->id, ['prazos' => [4 => 2, 2 => 40]])->assertOk();
    $emp = (int) $this->cliente->id;
    $sinal = fn (int $empresa, int $grav, string $aberto, ?string $fechado) => tap(DB::table('voz_sinais')->insertGetId(['business_id' => $empresa, 'canal' => 'sistema', 'texto' => uniqid(), 'severidade' => $grav,
        'status' => $fechado ? 'closed' : 'pending', 'hash_origem' => hash('sha256', uniqid()), 'created_at' => $aberto]), fn ($id) => $fechado && DB::table('voz_sinal_movimentos')->insert(['business_id' => $empresa, 'sinal_id' => $id, 'acao' => 'fechado', 'created_at' => $fechado]));
    $sinal($emp, 4, '2027-03-10 09:00:00', '2027-03-10 10:30:00'); // 1,5 h, cabe em 2
    $sinal($emp, 4, '2027-03-12 17:00:00', '2027-03-15 10:00:00'); // sexta à segunda: 3 h úteis, estoura
    $sinal($emp, 2, '2027-03-17 09:00:00', null);                   // aberto e no prazo: não conta
    $sinal((int) $this->equipe->id, 4, '2027-03-10 09:00:00', null);
    DB::table('forja_dev_horas')->insert([['business_id' => $emp, 'user_id' => 1, 'dia' => '2027-03-11', 'minutos' => 120, 'cobra' => 1], ['business_id' => $emp, 'user_id' => 1, 'dia' => '2027-03-11', 'minutos' => 30, 'cobra' => 0]]);

    $r = dvAcao($dono, "/clientes/{$emp}/relatorio?mes=2027-03", [], 'getJson')->assertOk()->json('relatorio');
    expect($r)->toMatchArray(['pedidos' => 3, 'atendidos' => 2, 'no_prazo' => 1, 'fora_do_prazo' => 1, 'cumprido_pct' => 50, 'minutos_cobra' => 120, 'minutos_nao_cobra' => 30])
        ->and($r['chamados'][1]['horas_uteis'])->toEqual(3);
});

it('UC-DEV-101 — tempo até entregar conta do pedido do cliente, e as medidas de versão saem do registro', function () {
    McpTask::where('status', 'done')->update(['status' => 'cancelled']);
    $dono = dvDono();
    $this->travelTo('2027-03-07 10:00:00');
    $c = dvChamadoAceito($dono, dvUser([], $this->cliente));
    DB::table('voz_sinais')->where('id', $c)->update(['created_at' => '2027-03-05 10:00:00']);
    $this->travelTo('2027-03-17 10:00:00');
    McpTask::where('task_id', "CHAM-{$c}")->update(['status' => 'done', 'completed_at' => '2027-03-15 10:00:00', 'due_date' => '2027-03-14']);
    dvT('R1', ['status' => 'done', 'created_at' => '2027-03-15 10:00:00', 'completed_at' => '2027-03-16 10:00:00', 'due_date' => '2027-03-20']);
    dvT('R2', ['status' => 'done', 'created_at' => '2027-03-12 10:00:00', 'completed_at' => '2027-03-16 10:00:00']);
    DB::table('forja_dev_versoes')->insert([
        ['produto' => 'online', 'numero' => 'm1', 'situacao' => 'publicada', 'publicada_em' => '2027-03-10 10:00:00', 'desfeita_em' => null, 'normalizada_em' => null],
        ['produto' => 'online', 'numero' => 'm2', 'situacao' => 'desfeita', 'publicada_em' => '2027-03-11 10:00:00', 'desfeita_em' => '2027-03-11 11:00:00', 'normalizada_em' => '2027-03-11 13:00:00'],
    ]);
    $m = app(Medidas::class)->periodo(CarbonImmutable::parse('2027-03-03 10:00:00'), CarbonImmutable::parse('2027-03-17 10:00:00'));
    expect($m)->toMatchArray(['entregas' => 3, 'entregas_por_semana' => 1.5, 'dias_ate_entregar' => 4.0, 'no_prazo_pct' => 50, 'versoes' => 2, 'versoes_com_problema_pct' => 50, 'horas_ate_normalizar' => 3.0]);
});

it('UC-DEV-102 — a tarefa parada aparece, e a que alguém mexeu hoje não', function () {
    $velha = now()->subDays(9);
    dvT('P1', ['status' => 'doing']);
    dvT('P2', ['status' => 'doing']);
    McpTask::whereIn('task_id', ['DV-P1', 'DV-P2'])->toBase()->update(['updated_at' => $velha]);
    app(TaskCrudService::class)->comment('DV-P2', 'Quase lá', 'ana');
    expect(array_column(app(Medidas::class)->paradas(), 'dias', 'id'))->toMatchArray(['DV-P1' => 9])->not->toHaveKey('DV-P2');
});

it('UC-DEV-103 — o resumo da semana diz o que saiu, o que atrasou e o que espera o dono, e avisa na segunda uma vez', function () {
    McpTask::query()->update(['status' => 'cancelled']);
    dvT('W1', ['status' => 'done', 'completed_at' => '2027-03-20 10:00:00']);
    dvT('W2', ['due_date' => '2027-03-18 00:00:00']);
    dvT('W3', ['due_date' => '2027-03-22 00:00:00']); // vence hoje: não atrasou
    dvT('W4', ['status' => 'pending_approval', 'due_date' => '2027-03-01 00:00:00']);
    $dono = dvDono();
    $this->travelTo('2027-03-22 08:00:00'); // segunda
    $s = app(Medidas::class)->semana();
    expect([array_column($s['saiu'], 'id'), array_column($s['atrasou'], 'id'), array_column($s['espera'], 'id')])->toBe([['DV-W1'], ['DV-W2'], ['DV-W4']])
        ->and($s['frase'])->toBe('Na semana: 1 tarefa entregue, 1 atrasada e 1 esperando você.');
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    expect(DB::table('mcp_inbox_notifications')->where('user_id', $dono->id)->where('body', $s['frase'])->count())->toBe(1);
});

it('UC-DEV-104 — depois da entrega, compara o resultado esperado com o que aconteceu', function () {
    Recursos::gravar('tarefa_na_tela', true);
    $dono = dvDono();
    dvT('RES', ['status' => 'done', 'completed_at' => now()]);
    dvSess($dono)->postJson('/forja/tarefas/DV-RES', ['resultado_esperado' => 'Metade das ligações', 'resultado_obtido' => 'Um terço das ligações'])->assertOk();
    $x = DB::table('mcp_task_extras')->where('task_id', 'DV-RES')->first();
    expect($x->resultado_em)->not->toBeNull()->and($x->resultado_obtido)->toBe('Um terço das ligações');
});

it('UC-DEV-110 — a regra pronta avisa e passa adiante quando a tarefa muda, sem disparar em cadeia', function () {
    Recursos::gravar('regras_prontas', true);
    $dono = dvDono();
    [$testa, $espera] = [dvEquipe(), dvEquipe()];
    dvAcao($dono, '/ajustes/regras', ['nome' => 'Conferir', 'situacao' => 'review', 'tipo' => 'bug', 'acao' => 'quem', 'valor' => $testa->username, 'ligada' => true])->assertOk();
    dvAcao($dono, '/ajustes/regras', ['nome' => 'Solta quem esperava', 'situacao' => 'done', 'acao' => 'avisar_travadas', 'ligada' => true])->assertOk();
    dvAcao($dono, '/ajustes/regras', ['nome' => 'Desligada', 'situacao' => 'review', 'acao' => 'prioridade', 'valor' => 'p0'])->assertOk();
    dvAcao($dono, '/ajustes/regras', ['nome' => 'Errada', 'situacao' => 'review', 'acao' => 'quem', 'valor' => 'ninguem'])->assertUnprocessable();
    dvT('A1', ['status' => 'doing', 'type' => 'bug']);
    dvT('A2', ['status' => 'doing', 'type' => 'task']);
    dvT('A3', ['owner' => $espera->username]);
    $svc = app(TaskCrudService::class);
    $svc->link('DV-A3', 'DV-A1');
    $svc->update('DV-A1', ['status' => 'review'], 'ana');
    $svc->update('DV-A2', ['status' => 'review'], 'ana');
    expect(McpTask::where('task_id', 'DV-A1')->first()->only('owner', 'priority'))->toBe(['owner' => $testa->username, 'priority' => 'p2'])
        ->and(McpTask::where('task_id', 'DV-A2')->value('owner'))->toBeNull()
        ->and(DB::table('mcp_task_events')->where('task_id', 'DV-A1')->where('event_type', 'assigned')->value('author'))->toBe('regra');
    $svc->update('DV-A1', ['status' => 'done'], 'ana');
    expect(DB::table('mcp_inbox_notifications')->where('user_id', $espera->id)->where('body', 'DV-A1 terminou. DV-A3 já pode andar.')->count())->toBe(1);
});

it('UC-DEV-111 — só o dono liga as funções; a tela mostra só o que está ligado, e o cliente nunca entra', function () {
    [$dono, $eu, $cliente] = [dvDono(), dvEquipe(), dvUser([], $this->cliente)];
    DB::table('system')->updateOrInsert(['key' => 'vozdocliente_version'], ['value' => '0.1.0']); // o item do menu só existe com o módulo instalado, como em produção
    $abas = fn (): array => array_column(collect(dvSess($eu)->get('/forja/trabalho')->viewData('page')['props']['shell']['menu'])->firstWhere('label', 'Equipe')['ghosts'] ?? [], 'key');
    dvAcao($eu, '/ajustes/recursos/horas', ['ligado' => true])->assertForbidden();
    dvSess($eu)->get('/forja/desenvolvimento/horas')->assertNotFound();
    dvSess($eu)->get('/forja/desenvolvimento/ajustes')->assertNotFound();
    dvAcao($dono, '/ajustes/recursos/horas', ['ligado' => true])->assertOk();
    dvSess($eu)->get('/forja/desenvolvimento/horas')->assertOk();
    expect($abas())->toContain('lista', 'desenvolvimento');
    DB::table('system')->where('key', 'desenvolvimento_recursos')->update(['value' => '{}']);
    expect($abas())->toContain('lista')->not->toContain('desenvolvimento');
    Recursos::gravar('horas', true);
    Recursos::gravar('defeitos', true);
    dvSess($eu)->get('/forja/desenvolvimento')->assertRedirect('/forja/desenvolvimento/defeitos');
    dvSess($cliente)->get('/forja/desenvolvimento/horas')->assertForbidden();
    dvAcao($dono, '/ajustes/recursos/cliente_prazo', ['ligado' => true, 'empresas' => [$this->cliente->id]])->assertOk();
    expect(Recursos::ligado('cliente_prazo', (int) $this->cliente->id))->toBeTrue()->and(Recursos::ligado('cliente_prazo', (int) $this->equipe->id))->toBeFalse();
    dvAcao($dono, '/ajustes/recursos/inventado', ['ligado' => true])->assertNotFound();
});

it('UC-DEV-112 — cada aba responde com os dados dela', function (string $aba) {
    Recursos::gravar($aba, true);
    dvErro();
    $eu = dvEquipe();
    $v = app(App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    dvSess($eu)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $v, 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Partial-Component' => 'Forja/Desenvolvimento/Index', 'X-Inertia-Partial-Data' => 'dados'])
        ->get("/forja/desenvolvimento/{$aba}")->assertOk()->assertJsonStructure(['props' => ['dados']]);
})->with(['defeitos', 'ciclos', 'versoes', 'novidades', 'horas', 'medidas']);

it('UC-DEV-113 — a IA sugere título, parte e prioridade a partir do relato, sem dado pessoal, e nada é gravado', function () {
    Recursos::gravar('ia', true);
    $visto = null;
    app()->bind(LimiteDeIa::class, fn () => new class implements LimiteDeIa
    {
        public function estado(int $businessId): array
        {
            return ['respostas' => 0, 'franquia' => 9, 'parada' => false, 'conversa_parada' => false, 'volta_em' => ''];
        }

        public function usar(int $businessId, string $funcao, callable $chamada, ?int $userId = null): mixed
        {
            return $chamada();
        }
    });
    AjudanteDaEquipeAgent::fake(function (string $p) use (&$visto) {
        $visto = $p;

        return "```json\n{\"titulo\":\"Nota não sai com desconto\",\"modulo\":\"Vendas\",\"prioridade\":\"p0\",\"porque\":\"Impede de faturar\"}\n```";
    });
    $antes = McpTask::count();
    $r = dvSess(dvEquipe())->postJson('/forja/tarefas/sugerir', ['relato' => 'A nota não sai. Meu fone é (48) 99999-1234, email joao@x.com.br, CPF 123.456.789-09', 'modulos' => ['Vendas', 'Fiscal']])->assertOk()->json('sugestao'); // pii-allowlist (número fictício de teste)
    // Urgente quem diz é a pessoa.
    expect($r)->toBe(['titulo' => 'Nota não sai com desconto', 'modulo' => 'Vendas', 'prioridade' => 'p1', 'porque' => 'Impede de faturar'])
        ->and($visto)->not->toContain('99999')->not->toContain('joao@')->not->toContain('789-09')->and(McpTask::count())->toBe($antes);
});

it('UC-DEV-114 — quando o limite de IA do mês acaba, a IA não é chamada e a tela diz por quê', function () {
    Recursos::gravar('ia', true);
    AjudanteDaEquipeAgent::fake()->preventStrayPrompts();
    $limite = Mockery::mock(LimiteDeIa::class);
    $limite->shouldReceive('usar')->once()->with((int) $this->equipe->id, 'desenvolvimento.triagem', Mockery::any(), Mockery::any())->andThrow(new LimiteDeIaAtingido(['respostas' => 9, 'franquia' => 9, 'parada' => true, 'conversa_parada' => true, 'volta_em' => '2027-04-01']));
    app()->instance(LimiteDeIa::class, $limite);
    $r = dvSess(dvEquipe())->postJson('/forja/tarefas/sugerir', ['relato' => 'A nota não sai com desconto', 'modulos' => []]);
    $r->assertStatus(429);
    expect($r->json('message'))->toContain('A IA volta em 01/04');
    AjudanteDaEquipeAgent::assertNeverPrompted();
    Recursos::gravar('ia', false);
    dvSess(dvEquipe())->postJson('/forja/tarefas/sugerir', ['relato' => 'A nota não sai com desconto', 'modulos' => []])->assertNotFound();
});

it('UC-DEV-115 — com tudo desligado, o comando da equipe não escreve nada', function () {
    DB::table('system')->where('key', 'desenvolvimento_recursos')->delete();
    dvErro();
    $antes = [DB::table('forja_dev_versoes')->count(), DB::table('mcp_inbox_notifications')->count(), McpTask::count()];
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    expect([DB::table('forja_dev_versoes')->count(), DB::table('mcp_inbox_notifications')->count(), McpTask::count()])->toBe($antes);
});

it('UC-DEV-116 — a versão instalada de cada cliente vem do que os computadores informaram, a mais nova', function () {
    Recursos::gravar('versoes', true);
    foreach (['7.9', '7.40', '7.12'] as $i => $v) {
        DB::table('licenca_computador')->insert(['business_id' => $this->cliente->id, 'hd' => "HD{$i}", 'versao_exe' => $v]);
    }
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    expect(DB::table('forja_dev_versao_empresas')->where('business_id', $this->cliente->id)->where('produto', 'instalado')->value('numero'))->toBe('7.40');
});

it('UC-DEV-120 — quem relatou pede e some do chamado: o nome, o contato e o documento, também do texto', function () {
    $quem = dvUser(['first_name' => 'Marlene'], $this->cliente);
    $c = dvChamadoAceito($dono = dvDono(), $quem);
    DB::table('voz_sinais')->where('id', $c)->update(['autor_nome' => 'Marlene', 'texto' => 'Aqui é a Marlene, (48) 99999-1234, marlene@x.com.br. A nota não sai.', 'resposta' => 'Marlene, ficou pronto.']);
    DB::table('voz_sinal_movimentos')->insert(['business_id' => $this->cliente->id, 'sinal_id' => $c, 'acao' => 'voltou', 'motivo' => 'Ainda acontece. Marlene', 'user_id' => $quem->id, 'autor_nome' => 'Marlene', 'created_at' => now()]);
    $url = "/voz-do-cliente/{$c}/esquecer";
    dvSess($dono)->post($url)->assertNotFound();
    Recursos::gravar('apagar_relator', true);
    dvSess(dvEquipe())->post($url)->assertForbidden();
    // Aberto, ainda há resposta a dar para a pessoa.
    dvSess($dono)->post($url)->assertSessionHasErrors('acao');
    DB::table('voz_sinais')->where('id', $c)->update(['status' => 'closed']);
    dvSess($dono)->post($url)->assertSessionHasNoErrors();
    $linhas = json_encode([DB::table('voz_sinais')->find($c), DB::table('voz_sinal_movimentos')->where('sinal_id', $c)->get()], JSON_UNESCAPED_UNICODE);
    expect($linhas)->not->toContain('Marlene')->not->toContain('99999')->not->toContain('marlene@')->toContain('A nota não sai.')
        ->and(DB::table('voz_sinais')->where('id', $c)->value('user_id'))->toBeNull();
});

it('UC-DEV-121 — a moldura só leva novidade, plano e aviso com a chave da empresa ligada', function () {
    $cliente = dvUser([], $this->cliente);
    $moldura = function (App\User $u): ?array {
        $this->actingAs($u)->withSession(['user.business_id' => $u->business_id]);
        $r = request();
        $r->setUserResolver(fn () => $u);
        $r->setLaravelSession(app('session.store'));

        return value(app(App\Http\Middleware\HandleInertiaRequests::class)->share($r)['shell']['do_sistema']);
    };
    expect($moldura($cliente))->toBeNull();
    Recursos::gravar('novidades', true);
    Recursos::gravar('cliente_novidades', [(int) $this->cliente->id]);
    DB::table('forja_dev_novidades')->insert(['tipo' => 'problema', 'titulo' => 'Notas demorando', 'texto' => 'Estamos vendo.', 'situacao' => 'publicada', 'publicada_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
    expect($moldura($cliente))->toMatchArray(['novidades' => true, 'plano' => false])->and($moldura($cliente)['aviso']['titulo'])->toBe('Notas demorando')
        ->and($moldura(dvEquipe()))->toBeNull();
});

it('UC-DEV-122 — a lista da Equipe só recebe o que muda tarefa com a função ligada', function () {
    $eu = dvEquipe();
    $props = fn () => dvSess($eu)->get('/forja/trabalho')->assertOk()->viewData('page')['props'];
    expect($props()['recursos'])->toBeNull();
    Recursos::gravar('tarefa_na_tela', true);
    expect($props()['recursos'])->toMatchArray(['tarefa' => true, 'fila' => false])->and(array_column($props()['recursos']['pessoas'], 'usuario'))->toContain($eu->username)
        ->and($props()['dono'])->toBeFalse();
});

it('UC-DEV-123 — cada equipe vê a própria fila, os próprios números e o que espera da outra', function () {
    Recursos::gravar('tarefa_na_tela', true);
    Recursos::gravar('fila_por_resultado', true);
    Recursos::gravar('ciclos', true);
    McpTask::query()->update(['status' => 'cancelled']);
    $eu = dvEquipe();
    $dev = DB::table('mcp_jira_projects')->where('key', 'DEV')->value('id');
    $outro = DB::table('mcp_jira_projects')->where('key', '!=', 'DEV')->first(['id', 'key']);
    $notas = DB::table('forja_dev_equipes')->insertGetId(['nome' => 'Notas', 'projetos' => json_encode(['DEV'])]);
    $app = DB::table('forja_dev_equipes')->insertGetId(['nome' => 'Aplicativo', 'projetos' => json_encode([$outro->key])]);
    $ciclo = fn (int $projeto, string $nome) => DB::table('mcp_cycles')->insertGetId(['project_id' => $projeto, 'key' => $nome, 'name' => $nome, 'start_date' => '2027-03-15', 'end_date' => '2027-03-26', 'goal' => 'm', 'status' => 'planning', 'created_at' => now(), 'updated_at' => now()]);
    [$c1, $c2] = [$ciclo($dev, 'DVN'), $ciclo($outro->id, 'DVA')];
    dvT('E1', ['project_id' => $dev, 'cycle_id' => $c1, 'blocked_by' => ['DV-E2']]);
    dvT('E2', ['project_id' => $outro->id, 'cycle_id' => $c2]);
    dvT('E3', ['project_id' => $dev, 'status' => 'done', 'completed_at' => now()->subHour()]);

    $lista = fn (int $e) => collect(app(Modules\Forja\Services\TrabalhoService::class)->build(['equipe' => $e] + Modules\Forja\Services\TrabalhoService::filtrosPadrao())['tasks'])->pluck('task_id')->all();
    expect($lista($notas))->toContain('DV-E1')->not->toContain('DV-E2')->and($lista($app))->toContain('DV-E2')->not->toContain('DV-E1');
    expect(array_column(dvSess($eu)->getJson("/forja/tarefas/fila?equipe={$app}")->assertOk()->json('fila'), 'id'))->toBe(['DV-E2']);
    $entregas = fn (int $e) => app(Medidas::class)->periodo(CarbonImmutable::now()->subDays(7), CarbonImmutable::now(), $e)['entregas'];
    expect([$entregas($notas), $entregas($app)])->toBe([1, 0]);

    $plano = collect(app(Modules\Forja\Services\Desenvolvimento\Ciclos::class)->planos())->keyBy('id');
    expect($plano[$c1])->toMatchArray(['equipe' => 'Notas', 'tarefas' => 1, 'prontas' => 0])
        ->and($plano[$c1]['espera'])->toHaveCount(1)->and($plano[$c1]['espera'][0])->toMatchArray(['id' => 'DV-E1', 'de' => 'DV-E2', 'de_equipe' => 'Aplicativo'])
        ->and($plano[$c2]['espera'])->toBe([]);
});

it('UC-DEV-124 — a ajuda no chamado é só para a equipe e com a chave ligada', function () {
    $ajuda = fn (User $u) => dvSess($u)->get('/voz-do-cliente')->assertOk()->viewData('page')['props']['ajuda'];
    $dono = dvDono();
    // Os nomes da equipe não dependem de chave: servem para escolher quem faz ao aceitar (UC-VOZ-44).
    $eu = ['login' => $dono->username, 'nome' => trim($dono->first_name . ' ' . $dono->last_name)];
    $sem = $ajuda($dono);
    expect($sem['equipe'])->toContain($eu)->and(Illuminate\Support\Arr::except($sem, 'equipe'))->toBe(['parecidas' => false, 'ia' => false, 'esquecer' => false]);
    dvSess($dono)->postJson('/forja/tarefas/rascunho', ['texto' => 'PEDIDO: a nota não sai'])->assertNotFound();
    Recursos::gravar('tarefa_na_tela', true);
    Recursos::gravar('ia', true);
    expect(Illuminate\Support\Arr::except($ajuda($dono), 'equipe'))->toBe(['parecidas' => true, 'ia' => true, 'esquecer' => false]);
    // O rascunho volta para a pessoa ler; o chamado não muda.
    app()->bind(LimiteDeIa::class, fn () => tap(Mockery::mock(LimiteDeIa::class), fn ($m) => $m->shouldReceive('usar')->andReturnUsing(fn ($e, $f, $chamada) => $chamada())));
    AjudanteDaEquipeAgent::fake(['O desconto agora sai na nota.']);
    $antes = DB::table('voz_sinal_movimentos')->count();
    expect(dvSess($dono)->postJson('/forja/tarefas/rascunho', ['texto' => 'PEDIDO: a nota não sai'])->assertOk()->json('texto'))->toBe('O desconto agora sai na nota.')
        ->and(DB::table('voz_sinal_movimentos')->count())->toBe($antes);
    // Quem só tria pela empresa cliente não chega nas tarefas da plataforma, nem nos nomes da equipe.
    expect($ajuda(dvUser(['vozdocliente.triar'], $this->cliente)))->toBe(['parecidas' => false, 'ia' => false, 'esquecer' => false, 'equipe' => []]);
});

it('UC-DEV-125 — acha a tarefa pelo número, por parte do título e por quem faz', function () {
    dvT('ACHA', ['title' => 'Etiqueta torta na impressora', 'owner' => 'marialva']);
    foreach (['DV-ACHA', 'etiqueta torta', 'marialva'] as $q) {
        expect(collect(app(Modules\Forja\Services\TrabalhoService::class)->build(['q' => $q] + Modules\Forja\Services\TrabalhoService::filtrosPadrao())['tasks'])->pluck('task_id')->all())->toBe(['DV-ACHA']);
    }
});

it('UC-DEV-126 — a nota de quem pediu aparece na tarefa entregue', function () {
    Recursos::gravar('tarefa_na_tela', true);
    dvT('NT', ['status' => 'done']);
    DB::table('forja_dev_avaliacoes')->insert(['business_id' => $this->cliente->id, 'task_id' => 'DV-NT', 'user_id' => dvUser([], $this->cliente)->id, 'nota' => 4, 'texto' => 'Ficou bom', 'created_at' => now(), 'updated_at' => now()]);
    expect(dvSess(dvEquipe())->getJson('/forja/tarefas/DV-NT')->json('tarefa.notas'))->toBe([['nota' => 4, 'texto' => 'Ficou bom']]);
});
