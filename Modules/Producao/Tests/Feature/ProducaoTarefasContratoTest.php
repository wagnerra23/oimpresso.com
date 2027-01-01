<?php
// @covers-us US-PCP-037

declare(strict_types=1);

use App\Contracts\Tarefas\Nulo\SemTarefasDaProducao;
use App\Contracts\Tarefas\TarefasDaProducao;
use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Essentials\Notifications\NewTaskCommentNotification;
use Modules\Essentials\Notifications\NewTaskNotification;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Aba Tarefas da Produção: UC-PCTAR-01 a 08 (Tarefas/Index.casos.md). Tenant 98 × 99 (ADR 0358), pelas rotas de verdade.
 * Toda recusa tem ao lado quem consegue, para provar que a regra separa e não recusa tudo.
 * ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS.');
    }
    foreach (['essentials_to_dos', 'essentials_todos_users', 'essentials_todo_comments', 'comvis_os', 'service_orders', 'repair_job_sheets', 'pcp_ordens'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente nesta lane.");
        }
    }
    Carbon::setTestNow(Carbon::parse('2026-10-15 10:00:00'));
    Notification::fake();
    $this->pacotes = ['essentials_module', 'comunicacao_visual_module', 'producao_module'];
    $this->partialMock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $perm) => in_array($perm, $this->pacotes, true)));

    $this->B98 = $this->seededTenant();
    $this->b98 = (int) $this->B98->id;
    $this->B99 = $this->seededSupportClientTenant();
    $this->b99 = (int) $this->B99->id;
    $todas = ['producao.access', 'producao.etapa.mover', 'comvis.os.view', 'essentials.add_todos', 'essentials.edit_todos', 'essentials.assign_todos'];
    $this->gestor = $this->usuarioComPermissoes($todas, $this->B98);
    $this->ana = $this->usuarioComPermissoes(['producao.access'], $this->B98);
    $this->beto = $this->usuarioComPermissoes(['producao.access'], $this->B98);
    $this->g99 = $this->usuarioComPermissoes($todas, $this->B99);
    $this->os = ptOs($this->b98, '2026-10-20');
    $this->os99 = ptOs($this->b99, '2026-10-20');
});

afterEach(fn () => Carbon::setTestNow());

function ptOs(int $biz, ?string $prazo, array $extra = []): int
{
    return (int) DB::table('comvis_os')->insertGetId($extra + ['business_id' => $biz, 'numero' => 'OS-PT'.uniqid(), 'status_etapa' => 'producao',
        'data_prazo' => $prazo, 'valor_total' => 0, 'created_at' => now(), 'updated_at' => now()]);
}

/** Tarefa com todos os campos preenchidos, para provar depois que nenhum outro mudou. */
function ptTarefa(int $biz, int $autor, array $com = [], array $extra = []): int
{
    $id = (int) DB::table('essentials_to_dos')->insertGetId($extra + ['business_id' => $biz, 'task' => 'PT '.uniqid(), 'task_id' => 'PT-'.substr(md5(uniqid('', true)), 0, 10),
        'date' => '2026-10-10 08:00:00', 'end_date' => '2026-10-16 17:30:00', 'description' => 'Descrição que fica', 'estimated_hours' => '3', 'status' => 'new', 'priority' => 'medium',
        'os_tipo' => null, 'os_id' => null, 'created_by' => $autor, 'created_at' => now(), 'updated_at' => now()]);
    foreach ($com as $u) {
        DB::table('essentials_todos_users')->insert(['todo_id' => $id, 'user_id' => $u]);
    }

    return $id;
}

function ptPede(object $t, object $quem, string $verbo, string $caminho = '', array $dados = [])
{
    app('auth')->forgetGuards();

    return $t->actingAs($quem)->withSession(['user.business_id' => $quem->business_id, 'user.id' => $quem->id, 'business.id' => $quem->business_id])
        ->json($verbo, '/producao/tarefas'.$caminho, $dados);
}

/** A página como o navegador pede; com `$so`, só as props adiadas. */
function ptProps(object $t, object $quem, ?string $so = null): array
{
    app('auth')->forgetGuards();
    $cab = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]
        + ($so !== null ? ['X-Inertia-Partial-Data' => $so, 'X-Inertia-Partial-Component' => 'Producao/Tarefas/Index'] : []);

    return (array) $t->actingAs($quem)->withSession(['user.business_id' => $quem->business_id, 'user.id' => $quem->id, 'business.id' => $quem->business_id])
        ->get('/producao/tarefas', $cab)->assertOk()->json('props');
}

