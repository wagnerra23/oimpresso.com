<?php

declare(strict_types=1);
// @covers-us US-FORJA-030

use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;
use Modules\Forja\Services\Desenvolvimento\Versoes;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\CorrecaoNoAr;

require_once __DIR__ . '/../Support/desenvolvimento.php';

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Versões, novidades e o que o cliente vê do trabalho. */
beforeEach(fn () => dvPreparar('versoes', 'novidades'));

function dvPainel(User $quem, string $url, array $corpo = []): TestResponse
{
    return dvSess($quem)->postJson("/forja/desenvolvimento{$url}", $corpo);
}

/** Planeja, inclui as tarefas, confere tudo e publica. */
function dvVersaoNoAr(User $quem, string $numero, array $tarefas, ?array $empresas = null): int
{
    $id = dvPainel($quem, '/versoes', ['produto' => 'online', 'numero' => $numero])->assertOk()->json('id');
    dvPainel($quem, "/versoes/{$id}/incluir", ['tarefas' => $tarefas])->assertOk();
    foreach (array_keys(Versoes::CONFERENCIA) as $i) {
        dvPainel($quem, "/versoes/{$id}/conferir", ['item' => $i, 'feito' => true])->assertOk();
    }
    dvPainel($quem, "/versoes/{$id}/publicar", ['empresas' => $empresas])->assertOk();

    return $id;
}

function dvLer(User $quem): array
{
    return dvSess($quem)->getJson('/novidades')->assertOk()->json();
}

it('UC-DEV-50 — publicar a versão termina o que estava em conferência e só aí responde a quem pediu', function () {
    $dono = dvDono();
    $relator = dvUser([], $this->cliente);
    $c = dvChamadoAceito($dono, $relator);
    McpTask::where('task_id', "CHAM-{$c}")->update(['status' => 'review']);
    expect(DB::table('voz_sinais')->where('id', $c)->value('resposta'))->toBeNull();

    $v = dvVersaoNoAr($dono, '8.1', ["CHAM-{$c}"]);
    expect(McpTask::where('task_id', "CHAM-{$c}")->value('status'))->toBe('done')
        ->and(DB::table('voz_sinais')->where('id', $c)->value('resposta'))->toStartWith('Ficou pronto')
        ->and((array) DB::table('forja_dev_versoes')->where('id', $v)->first(['numero', 'situacao', 'publicada_por']))->toBe(['numero' => '8.1', 'situacao' => 'publicada', 'publicada_por' => $dono->id]);
    // A tarefa diz em que versão saiu.
    Recursos::gravar('tarefa_na_tela', true);
    expect(dvSess($dono)->getJson("/forja/tarefas/CHAM-{$c}")->json('tarefa.versao.numero'))->toBe('8.1');
});

it('UC-DEV-51 — a versão diz o que falta, e não sai com tarefa aberta, conferência pela metade ou em dia fechado', function () {
    $eu = dvEquipe();
    dvT('F', ['status' => 'doing']);
    $id = dvPainel($eu, '/versoes', ['produto' => 'online', 'numero' => '8.2'])->json('id');
    dvPainel($eu, "/versoes/{$id}/incluir", ['tarefas' => ['DV-F']])->assertOk();
    expect(dvPainel($eu, "/versoes/{$id}/publicar")->assertUnprocessable()->json('msg'))->toContain('falta terminar 1 tarefa')->toContain('falta conferir 5 itens');

    McpTask::where('task_id', 'DV-F')->update(['status' => 'review']);
    foreach (range(0, 4) as $i) {
        dvPainel($eu, "/versoes/{$id}/conferir", ['item' => $i, 'feito' => true])->assertOk();
    }
    dvPainel($eu, '/dias', ['de' => now()->toDateString(), 'ate' => now()->addDay()->toDateString(), 'motivo' => 'fechamento do mês'])->assertOk();
    expect(dvPainel($eu, "/versoes/{$id}/publicar")->assertUnprocessable()->json('msg'))->toContain('hoje não se publica (fechamento do mês)');

    // A correção urgente sai mesmo assim, e aponta a versão que conserta.
    dvT('U', ['status' => 'review', 'type' => 'bug']);
    $u = dvPainel($eu, '/versoes', ['produto' => 'online', 'numero' => '8.1.1', 'urgente' => true, 'corrige' => $id])->json('id');
    dvPainel($eu, "/versoes/{$u}/incluir", ['tarefas' => ['DV-U']])->assertOk();
    dvPainel($eu, "/versoes/{$u}/publicar")->assertOk();
    expect(dvSituacao('U'))->toBe('done')->and((int) DB::table('forja_dev_versoes')->where('id', $u)->value('corrige_id'))->toBe($id);
    // O mesmo número não se repete no mesmo produto; no outro, pode.
    dvPainel($eu, '/versoes', ['produto' => 'online', 'numero' => '8.2'])->assertUnprocessable();
    dvPainel($eu, '/versoes', ['produto' => 'instalado', 'numero' => '8.2'])->assertOk();
});

it('UC-DEV-52 — a versão que deu problema é marcada como desfeita, com o motivo, e o registro fica', function () {
    $eu = dvEquipe();
    dvT('K', ['status' => 'review']);
    $v = dvVersaoNoAr($eu, '9.0', ['DV-K']);
    dvPainel($eu, "/versoes/{$v}/desfazer", ['motivo' => ''])->assertUnprocessable();
    dvPainel($eu, "/versoes/{$v}/desfazer", ['motivo' => 'A venda parou de gravar'])->assertOk();
    dvPainel($eu, "/versoes/{$v}/desfazer", ['motivo' => 'De novo'])->assertUnprocessable();
    dvPainel($eu, "/versoes/{$v}/normalizou")->assertOk();
    $l = DB::table('forja_dev_versoes')->find($v);
    expect([$l->situacao, $l->desfeita_motivo, $l->publicada_em !== null, $l->normalizada_em !== null])->toBe(['desfeita', 'A venda parou de gravar', true, true])
        ->and(DB::table('forja_dev_versao_tarefas')->where('versao_id', $v)->count())->toBe(1);
});