function ptLinha(object $t, object $quem, int $id): ?array
{
    return collect(ptProps($t, $quem, 'tarefas')['tarefas']['itens'])->firstWhere('id', $id);
}

function ptLida(int $id): array
{
    return (array) DB::table('essentials_to_dos')->where('id', $id)->first();
}

/** @return list<int> */
function ptQuem(int $id): array
{
    return DB::table('essentials_todos_users')->where('todo_id', $id)->orderBy('user_id')->pluck('user_id')->map(fn ($u) => (int) $u)->all();
}

/** @return list<string> */
function ptNotas(int $id): array
{
    return DB::table('essentials_todo_comments')->where('task_id', $id)->orderBy('id')->pluck('comment')->all();
}

it('UC-PCTAR-01 · a lista traz prazo, situação, pessoas e a OS com o prazo dela, e conta as concluídas da OS inteira', function () {
    $aberta = ptTarefa($this->b98, (int) $this->gestor->id, [(int) $this->ana->id], ['os_tipo' => 'cv', 'os_id' => $this->os, 'end_date' => '2026-10-21 00:00:00', 'priority' => 'urgent']);
    // Concluída há meses: some da lista, mas entra no "N de M" da OS.
    ptTarefa($this->b98, (int) $this->gestor->id, [], ['os_tipo' => 'cv', 'os_id' => $this->os, 'status' => 'completed', 'updated_at' => '2026-06-01 10:00:00']);
    $pouco = ptTarefa($this->b98, (int) $this->gestor->id, [], ['status' => 'completed']);

    $d = ptProps($this, $this->gestor, 'tarefas')['tarefas'];
    $l = collect($d['itens'])->firstWhere('id', $aberta);
    expect($l)->toMatchArray(['prazo' => '2026-10-21', 'situacao' => 'new', 'prioridade' => 'urgent', 'os_oculta' => false, 'comentarios' => 0])
        ->and($l['os'])->toMatchArray(['tipo' => 'cv', 'id' => $this->os, 'prazo' => '2026-10-20', 'href' => '/comunicacao-visual/ordens/'.$this->os])
        ->and($l['os'])->not->toHaveKey('valor')
        ->and(array_column($l['pessoas'], 'id'))->toBe([(int) $this->ana->id])
        ->and($d['por_os']['cv:'.$this->os])->toBe(['feitas' => 1, 'total' => 2])
        ->and(collect($d['itens'])->firstWhere('id', $pouco)['situacao'])->toBe('completed');
});

it('UC-PCTAR-01 · tarefa antiga sem situação, prazo, prioridade nem OS abre como "a fazer", com o prazo do começo', function () {
    $id = ptTarefa($this->b98, (int) $this->gestor->id, [], ['status' => null, 'end_date' => null, 'priority' => null, 'description' => null, 'estimated_hours' => null]);

    expect(ptLinha($this, $this->gestor, $id))->toMatchArray(['situacao' => 'new', 'prazo' => '2026-10-10', 'prioridade' => null, 'os' => null, 'os_oculta' => false]);
    ptPede($this, $this->gestor, 'GET', "/{$id}")->assertOk()->assertJsonPath('tarefa.descricao', null)->assertJsonPath('tarefa.notas', []);
    ptPede($this, $this->gestor, 'PUT', "/{$id}/situacao", ['situacao' => 'in_progress'])->assertOk()->assertJsonPath('tarefa.situacao', 'in_progress');
});

it('UC-PCTAR-07 · [T0] a tarefa e a OS de outra empresa não aparecem nem mudam', function () {
    $dela = ptTarefa($this->b98, (int) $this->gestor->id, [], ['os_tipo' => 'cv', 'os_id' => $this->os]);
    $la = ptTarefa($this->b99, (int) $this->g99->id);
    $antes = ptLida($la);

    expect(ptLinha($this, $this->gestor, $dela))->not->toBeNull()->and(ptLinha($this, $this->gestor, $la))->toBeNull()
        ->and(ptLinha($this, $this->g99, $la))->not->toBeNull()->and(ptLinha($this, $this->g99, $dela))->toBeNull();
    $pedidos = [['GET', '', []], ['POST', '/assumir', []], ['PUT', '/prazo', ['prazo' => '2026-10-30']], ['PUT', '/prioridade', ['prioridade' => 'low']],
        ['PUT', '/pessoas', ['entram' => [(int) $this->ana->id]]], ['POST', '/comentarios', ['texto' => 'oi', 'chave' => (string) Str::uuid()]], ['PUT', '/situacao', ['situacao' => 'completed']]];
    foreach ($pedidos as [$verbo, $acao, $dados]) {
        ptPede($this, $this->gestor, $verbo, "/{$la}{$acao}", $dados)->assertNotFound();
    }
    expect(ptLida($la))->toBe($antes)->and(ptQuem($la))->toBe([])->and(ptNotas($la))->toBe([]);
    foreach ($pedidos as [$verbo, $acao, $dados]) {
        ptPede($this, $this->gestor, $verbo, "/{$dela}{$acao}", $dados)->assertOk();
    }

    // Pessoa da outra empresa não entra na tarefa, nem na criação.
    ptPede($this, $this->gestor, 'PUT', "/{$dela}/pessoas", ['entram' => [(int) $this->g99->id]])->assertStatus(422);
    ptPede($this, $this->gestor, 'POST', '', ['titulo' => 'PT de fora', 'prazo' => '2026-10-20', 'responsavel_id' => (int) $this->g99->id, 'chave' => (string) Str::uuid()])->assertStatus(422);
    expect(ptQuem($dela))->not->toContain((int) $this->g99->id)->and(DB::table('essentials_to_dos')->where('task', 'PT de fora')->exists())->toBeFalse();
});

it('UC-PCTAR-07 · quem não pode ver a OS não recebe número nem cliente; linha torta da outra empresa também não', function () {
    $semCv = $this->usuarioComPermissoes(['producao.access', 'producao.etapa.mover', 'essentials.edit_todos', 'essentials.add_todos'], $this->B98);
    $da = ptTarefa($this->b98, (int) $this->gestor->id, [(int) $semCv->id], ['os_tipo' => 'cv', 'os_id' => $this->os]);
    $torta = ptTarefa($this->b98, (int) $this->gestor->id, [], ['os_tipo' => 'cv', 'os_id' => $this->os99]);
    $numero = (string) DB::table('comvis_os')->where('id', $this->os)->value('numero');

    $r = ptPede($this, $semCv, 'GET', "/{$da}")->assertOk()->assertJsonPath('tarefa.os', null)->assertJsonPath('tarefa.os_oculta', true);
    expect($r->getContent())->not->toContain($numero);
    expect(ptPede($this, $this->gestor, 'GET', "/{$da}")->assertOk()->getContent())->toContain($numero);
    expect(ptLinha($this, $this->gestor, $torta))->toMatchArray(['os' => null, 'os_oculta' => true]);
    // E não liga tarefa nova a uma OS que não vê.
    foreach ([[$semCv, $this->os], [$this->gestor, $this->os99]] as [$quem, $os]) {
        ptPede($this, $quem, 'POST', '', ['titulo' => 'PT os alheia', 'prazo' => '2026-10-20', 'os' => ['tipo' => 'cv', 'id' => $os], 'chave' => (string) Str::uuid()])->assertStatus(422);
    }
    expect(DB::table('essentials_to_dos')->where('task', 'PT os alheia')->exists())->toBeFalse();
});