it('UC-DEV-53 — a publicação se registra sozinha uma vez por código, só com o que terminou desde a anterior', function () {
    $svc = app(Versoes::class);
    $t0 = CarbonImmutable::parse('2027-01-10 10:00:00');
    dvT('901', ['status' => 'done', 'completed_at' => $t0->subDays(3)]);
    expect($svc->registrarSozinha('online', str_repeat('a', 40), $t0))->toBeInt()
        ->and($svc->registrarSozinha('online', str_repeat('a', 40), $t0->addMinutes(10)))->toBeNull();

    dvT('902', ['status' => 'done', 'completed_at' => $t0->addHour()]);
    dvT('903', ['status' => 'done', 'completed_at' => $t0->addHour()]);
    DB::table('mcp_git_links')->insert(['task_id' => 'DV-902', 'action' => 'pr_merged', 'repo_full_name' => 'a/b', 'pr_number' => 1]);
    $b = $svc->registrarSozinha('online', str_repeat('b', 40), $t0->addHours(3));
    // Só a que tem código juntado; a antiga e a sem código ficam fora.
    expect(DB::table('forja_dev_versao_tarefas')->where('versao_id', $b)->pluck('task_id')->all())->toBe(['DV-902'])
        ->and(DB::table('forja_dev_versoes')->where('id', $b)->value('numero'))->toBe('2027.01.10-2');

    // O código que está no ar é lido da pasta, solto ou empacotado.
    $dir = sys_get_temp_dir() . '/dv-' . uniqid();
    mkdir("{$dir}/.git/refs/heads", 0777, true);
    file_put_contents("{$dir}/.git/HEAD", "ref: refs/heads/main\n");
    expect(Versoes::commitNoAr($dir))->toBeNull();
    file_put_contents("{$dir}/.git/packed-refs", "# pack\n" . str_repeat('c', 40) . " refs/heads/main\n");
    expect(Versoes::commitNoAr($dir))->toBe(str_repeat('c', 40));
    file_put_contents("{$dir}/.git/refs/heads/main", str_repeat('d', 40) . "\n");
    expect(Versoes::commitNoAr($dir))->toBe(str_repeat('d', 40));
});

it('UC-DEV-54 — a versão pode sair para uma empresa primeiro; a resposta e a novidade só valem para as outras quando liberar', function () {
    Recursos::gravar('cliente_novidades', true);
    $dono = dvDono();
    [$aqui, $la] = [dvUser([], $this->equipe), dvUser([], $this->cliente)];
    $c = dvChamadoAceito($dono, $la);
    McpTask::where('task_id', "CHAM-{$c}")->update(['status' => 'review']);
    $v = dvVersaoNoAr($dono, '9.1', ["CHAM-{$c}"], [$this->equipe->id]);
    $n = dvPainel($dono, "/novidades/da-versao/{$v}")->assertOk()->json('id');
    DB::table('forja_dev_novidades')->where('id', $n)->update(['modulos' => null]);
    dvPainel($dono, "/novidades/{$n}/publicar")->assertOk();

    expect(McpTask::where('task_id', "CHAM-{$c}")->value('status'))->toBe('review')
        ->and(array_column(dvLer($aqui)['novidades'], 'id'))->toContain($n)
        ->and(array_column(dvLer($la)['novidades'], 'id'))->not->toContain($n);

    dvPainel($dono, "/versoes/{$v}/liberar")->assertOk();
    expect(McpTask::where('task_id', "CHAM-{$c}")->value('status'))->toBe('done')
        ->and(array_column(dvLer($la)['novidades'], 'id'))->toContain($n);
});

it('UC-DEV-55 — a novidade nasce rascunho tirado das tarefas; só o dono publica, e antes disso o cliente não vê', function () {
    Recursos::gravar('cliente_novidades', true);
    $eu = dvEquipe();
    $cliente = dvUser([], $this->cliente);
    dvT('N1', ['status' => 'review', 'title' => 'Saldo aparece na venda', 'type' => 'task', 'module' => 'Vendas']);
    dvT('N2', ['status' => 'review', 'title' => 'Nota com desconto', 'type' => 'bug', 'module' => 'Vendas']);
    dvT('N3', ['status' => 'review', 'title' => 'Trocar a biblioteca X', 'type' => 'chore', 'module' => 'Infra']);
    $v = dvVersaoNoAr($eu, '9.2', ['DV-N1', 'DV-N2', 'DV-N3']);
    $n = dvPainel($eu, "/novidades/da-versao/{$v}")->assertOk()->json('id');
    $r = DB::table('forja_dev_novidades')->find($n);
    expect($r->situacao)->toBe('rascunho')->and($r->texto)->toBe("Novo:\n- Saldo aparece na venda\n\nCorrigido:\n- Nota com desconto")
        // De novo devolve o mesmo rascunho.
        ->and(dvPainel($eu, "/novidades/da-versao/{$v}")->json('id'))->toBe($n);
    DB::table('forja_dev_novidades')->where('id', $n)->update(['modulos' => null]);

    expect(dvLer($cliente)['novidades'])->toBe([]);
    dvPainel($eu, "/novidades/{$n}/publicar")->assertUnprocessable()->assertJsonPath('msg', 'Só o dono pode publicar para os clientes.');
    expect(dvLer($cliente)['novidades'])->toBe([]);
    dvPainel(dvDono(), "/novidades/{$n}/publicar")->assertOk();
    expect(dvLer($cliente)['novidades'][0]['titulo'])->toBe('O que mudou na versão 9.2');
    // Publicada não muda por baixo; retirada some.
    dvPainel($eu, '/novidades', ['id' => $n, 'tipo' => 'novidade', 'titulo' => 'Outro', 'texto' => 'Outro'])->assertUnprocessable();
    dvPainel(dvDono(), "/novidades/{$n}/retirar")->assertOk();
    expect(dvLer($cliente)['novidades'])->toBe([]);
});