it('UC-PCTAR-07 · quem é de uma loja não vê nem escolhe a OS da outra', function () {
    $loja = function (): int {
        $esquema = DB::table('invoice_schemes')->insertGetId(['business_id' => $this->b98, 'name' => 'Esq '.uniqid(), 'scheme_type' => 'blank']);
        $modelo = DB::table('invoice_layouts')->insertGetId(['business_id' => $this->b98, 'name' => 'Lay '.uniqid()]);
        $id = (int) DB::table('business_locations')->insertGetId(['business_id' => $this->b98, 'name' => 'Loja '.uniqid(), 'country' => 'Brasil', 'state' => 'SC', 'city' => 'Tubarão',
            'zip_code' => '88700000', 'invoice_scheme_id' => $esquema, 'invoice_layout_id' => $modelo, 'is_active' => 1]);
        Permission::findOrCreate('location.'.$id, 'web');

        return $id;
    };
    [$minha, $outra] = [$loja(), $loja()];
    $this->gestor->givePermissionTo('location.'.$minha);
    $quem = User::findOrFail($this->gestor->id);
    app(RegrasDaEmpresa::class)->salvar($this->b98, ['conferir_loja' => true]);
    app()->forgetScopedInstances();
    $daMinha = ptOs($this->b98, '2026-10-20', ['producao_location_id' => $minha]);
    $daOutra = ptOs($this->b98, '2026-10-20', ['producao_location_id' => $outra]);
    $t1 = ptTarefa($this->b98, (int) $quem->id, [], ['os_tipo' => 'cv', 'os_id' => $daMinha]);
    $t2 = ptTarefa($this->b98, (int) $quem->id, [], ['os_tipo' => 'cv', 'os_id' => $daOutra]);

    expect(ptLinha($this, $quem, $t1)['os']['id'])->toBe($daMinha)->and(ptLinha($this, $quem, $t2))->toMatchArray(['os' => null, 'os_oculta' => true]);
    // A escrita responde com a tarefa: a OS da outra loja também não sai por ali.
    ptPede($this, $quem, 'PUT', "/{$t2}/prioridade", ['prioridade' => 'high'])->assertOk()->assertJsonPath('tarefa.os', null);
    $criar = fn (int $os) => ptPede($this, $quem, 'POST', '', ['titulo' => 'PT loja', 'prazo' => '2026-10-20', 'os' => ['tipo' => 'cv', 'id' => $os], 'chave' => (string) Str::uuid()]);
    $criar($daOutra)->assertStatus(422);
    $criar($daMinha)->assertOk()->assertJsonPath('tarefa.os.id', $daMinha);
});

it('UC-PCTAR-02 · criar grava a tarefa ligada à OS uma vez só, mesmo com o pedido repetido', function () {
    Cache::flush();
    $pedido = ['titulo' => 'PT separar '.uniqid(), 'prazo' => '2026-10-20', 'responsavel_id' => (int) $this->ana->id, 'os' => ['tipo' => 'cv', 'id' => $this->os], 'chave' => (string) Str::uuid()];
    $r1 = ptPede($this, $this->gestor, 'POST', '', $pedido)->assertOk();
    $r2 = ptPede($this, $this->gestor, 'POST', '', $pedido)->assertOk();
    $id = (int) $r1->json('tarefa.id');

    expect((int) $r2->json('tarefa.id'))->toBe($id)->and(DB::table('essentials_to_dos')->where('task', $pedido['titulo'])->count())->toBe(1);
    expect(ptLida($id))->toMatchArray(['os_tipo' => 'cv', 'status' => 'new'])
        ->and((int) ptLida($id)['business_id'])->toBe($this->b98)->and((int) ptLida($id)['created_by'])->toBe((int) $this->gestor->id)
        ->and(substr((string) ptLida($id)['end_date'], 0, 10))->toBe('2026-10-20')->and(ptQuem($id))->toBe([(int) $this->ana->id]);
    Notification::assertSentToTimes($this->ana, NewTaskNotification::class, 1);

    // Chave nova é tarefa nova; sem responsável ela nasce sem ninguém, para quem quiser assumir.
    $solta = ptPede($this, $this->gestor, 'POST', '', ['responsavel_id' => null, 'os' => null, 'chave' => (string) Str::uuid()] + $pedido)->assertOk();
    expect((int) $solta->json('tarefa.id'))->not->toBe($id)->and($solta->json('tarefa.pessoas'))->toBe([])->and($solta->json('tarefa.os'))->toBeNull();
    // Sem a permissão de criar, a rota recusa.
    ptPede($this, $this->ana, 'POST', '', ['responsavel_id' => null, 'titulo' => 'PT sem permissão', 'chave' => (string) Str::uuid()] + $pedido)->assertForbidden();
    ptPede($this, $this->gestor, 'POST', '', ['titulo' => ''] + $pedido)->assertStatus(422);
    expect(DB::table('essentials_to_dos')->where('task', 'PT sem permissão')->exists())->toBeFalse();
});