it('UC-DEV-56 — o cliente só recebe a novidade da parte que usa e com a chave ligada para a empresa dele', function () {
    $dono = dvDono();
    $cliente = dvUser([], $this->cliente);
    foreach (['Parte Que Ninguém Tem' => 'De outra parte', null => 'Para todos'] as $modulo => $titulo) {
        $id = dvPainel($dono, '/novidades', ['tipo' => 'novidade', 'titulo' => $titulo, 'texto' => 'Texto', 'modulos' => $modulo ? [$modulo] : []])->json('id');
        dvPainel($dono, "/novidades/{$id}/publicar")->assertOk();
    }
    dvSess($cliente)->getJson('/novidades')->assertNotFound();
    Recursos::gravar('cliente_novidades', [(int) $this->equipe->id]);
    dvSess($cliente)->getJson('/novidades')->assertNotFound();
    Recursos::gravar('cliente_novidades', [(int) $this->cliente->id]);
    expect(array_column(dvLer($cliente)['novidades'], 'titulo'))->toBe(['Para todos']);

    // Quem enxerga a parte no menu recebe.
    $quem = User::find($cliente->id);
    $svc = app(Modules\Forja\Services\Desenvolvimento\Novidades::class);
    expect($svc->doCliente($quem, ['parte que ninguem tem'])->pluck('titulo')->all())->toContain('De outra parte');
});

it('UC-DEV-57 — a equipe sabe quantas empresas leram, e quem leu não conta duas vezes', function () {
    Recursos::gravar('cliente_novidades', true);
    $dono = dvDono();
    $n = dvPainel($dono, '/novidades', ['tipo' => 'novidade', 'titulo' => 'Lida', 'texto' => 'Texto'])->json('id');
    dvPainel($dono, "/novidades/{$n}/publicar")->assertOk();
    foreach ([$a = dvUser([], $this->cliente), $a, dvUser([], $this->cliente), dvUser([], $this->equipe)] as $quem) {
        dvSess($quem)->postJson('/novidades/lidas')->assertOk();
    }
    $l = app(Modules\Forja\Services\Desenvolvimento\Novidades::class)->daEquipe()->firstWhere('id', $n);
    expect([$l['empresas_leram'], $l['pessoas_leram']])->toBe([2, 3])->and(dvLer($a)['novidades'][0]['lida'])->toBeTrue();
});

it('UC-DEV-58 — manutenção marcada e problema no sistema ficam no alto da tela até acabar', function () {
    Recursos::gravar('cliente_novidades', true);
    $dono = dvDono();
    $cliente = dvUser([], $this->cliente);
    $svc = app(Modules\Forja\Services\Desenvolvimento\Novidades::class);
    dvPainel($dono, '/novidades', ['tipo' => 'manutencao', 'titulo' => 'Sem data', 'texto' => 'x'])->assertUnprocessable();
    $m = dvPainel($dono, '/novidades', ['tipo' => 'manutencao', 'titulo' => 'Manutenção no domingo', 'texto' => 'O sistema para das 6h às 7h.', 'inicio' => now()->addDays(10)->toDateTimeString(), 'fim' => now()->addDays(10)->addHour()->toDateTimeString()])->json('id');
    expect($svc->noAlto($cliente))->toBeNull();
    dvPainel($dono, "/novidades/{$m}/publicar")->assertOk();
    expect($svc->noAlto($cliente))->toBeNull(); // falta muito
    $this->travel(8)->days();
    expect($svc->noAlto($cliente)['titulo'])->toBe('Manutenção no domingo');
    $this->travelBack();

    $p = dvPainel($dono, '/novidades', ['tipo' => 'problema', 'titulo' => 'Notas demorando', 'texto' => 'A Sefaz está lenta.'])->json('id');
    dvPainel($dono, "/novidades/{$p}/publicar")->assertOk();
    dvPainel($dono, "/novidades/{$p}/atualizar", ['texto' => 'Voltando aos poucos.'])->assertOk();
    expect($svc->noAlto($cliente)['atualizacoes'][0]['texto'])->toBe('Voltando aos poucos.');
    dvPainel($dono, "/novidades/{$p}/atualizar", ['texto' => 'Resolvido.', 'resolvido' => true])->assertOk();
    expect($svc->noAlto($cliente))->toBeNull();
});

it('UC-DEV-59 — o cliente vê só o plano que o dono escolheu mostrar, sem nada interno, e apoia em vez de abrir outro', function () {
    Recursos::gravar('cliente_plano', true);
    Recursos::gravar('tarefa_na_tela', true);
    $dono = dvDono();
    $cliente = dvUser([], $this->cliente);
    dvT('INTERNA', ['title' => 'Segredo interno', 'owner' => 'fulano']);
    dvT('PLANO', ['title' => 'Refatorar o módulo de saldo', 'owner' => 'fulano', 'status' => 'doing']);
    dvSess($dono)->postJson('/forja/tarefas/DV-PLANO', ['titulo_publico' => 'Saldo do cliente na venda', 'prazo_cliente' => '2027-03-01'])->assertOk();

    $r = dvSess($cliente)->getJson('/novidades')->assertOk();
    $item = collect($r->json('plano'))->firstWhere('titulo', 'Saldo do cliente na venda');
    expect($item['situacao'])->toBe('Em andamento')->and($item['prazo'])->toBe('2027-03-01')->and($item['apoiei'])->toBeFalse()
        ->and($r->getContent())->not->toContain('Segredo')->not->toContain('Refatorar')->not->toContain('fulano')->not->toContain('DV-');
    dvSess($cliente)->postJson("/novidades/plano/{$item['id']}")->assertOk()->assertJsonPath('apoiei', true);
    expect(DB::table('forja_dev_apoios')->where('task_id', 'DV-PLANO')->count())->toBe(1);
    // Conta como cliente esperando na fila.
    Recursos::gravar('fila_por_resultado', true);
    expect(collect(dvSess($dono)->getJson('/forja/tarefas/fila')->json('fila'))->firstWhere('id', 'DV-PLANO')['clientes'])->toBe(1);
    dvSess($cliente)->postJson("/novidades/plano/{$item['id']}")->assertOk()->assertJsonPath('apoiei', false);
    expect(DB::table('forja_dev_apoios')->where('task_id', 'DV-PLANO')->count())->toBe(0);
});

it('UC-DEV-60 — quem pediu vê o prazo prometido, é avisado quando muda, e diz se ficou bom', function () {
    foreach (['tarefa_na_tela', 'cliente_prazo', 'cliente_nota'] as $r) {
        Recursos::gravar($r, true);
    }
    $dono = dvDono();
    $relator = dvUser([], $this->cliente);
    $c = dvChamadoAceito($dono, $relator);
    $meu = fn () => collect(dvSess($relator)->getJson('/voz-do-cliente/meus')->json('chamados'))->firstWhere('id', $c);
    expect($meu()['prazo'])->toBeNull()->and($meu()['nova'])->toBeFalse();

    dvSess($dono)->postJson("/forja/tarefas/CHAM-{$c}", ['prazo_cliente' => '2027-02-10'])->assertOk();
    expect($meu()['prazo'])->toBe('2027-02-10')->and($meu()['nova'])->toBeTrue();
    // Desligada para a empresa, o prazo não aparece.
    Recursos::gravar('cliente_prazo', [(int) $this->equipe->id]);
    expect($meu()['prazo'])->toBeNull();

    dvSess($relator)->postJson("/novidades/nota/CHAM-{$c}", ['nota' => 5])->assertUnprocessable(); // ainda não terminou
    McpTask::where('task_id', "CHAM-{$c}")->update(['status' => 'done', 'completed_at' => now()]);
    dvSess(dvUser([], $this->cliente))->postJson("/novidades/nota/CHAM-{$c}", ['nota' => 1])->assertUnprocessable(); // não pediu
    dvSess($relator)->postJson("/novidades/nota/CHAM-{$c}", ['nota' => 4, 'texto' => 'Resolveu'])->assertOk();
    dvSess($relator)->postJson("/novidades/nota/CHAM-{$c}", ['nota' => 5])->assertOk();
    expect(DB::table('forja_dev_avaliacoes')->where('task_id', "CHAM-{$c}")->pluck('nota')->all())->toBe([5]);
});

it('UC-DEV-61 — a equipe sabe em que versão está cada cliente', function () {
    $svc = app(Versoes::class);
    $svc->vista((int) $this->cliente->id, 'instalado', '7.40');
    $svc->vista((int) $this->cliente->id, 'instalado', '7.41');
    expect($svc->porEmpresa()->where('business_id', $this->cliente->id)->pluck('numero')->all())->toBe(['7.41']);
});

/** O que o git do servidor responde: os PRs no ar. */
function dvNoAr(int ...$prs): void
{
    Process::swap(new Illuminate\Process\Factory());
    Process::fake(['*' => Process::result(implode("\n", array_map(fn (int $n): string => "fix: algo (#{$n})", $prs)) ?: 'docs: nada')]);
}

/** @return array<string, mixed> */
function dvEntrega(int $pr, ?string $novidade): array
{
    return ['custom_fields' => ['entrega' => array_filter(['link' => "https://github.com/wagnerra23/oimpresso.com/pull/{$pr}", 'novidade' => $novidade])], 'status' => 'done', 'completed_at' => now()];
}

function dvRascunhos(): Illuminate\Support\Collection
{
    return DB::table('forja_dev_novidades as n')->join('forja_dev_novidade_tarefas as t', 't.novidade_id', '=', 'n.id')
        ->where('t.task_id', 'like', 'DV-S%')->orderBy('n.id')->get(['n.*', 't.task_id']);
}

it('UC-DEV-176 — na segunda, o que já está no ar e tem linha para o cliente vira um rascunho só; o resto espera', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 09:00:00', 'America/Sao_Paulo'));
    DB::table('forja_dev_novidades')->where('situacao', 'rascunho')->delete();
    dvT('S1', dvEntrega(91001, 'O total do orçamento soma o frete') + ['type' => 'bug']);
    dvT('S2', dvEntrega(91002, 'A busca aceita CNPJ')); // melhoria
    dvT('S3', dvEntrega(91003, null));                   // mudança interna: sem linha
    dvT('S4', dvEntrega(91004, 'Ainda não subiu'));
    dvNoAr(91001, 91002, 91003);

    // Desligado, não escreve nada.
    Recursos::gravar('novidades', false);
    Recursos::gravar('versoes', false);
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    expect(dvRascunhos())->toHaveCount(0);

    Recursos::gravar('novidades', true);
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    $r = dvRascunhos();
    expect($r->pluck('id')->unique())->toHaveCount(1)->and($r->pluck('task_id')->sort()->values()->all())->toBe(['DV-S1', 'DV-S2'])
        ->and($r[0]->situacao)->toBe('rascunho')->and($r[0]->titulo)->toBe('O que mudou até 04/01')
        ->and($r[0]->texto)->toBe("Novo:\n- A busca aceita CNPJ\n\nCorrigido:\n- O total do orçamento soma o frete");

    // Subiu depois: com um rascunho aberto espera; publicado aquele, entra no próximo, sem repetir os de antes.
    dvNoAr(91001, 91002, 91003, 91004);
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    expect(dvRascunhos()->pluck('id')->unique())->toHaveCount(1);
    dvPainel(dvDono(), "/novidades/{$r[0]->id}/publicar")->assertOk();
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    expect(dvRascunhos()->where('id', '!=', $r[0]->id)->pluck('task_id')->values()->all())->toBe(['DV-S4']);
});