it('UC-PCTAR-03 · concluir e desfazer voltam à situação de antes, sem motivo e sem tocar no resto', function () {
    $id = ptTarefa($this->b98, (int) $this->gestor->id, [(int) $this->ana->id], ['status' => 'on_hold', 'os_tipo' => 'cv', 'os_id' => $this->os]);
    $antes = ptLida($id);
    ptPede($this, $this->ana, 'PUT', "/{$id}/situacao", ['situacao' => 'completed'])->assertOk()->assertJsonPath('tarefa.situacao', 'completed');
    ptPede($this, $this->ana, 'PUT', "/{$id}/situacao", ['situacao' => 'on_hold', 'desfazer' => true])->assertOk()->assertJsonPath('tarefa.situacao', 'on_hold');
    expect(ptLida($id))->toBe($antes)->and(ptNotas($id))->toBe([])->and(ptQuem($id))->toBe([(int) $this->ana->id]);

    // Desfazer só vale enquanto está concluída; "desfazer" não serve para parar sem motivo.
    ptPede($this, $this->ana, 'PUT', "/{$id}/situacao", ['situacao' => 'in_progress'])->assertOk();
    ptPede($this, $this->ana, 'PUT', "/{$id}/situacao", ['situacao' => 'on_hold', 'desfazer' => true])->assertStatus(422);
    expect(ptLida($id)['status'])->toBe('in_progress');
});

it('UC-PCTAR-04 · parar exige o motivo, que vira um comentário só; comentar aguenta o reenvio', function () {
    Cache::flush();
    $id = ptTarefa($this->b98, (int) $this->gestor->id, [(int) $this->ana->id]);
    foreach ([[], ['motivo' => '   ']] as $sem) {
        ptPede($this, $this->ana, 'PUT', "/{$id}/situacao", ['situacao' => 'on_hold'] + $sem)->assertStatus(422);
    }
    expect(ptLida($id)['status'])->toBe('new')->and(ptNotas($id))->toBe([]);
    foreach ([1, 2] as $vez) {
        ptPede($this, $this->ana, 'PUT', "/{$id}/situacao", ['situacao' => 'on_hold', 'motivo' => 'sem tinta'])->assertOk()->assertJsonPath('tarefa.situacao', 'on_hold');
    }
    expect(ptNotas($id))->toBe(['Parou: sem tinta']);

    $c = ['texto' => 'Chega amanhã', 'chave' => (string) Str::uuid()];
    foreach ([1, 2] as $vez) {
        ptPede($this, $this->gestor, 'POST', "/{$id}/comentarios", $c)->assertOk()->assertJsonCount(2, 'tarefa.notas');
    }
    expect(ptNotas($id))->toBe(['Parou: sem tinta', 'Chega amanhã']);
    Notification::assertSentToTimes($this->ana, NewTaskCommentNotification::class, 1);
});

it('UC-PCTAR-05 · prazo e prioridade gravam só o campo deles', function () {
    $id = ptTarefa($this->b98, (int) $this->gestor->id, [(int) $this->ana->id], ['os_tipo' => 'cv', 'os_id' => $this->os]);
    $antes = ptLida($id);
    $resto = fn (array $t) => array_diff_key($t, array_flip(['end_date', 'priority', 'updated_at']));

    ptPede($this, $this->gestor, 'PUT', "/{$id}/prazo", ['prazo' => '2026-10-28'])->assertOk()->assertJsonPath('tarefa.prazo', '2026-10-28');
    expect(ptLida($id)['end_date'])->toBe('2026-10-28 17:30:00')->and(ptLida($id)['priority'])->toBe('medium')->and($resto(ptLida($id)))->toBe($resto($antes));
    ptPede($this, $this->gestor, 'PUT', "/{$id}/prioridade", ['prioridade' => 'urgent'])->assertOk()->assertJsonPath('tarefa.prioridade', 'urgent');
    expect(ptLida($id)['end_date'])->toBe('2026-10-28 17:30:00')->and($resto(ptLida($id)))->toBe($resto($antes))->and(ptQuem($id))->toBe([(int) $this->ana->id]);

    // Quem faz a tarefa muda a situação, mas não o prazo, a prioridade nem as pessoas.
    foreach ([['prazo', ['prazo' => '2026-11-30']], ['prioridade', ['prioridade' => 'low']], ['pessoas', ['entram' => [(int) $this->beto->id]]]] as [$acao, $dados]) {
        ptPede($this, $this->ana, 'PUT', "/{$id}/{$acao}", $dados)->assertForbidden();
    }
    ptPede($this, $this->gestor, 'PUT', "/{$id}/prazo", ['prazo' => '30/11/2026'])->assertStatus(422);
    ptPede($this, $this->gestor, 'PUT', "/{$id}/prioridade", ['prioridade' => 'altissima'])->assertStatus(422);
    expect(ptLida($id)['end_date'])->toBe('2026-10-28 17:30:00')->and(ptQuem($id))->toBe([(int) $this->ana->id]);
    if (Schema::hasTable('activity_log')) {
        expect(DB::table('activity_log')->where('subject_id', $id)->where('subject_type', \Modules\Essentials\Entities\ToDo::class)->where('description', 'edited')->count())->toBe(2);
    }
});

it('UC-PCTAR-05 · mandar o valor que já está lá não muda nada na tarefa', function () {
    $id = ptTarefa($this->b98, (int) $this->gestor->id, [(int) $this->ana->id], ['os_tipo' => 'cv', 'os_id' => $this->os, 'updated_at' => '2026-10-11 09:00:00']);
    $antes = ptLida($id);
    foreach ([['situacao', ['situacao' => 'new']], ['prazo', ['prazo' => '2026-10-16']], ['prioridade', ['prioridade' => 'medium']],
        ['pessoas', ['entram' => [(int) $this->ana->id], 'saem' => []]], ['pessoas', []]] as [$acao, $dados]) {
        ptPede($this, $this->gestor, 'PUT', "/{$id}/{$acao}", $dados)->assertOk();
        expect(ptLida($id))->toBe($antes, $acao)->and(ptQuem($id))->toBe([(int) $this->ana->id]);
    }
    Notification::assertNothingSent();
});

it('UC-PCTAR-05 · trocar quem faz avisa quem entrou, mantém os outros e pede a permissão de atribuir', function () {
    $id = ptTarefa($this->b98, (int) $this->gestor->id, [(int) $this->ana->id, (int) $this->gestor->id]);
    ptPede($this, $this->gestor, 'PUT', "/{$id}/pessoas", ['entram' => [(int) $this->beto->id], 'saem' => [(int) $this->ana->id]])->assertOk();
    expect(ptQuem($id))->toEqualCanonicalizing([(int) $this->beto->id, (int) $this->gestor->id]);
    Notification::assertSentToTimes($this->beto, NewTaskNotification::class, 1);
    Notification::assertNotSentTo($this->ana, NewTaskNotification::class);

    $semAtribuir = $this->usuarioComPermissoes(['producao.access', 'producao.etapa.mover', 'essentials.edit_todos'], $this->B98);
    $sem = ptTarefa($this->b98, (int) $semAtribuir->id);
    ptPede($this, $semAtribuir, 'PUT', "/{$sem}/pessoas", ['entram' => [(int) $this->ana->id]])->assertForbidden();
    expect(ptQuem($sem))->toBe([]);
});

it('UC-PCTAR-06 · o operador vê as dele e as sem responsável; o gestor vê também as das OS', function () {
    $minha = ptTarefa($this->b98, (int) $this->gestor->id, [(int) $this->ana->id]);
    $orfa = ptTarefa($this->b98, (int) $this->gestor->id);
    $doBeto = ptTarefa($this->b98, (int) $this->beto->id, [(int) $this->beto->id], ['os_tipo' => 'cv', 'os_id' => $this->os]);
    $soltaDoBeto = ptTarefa($this->b98, (int) $this->beto->id, [(int) $this->beto->id]);

    expect(ptLinha($this, $this->ana, $minha)['pode'])->toMatchArray(['andar' => true, 'assumir' => false, 'editar' => false, 'pessoas' => false])
        ->and(ptLinha($this, $this->ana, $orfa)['pode'])->toMatchArray(['andar' => false, 'assumir' => true, 'editar' => false])
        ->and(ptLinha($this, $this->ana, $doBeto))->toBeNull()
        ->and(ptLinha($this, $this->gestor, $doBeto)['pode'])->toMatchArray(['andar' => true, 'editar' => true, 'pessoas' => true])
        // Tarefa pessoal de outra pessoa, sem OS, não é da produção: o gestor não a vê.
        ->and(ptLinha($this, $this->gestor, $soltaDoBeto))->toBeNull();
    ptPede($this, $this->ana, 'GET', "/{$doBeto}")->assertNotFound();
    ptPede($this, $this->ana, 'PUT', "/{$orfa}/situacao", ['situacao' => 'completed'])->assertForbidden();
    ptPede($this, $this->ana, 'POST', "/{$orfa}/comentarios", ['texto' => 'oi', 'chave' => (string) Str::uuid()])->assertForbidden();
    expect(ptLida($orfa)['status'])->toBe('new')->and(ptNotas($orfa))->toBe([]);
});