it('UC-DEV-176 — fora da segunda não escreve, e sem saber o que está no ar falha sem inventar', function () {
    DB::table('forja_dev_novidades')->where('situacao', 'rascunho')->delete();
    Recursos::gravar('versoes', false);
    dvNoAr(91001);
    $this->travelTo(CarbonImmutable::parse('2027-01-05 09:00:00', 'America/Sao_Paulo'));
    dvT('S1', dvEntrega(91001, 'O total soma o frete'));
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    expect(dvRascunhos())->toHaveCount(0);

    $this->travelTo(CarbonImmutable::parse('2027-01-11 09:00:00', 'America/Sao_Paulo'));
    Process::swap(new Illuminate\Process\Factory());
    Process::fake(['*' => Process::result('', 'fatal', 128)]);
    $this->artisan('desenvolvimento:cuidar')->assertFailed();
    expect(dvRascunhos())->toHaveCount(0);
});

it('UC-DEV-177 — o dono publica com o texto dele, uma vez só; outra pessoa é recusada na rota e o dispensado não volta', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 09:00:00', 'America/Sao_Paulo'));
    DB::table('forja_dev_novidades')->where('situacao', 'rascunho')->delete();
    Recursos::gravar('cliente_novidades', true);
    Recursos::gravar('versoes', false);
    $dono = dvDono();
    $cliente = dvUser([], $this->cliente);
    dvT('S1', dvEntrega(91001, 'Linha crua') + ['module' => '']);
    dvNoAr(91001);
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();

    $espera = dvSess($dono)->getJson('/voz-do-cliente/decisoes')->assertOk()->json('novidade');
    expect($espera['texto'])->toBe("Novo:\n- Linha crua")->and($espera['no_cliente'])->toBeTrue();
    $ajuste = ['titulo' => 'Novidades', 'texto' => 'Texto do dono', 'visto' => $espera['texto']];
    dvPainel(dvEquipe(), "/novidades/{$espera['id']}/publicar", $ajuste)->assertUnprocessable();
    dvPainel(dvEquipe(), "/novidades/{$espera['id']}/dispensar")->assertUnprocessable();
    expect(dvPainel($cliente, "/novidades/{$espera['id']}/publicar", $ajuste)->status())->not->toBe(200);
    dvPainel($dono, "/novidades/{$espera['id']}/publicar", ['titulo' => '', 'texto' => 'x'])->assertUnprocessable();
    expect(array_column(dvLer($cliente)['novidades'], 'id'))->not->toContain($espera['id']);

    dvPainel($dono, "/novidades/{$espera['id']}/publicar", $ajuste)->assertOk();
    dvPainel($dono, "/novidades/{$espera['id']}/publicar", ['titulo' => 'Outro', 'texto' => 'Outro'])->assertUnprocessable();
    $lida = collect(dvLer($cliente)['novidades'])->firstWhere('id', $espera['id']);
    expect([$lida['titulo'], $lida['texto']])->toBe(['Novidades', 'Texto do dono'])
        ->and(dvSess($dono)->getJson('/voz-do-cliente/decisoes')->json('novidade'))->toBeNull();

    dvT('S2', dvEntrega(91002, 'Outra linha'));
    dvNoAr(91001, 91002);
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    $outra = dvSess($dono)->getJson('/voz-do-cliente/decisoes')->json('novidade.id');
    dvPainel($dono, "/novidades/{$outra}/dispensar")->assertOk();
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    expect(dvSess($dono)->getJson('/voz-do-cliente/decisoes')->json('novidade'))->toBeNull()
        ->and(array_column(dvLer($cliente)['novidades'], 'id'))->not->toContain($outra);
});

it('UC-DEV-178 — quem pediu acha a novidade em Meus chamados, também o igual juntado; outra pessoa e a chave desligada, não', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 09:00:00', 'America/Sao_Paulo'));
    DB::table('forja_dev_novidades')->where('situacao', 'rascunho')->delete();
    Recursos::gravar('versoes', false);
    [$dono, $ana, $bia] = [dvDono(), dvUser([], $this->cliente), dvUser([], $this->cliente)];
    $c = dvChamadoAceito($dono, $ana);
    $igual = dvChamadoAceito($dono, $bia, 'A troca erra o estoque.');
    DB::table('voz_sinais')->where('id', $igual)->update(['igual_a' => $c, 'triado_para_us' => null, 'status' => 'closed']);
    McpTask::where('task_id', "CHAM-{$c}")->first()->forceFill(dvEntrega(91001, 'A troca acerta o estoque') + ['module' => 'Parte Que Ninguém Tem'])->save();
    dvNoAr(91001);

    // O chamado ainda está aberto: não é notícia.
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    expect(DB::table('forja_dev_novidade_tarefas')->where('task_id', "CHAM-{$c}")->exists())->toBeFalse();
    // Concluído, mas quem pediu disse que ainda não resolveu: também não é.
    $fecha = fn () => DB::table('voz_sinais')->where('id', $c)->update(['status' => 'closed', 'resposta' => 'Pronto.', 'triado_para_us' => "CHAM-{$c}"]);
    $fecha();
    dvSess($ana)->postJson("/voz-do-cliente/{$c}/voltou", ['texto' => 'Ainda erra.'])->assertOk();
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    expect(DB::table('forja_dev_novidade_tarefas')->where('task_id', "CHAM-{$c}")->exists())->toBeFalse();
    $fecha();
    $this->artisan('desenvolvimento:cuidar')->assertSuccessful();
    $n = (int) DB::table('forja_dev_novidade_tarefas')->where('task_id', "CHAM-{$c}")->value('novidade_id');
    expect($n)->toBeGreaterThan(0);

    $temLink = fn (User $quem, int $id): bool => (bool) collect(dvSess($quem)->getJson('/voz-do-cliente/meus')->assertOk()->json('chamados'))->firstWhere('id', $id)['na_novidade'];
    Recursos::gravar('cliente_novidades', [(int) $this->cliente->id]);
    expect($temLink($ana, $c))->toBeFalse(); // rascunho
    dvPainel($dono, "/novidades/{$n}/publicar")->assertOk();
    expect($temLink($ana, $c))->toBeTrue()->and($temLink($bia, $igual))->toBeTrue()
        ->and(array_column(dvLer($ana)['novidades'], 'id'))->toContain($n)
        // Quem não pediu e não usa a parte não recebe.
        ->and(array_column(dvLer(dvUser([], $this->cliente))['novidades'], 'id'))->not->toContain($n);
    Recursos::gravar('cliente_novidades', false);
    expect($temLink($ana, $c))->toBeFalse();
});

it('UC-DEV-179 — a versão pega a correção pelo PR no ar, mesmo aprovada antes da versão anterior, e não leva o passado', function () {
    $svc = app(Versoes::class);
    $t0 = CarbonImmutable::parse('2027-01-10 10:00:00');
    dvNoAr(92000);
    dvT('V0', ['completed_at' => $t0->subDay()] + dvEntrega(92000, null)); // de antes da primeira versão
    $svc->registrarSozinha('online', str_repeat('a', 40), $t0);

    dvT('V1', ['completed_at' => $t0->addHour()] + dvEntrega(92001, null));
    $b = $svc->registrarSozinha('online', str_repeat('b', 40), $t0->addHours(2));
    expect(DB::table('forja_dev_versao_tarefas')->where('versao_id', $b)->count())->toBe(0); // aprovada, ainda fora do ar

    dvNoAr(92000, 92001);
    $c = $svc->registrarSozinha('online', str_repeat('c', 40), $t0->addHours(4));
    expect(DB::table('forja_dev_versao_tarefas')->where('versao_id', $c)->pluck('task_id')->all())->toBe(['DV-V1']);
    $d = $svc->registrarSozinha('online', str_repeat('d', 40), $t0->addHours(6));
    expect(DB::table('forja_dev_versao_tarefas')->where('versao_id', $d)->count())->toBe(0);
});

/**
 * O git do servidor, com envios que trazem a linha na mensagem: número => mensagem, do mais antigo ao mais novo.
 * Quem está em $foraDoAr aparece no histórico e depois foi desfeito.
 */
function dvEnvios(array $envios, array $foraDoAr = []): void
{
    $titulos = array_merge(array_map(fn (int $n): string => 'Revert "fix: algo (#' . $n . ')" (#' . ($n + 9000) . ')', $foraDoAr), array_map(fn (int $n): string => "fix: algo (#{$n})", array_reverse(array_keys($envios))));
    $mensagens = '';
    foreach (array_reverse($envios, true) as $n => $corpo) {
        $mensagens .= "\x1efix: algo (#{$n})\x1f{$corpo}\n";
    }
    Process::swap(new Illuminate\Process\Factory());
    Process::fake(fn ($p) => Process::result(str_contains(implode(' ', (array) $p->command), '--grep') ? $mensagens : implode("\n", $titulos)));
}

function dvSegunda(string $dia = '2027-01-04'): void
{
    test()->travelTo(CarbonImmutable::parse("{$dia} 09:00:00", 'America/Sao_Paulo'));
    DB::table('forja_dev_novidades')->where('situacao', 'rascunho')->delete();
    Recursos::gravar('versoes', false);
}

/** O rascunho da semana que está aberto. */
function dvAberto(): ?object
{
    return DB::table('forja_dev_novidades')->where('situacao', 'rascunho')->whereNull('versao_id')->orderByDesc('id')->first();
}

function dvCuidar(): ?object
{
    test()->artisan('desenvolvimento:cuidar')->assertSuccessful();

    return dvAberto();
}

it('UC-DEV-180 — a mensagem do envio é lida igual no servidor e no GitHub', function () {
    $casos = json_decode((string) file_get_contents(base_path('scripts/governance/linha-do-cliente.exemplos.json')), true)['casos'];
    expect($casos)->not->toBeEmpty();
    foreach ($casos as $c) {
        expect(CorrecaoNoAr::linhasDa($c['mensagem']))->toEqual($c['linhas'], $c['nome']);
    }
    // O servidor ainda se protege do que o aviso não segurou: linha comprida e linha demais.
    $muitas = CorrecaoNoAr::linhasDa('Corrigido: ' . str_repeat('é', 161) . "\n" . implode("\n", array_map(fn (int $i): string => "Novidade: item {$i}", range(1, 30))))[0];
    expect(mb_strlen($muitas['corrigido'][0]))->toBe(160)->and($muitas['novo'])->toHaveCount(19)->and($muitas['novo'][18])->toBe('item 19');
});

it('UC-DEV-180 — a linha e o que está no ar saem do git de verdade; o desfeito não conta', function () {
    $dir = sys_get_temp_dir() . '/dv-git-' . uniqid();
    mkdir($dir);
    $git = fn (string ...$a) => Process::path($dir)->env(['GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_CONFIG_SYSTEM' => '/dev/null'])
        ->run(['git', '-c', 'user.name=T', '-c', 'user.email=t@example.com', ...$a])->throw();
    $git('init', '-q');
    foreach ([
        "fix(a): um (#1)\n\n* fix(a): um\n\nCorrigido: o troco aparece\n\n* Novidade: o caixa\n  abre sozinho",
        "fix(b): dois (#2)\n\nNovidade: sai do ar",
        "fix(c): três (#3)\n\nNovidade: também sai",
        "chore: sem linha (#4)",
        "revert(x): desfaz a cor do botão (#8)",
        "Revert \"fix(b): dois (#2)\" (#5)\n\nThis reverts commit abc.",
        "revert(c): desfaz o estrago do #3 — restaura #1 (#6)",
        "docs: fala do primeiro (#7)\n\nNovidade no #1: o recibo mostra o troco\nNovidade: o cliente não percebe",
        "direto no main\n\nNovidade: sem PR não tem número",
    ] as $m) {
        $git('commit', '-q', '--allow-empty', '--cleanup=verbatim', '-m', $m);
    }
    $c = new CorrecaoNoAr($dir);
    expect(array_keys($c->prs()))->toEqualCanonicalizing([1, 4, 5, 6, 7, 8])
        ->and($c->novidades(now()->subDay()))->toBe([
            ['pr' => 1, 'por' => 1, 'novo' => ['o caixa abre sozinho'], 'corrigido' => ['o troco aparece']],
            ['pr' => 2, 'por' => 2, 'novo' => ['sai do ar'], 'corrigido' => []],
            ['pr' => 3, 'por' => 3, 'novo' => ['também sai'], 'corrigido' => []],
            ['pr' => 1, 'por' => 7, 'novo' => ['o recibo mostra o troco'], 'corrigido' => []],
        ])
        ->and($c->novidades(now()->addDay()))->toBe([]);
    Illuminate\Support\Facades\File::deleteDirectory($dir);
    expect(fn () => (new CorrecaoNoAr(sys_get_temp_dir()))->novidades(now()))->toThrow(RuntimeException::class);
});