it('UC-PCTAR-06 · duas pessoas assumem a mesma tarefa: a primeira fica, a segunda é avisada', function () {
    $id = ptTarefa($this->b98, (int) $this->gestor->id);
    foreach ([1, 2] as $vez) {
        ptPede($this, $this->ana, 'POST', "/{$id}/assumir")->assertOk()->assertJsonPath('tarefa.pode.andar', true);
    }
    ptPede($this, $this->beto, 'POST', "/{$id}/assumir")->assertStatus(422)->assertJsonPath('message', 'Outra pessoa já assumiu esta tarefa.');
    expect(ptQuem($id))->toBe([(int) $this->ana->id]);

    $feita = ptTarefa($this->b98, (int) $this->gestor->id, [], ['status' => 'completed']);
    ptPede($this, $this->beto, 'POST', "/{$feita}/assumir")->assertStatus(422);
    expect(ptQuem($feita))->toBe([]);
});

/** A aba explica e nenhuma rota grava. */
function ptRecusaTudo(object $t): void
{
    $id = ptTarefa($t->b98, (int) $t->gestor->id);
    $antes = ptLida($id);
    $p = ptProps($t, $t->gestor);
    expect($p['disponivel'])->toBeFalse()->and($p['pode'])->toBe(['criar' => false, 'atribuir' => false])
        ->and(ptProps($t, $t->gestor, 'tarefas')['tarefas']['itens'])->toBe([]);
    foreach ([['POST', '', ['titulo' => 'PT sem pacote', 'prazo' => '2026-10-20', 'chave' => (string) Str::uuid()]], ['PUT', "/{$id}/situacao", ['situacao' => 'completed']],
        ['PUT', "/{$id}/prazo", ['prazo' => '2026-10-30']], ['PUT', "/{$id}/prioridade", ['prioridade' => 'low']], ['PUT', "/{$id}/pessoas", ['entram' => [(int) $t->ana->id]]],
        ['POST', "/{$id}/comentarios", ['texto' => 'oi', 'chave' => (string) Str::uuid()]], ['POST', "/{$id}/assumir", []]] as [$verbo, $caminho, $dados]) {
        expect(ptPede($t, $t->gestor, $verbo, $caminho, $dados)->status())->toBeIn([403, 404]);
    }
    expect(ptLida($id))->toBe($antes)->and(ptQuem($id))->toBe([])->and(ptNotas($id))->toBe([])
        ->and(DB::table('essentials_to_dos')->where('task', 'PT sem pacote')->exists())->toBeFalse();
}

it('UC-PCTAR-08 · sem o módulo de tarefas a aba explica e nenhuma rota grava; sem a Produção ela não abre', function () {
    expect(ptProps($this, $this->gestor)['disponivel'])->toBeTrue();
    $this->pacotes = ['comunicacao_visual_module', 'producao_module'];
    ptRecusaTudo($this);

    $semProducao = $this->usuarioComPermissoes(['essentials.add_todos', 'essentials.edit_todos'], $this->B98);
    ptPede($this, $semProducao, 'GET')->assertForbidden();
    $this->pacotes = ['essentials_module'];
    expect(ptPede($this, $this->gestor, 'GET')->status())->not->toBe(200);
});

// Caso à parte: a rota guarda o controller do primeiro pedido do teste, e com ele o contrato que recebeu.
it('UC-PCTAR-08 · com o módulo de tarefas desligado no sistema, vale o nulo do núcleo', function () {
    $this->app->bind(TarefasDaProducao::class, SemTarefasDaProducao::class);
    ptRecusaTudo($this);
});