it('UC-DEV-180 — o envio sem tarefa entra no rascunho da semana uma vez só; o desfeito e o que o cliente não percebe ficam fora', function () {
    dvSegunda();
    $envios = [
        93001 => 'Corrigido: o troco aparece no recibo',
        93002 => "Novidade: a busca aceita CNPJ\nCorrigido: o total soma o frete do CPF 529.982." . '247-25',
        93003 => 'Novidade: o cliente não percebe',
        93004 => 'Novidade: saiu do ar',
        // O ramo que nasceu do primeiro repete a linha dele.
        93005 => "Corrigido: O troco aparece no recibo\nCorrigido: a lista abre no celular",
    ];
    dvEnvios($envios, foraDoAr: [93004]);
    $r = dvCuidar();
    expect($r->texto)->toBe("Novo:\n- a busca aceita CNPJ\n\nCorrigido:\n- o troco aparece no recibo\n- o total soma o frete do CPF\n- a lista abre no celular")
        ->and($r->modulos)->toBeNull()->and($r->titulo)->toBe('O que mudou até 04/01')
        ->and(DB::table('forja_dev_novidade_tarefas')->where('novidade_id', $r->id)->pluck('task_id')->all())->toEqualCanonicalizing(['#93001', '#93002', '#93005']);
    expect(dvCuidar()->id)->toBe($r->id);

    // Publicado ou dispensado, não volta; e a linha que chega depois por outro envio entra no seguinte.
    dvPainel(dvDono(), "/novidades/{$r->id}/dispensar")->assertOk();
    expect(dvCuidar())->toBeNull();
    dvEnvios($envios + [93006 => "Novidade no #93001: o recibo diz quem vendeu\nNovidade no #93004: continua fora\nNovidade no #99999: nunca entrou\nNovidade: o cliente não percebe"], foraDoAr: [93004]);
    $s = dvCuidar();
    expect($s->texto)->toBe("Novo:\n- o recibo diz quem vendeu")
        ->and(DB::table('forja_dev_novidade_tarefas')->where('novidade_id', $s->id)->pluck('task_id')->all())->toBe(['#93001 no #93006']);
    dvPainel(dvDono(), "/novidades/{$s->id}/publicar")->assertOk();
    expect(dvCuidar())->toBeNull();
});

it('UC-DEV-180 — com linha no envio e na tarefa, sai só a do envio, e quem pediu a encontra; "na tarefa" deixa a tarefa falar', function () {
    dvSegunda();
    dvT('S1', dvEntrega(93001, 'Linha da tarefa') + ['type' => 'bug']);
    dvT('S2', ['status' => 'review', 'completed_at' => null] + dvEntrega(93001, 'Outra da tarefa'));
    dvT('S3', dvEntrega(93002, 'A tarefa fala'));
    dvEnvios([93001 => 'Corrigido: linha do envio', 93002 => 'Novidade: na tarefa']);
    $r = dvCuidar();
    expect($r->texto)->toBe("Novo:\n- A tarefa fala\n\nCorrigido:\n- linha do envio")
        ->and(DB::table('forja_dev_novidade_tarefas')->where('novidade_id', $r->id)->pluck('task_id')->all())->toEqualCanonicalizing(['#93001', 'DV-S1', 'DV-S2', 'DV-S3']);
    dvPainel(dvDono(), "/novidades/{$r->id}/publicar")->assertOk();

    // A tarefa terminada ou ligada depois não repete o que o envio já contou.
    McpTask::where('task_id', 'DV-S2')->update(['status' => 'done', 'completed_at' => now()]);
    dvT('S4', dvEntrega(93001, 'Chegou depois'));
    expect(dvCuidar())->toBeNull();

    // A tarefa que já saiu sozinha não deixa o envio contar de novo.
    dvT('S5', dvEntrega(93005, 'Saiu pela tarefa'));
    dvEnvios([93005 => 'sem linha ainda']);
    $s = dvCuidar();
    expect($s->texto)->toBe("Novo:\n- Saiu pela tarefa");
    dvPainel(dvDono(), "/novidades/{$s->id}/publicar")->assertOk();
    dvEnvios([93005 => 'Novidade: a mesma coisa, com outras palavras']);
    expect(dvCuidar())->toBeNull();
    dvEnvios([93005 => '', 93006 => "Novidade no #93005: a mesma coisa, dita por outro envio\nNovidade: o cliente não percebe"]);
    expect(dvCuidar())->toBeNull();
});

it('UC-DEV-180 — com o chamado ainda aberto, o envio espera, e sai quando quem pediu confirma', function () {
    dvSegunda();
    $c = dvChamadoAceito(dvDono(), dvUser([], $this->cliente));
    McpTask::where('task_id', "CHAM-{$c}")->first()->forceFill(['status' => 'review'] + dvEntrega(93001, 'Linha da tarefa'))->save();
    dvEnvios([93001 => 'Corrigido: a troca acerta o estoque', 93002 => 'Novidade: outra coisa']);
    $r = dvCuidar();
    expect($r->texto)->toBe("Novo:\n- outra coisa");
    dvPainel(dvDono(), "/novidades/{$r->id}/publicar")->assertOk();
    expect(dvCuidar())->toBeNull();

    DB::table('voz_sinais')->where('id', $c)->update(['status' => 'closed', 'resposta' => 'Pronto.']);
    expect(dvCuidar()->texto)->toBe("Corrigido:\n- a troca acerta o estoque")
        ->and(DB::table('forja_dev_novidade_tarefas')->where('task_id', "CHAM-{$c}")->exists())->toBeTrue();
});

it('UC-DEV-182 — o rascunho cabe no que a tela publica, e o resto sai no seguinte sem perder nem repetir', function () {
    dvSegunda();
    $envios = [];
    foreach (range(1, 60) as $i) {
        $envios[93000 + $i] = 'Novidade: ' . str_pad("item {$i} ", 150, 'x');
    }
    dvEnvios($envios);
    $ids = $linhas = [];
    while (count($ids) < 4 && ($r = dvCuidar()) !== null) {
        $ids[] = $r->id;
        expect(mb_strlen($r->texto))->toBeLessThanOrEqual(5000);
        array_push($linhas, ...array_slice(explode("\n", $r->texto), 1));
        dvPainel(dvDono(), "/novidades/{$r->id}/publicar", ['titulo' => $r->titulo, 'texto' => $r->texto, 'visto' => $r->texto])->assertOk();
    }
    expect($ids)->toHaveCount(2)->and($linhas)->toHaveCount(60)->and(array_unique($linhas))->toHaveCount(60)->and($linhas[0])->toStartWith('- item 1 ');
});

it('UC-DEV-182 — muita tarefa pronta sem linha não esconde a que tem', function () {
    dvSegunda();
    McpTask::query()->insert(array_map(fn (int $i): array => [
        'task_id' => "DV-X{$i}", 'identifier' => "DV-X{$i}", 'title' => 'x', 'module' => 'DvTeste', 'status' => 'done', 'type' => 'story', 'priority' => 'p2',
        'completed_at' => now()->subDays(2), 'custom_fields' => json_encode(['entrega' => ['causa' => 'x']]), 'created_at' => now(), 'updated_at' => now(),
    ], range(1, 301)));
    dvT('S1', dvEntrega(93001, 'A que tem linha'));
    dvEnvios([93001 => '']);
    expect(dvCuidar()->texto)->toBe("Novo:\n- A que tem linha");
});

it('UC-DEV-183 — o envio desfeito com o rascunho aberto leva as linhas dele embora, avisa o dono uma vez e não sai pela tela antiga', function () {
    dvSegunda();
    $dono = dvDono();
    dvT('S1', dvEntrega(93003, 'Da tarefa desfeita') + ['type' => 'bug']);
    $envios = [
        93001 => "Novidade: linha que sai do ar\nCorrigido: dita pelos dois",
        93002 => "Corrigido: dita pelos dois\nCorrigido: fica",
        93003 => '',
    ];
    dvEnvios($envios);
    $antes = dvCuidar();
    expect($antes->texto)->toBe("Novo:\n- linha que sai do ar\n\nCorrigido:\n- Da tarefa desfeita\n- dita pelos dois\n- fica");
    $avisos = fn () => DB::table('mcp_inbox_notifications')->where('user_id', $dono->id)->where('body', 'like', 'Saiu do ar%')->pluck('body')->all();
    expect($avisos())->toBe([]);

    // Fora da segunda também confere.
    $this->travelTo(CarbonImmutable::parse('2027-01-06 15:00:00', 'America/Sao_Paulo'));
    dvEnvios($envios, foraDoAr: [93001, 93003]);
    $depois = dvCuidar();
    expect($depois->id)->toBe($antes->id)->and($depois->texto)->toBe("Corrigido:\n- dita pelos dois\n- fica")
        ->and(DB::table('forja_dev_novidade_tarefas')->where('novidade_id', $antes->id)->pluck('task_id')->all())->toBe(['#93002'])
        ->and(dvCuidar()->texto)->toBe($depois->texto)
        ->and($avisos())->toHaveCount(1)->and($avisos()[0])->toContain('#93001')->toContain('#93003')->toContain('confira o texto');

    // A tela que ficou aberta com o texto velho não publica a linha; a atualizada publica.
    $velho = ['titulo' => 'T', 'texto' => $antes->texto];
    foreach ([$velho + ['visto' => $antes->texto], $velho] as $corpo) {
        expect(dvPainel($dono, "/novidades/{$antes->id}/publicar", $corpo)->assertUnprocessable()->json('msg'))->toContain('O rascunho mudou');
    }
    expect(dvAberto()->situacao)->toBe('rascunho');
    dvPainel($dono, "/novidades/{$antes->id}/publicar", ['titulo' => 'T', 'texto' => 'O que ficou', 'visto' => $depois->texto])->assertOk();
    expect(DB::table('forja_dev_novidades')->where('id', $antes->id)->value('texto'))->toBe('O que ficou');
});

it('UC-DEV-183 — desfeito tudo, o rascunho sai da lista; refeito, a linha volta; sem saber o que está no ar, nada muda', function () {
    dvSegunda();
    dvEnvios([93001 => 'Corrigido: o troco']);
    $r = dvCuidar();
    Process::swap(new Illuminate\Process\Factory());
    Process::fake(['*' => Process::result('', 'fatal', 128)]);
    $this->artisan('desenvolvimento:cuidar')->assertFailed();
    expect(dvAberto()->texto)->toBe($r->texto);

    dvEnvios([93001 => 'Corrigido: o troco'], foraDoAr: [93001]);
    expect(dvCuidar())->toBeNull()->and(DB::table('forja_dev_novidades')->where('id', $r->id)->value('situacao'))->toBe('retirada');
    dvEnvios([93001 => 'Corrigido: o troco', 93009 => 'Corrigido: o troco'], foraDoAr: [93001]);
    expect(dvCuidar()->texto)->toBe("Corrigido:\n- o troco");
});
