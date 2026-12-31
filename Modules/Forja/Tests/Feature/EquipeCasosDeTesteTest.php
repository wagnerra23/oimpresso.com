<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Services\TrabalhoService;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Entities\Mcp\McpTaskEvent;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Casos de teste da Equipe (QA de 2026-12-22): decisão, prazo e números da lista.
 *
 * Âncoras: ADR 0368 §5 (recusa exige motivo), ADR 0070/0093 (tarefa é da plataforma) e o charter
 * das três telas. Cobre UC-APROV-09, UC-APROV-10, UC-RGT-12, UC-RGT-13, UC-TRAB-20 a
 * UC-TRAB-25.
 *
 * ⛔ Tenant fictício 98 (ADR 0358). NUNCA biz=4. Exige MySQL: em sqlite PULA — leia as assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('mcp_tasks')) {
        $this->markTestSkipped('Exige o schema MySQL (FIELD() e a stack UltimatePOS).');
    }
});

function eqtUsuario(array $permissoes): User
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user = test()->usuarioComPermissoes($permissoes, test()->seededTenant());
    DB::table('users')->where('id', $user->id)->update([
        'username' => 'eqt_'.uniqid(), 'user_type' => 'user', 'allow_login' => 1,
    ]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return User::findOrFail($user->id);
}

function eqtSessao(User $user)
{
    return test()->actingAs($user)->withSession([
        'user' => ['business_id' => (int) $user->business_id, 'id' => $user->id],
    ]);
}

function eqtTarefa(string $sufixo, array $campos = []): McpTask
{
    $t = new McpTask();
    $t->forceFill($campos + [
        'task_id' => "EQT-{$sufixo}", 'identifier' => "EQT-{$sufixo}", 'title' => "Tarefa {$sufixo}",
        'module' => 'EqtTeste', 'status' => 'todo', 'type' => 'story', 'priority' => 'p2',
    ])->save();

    return $t;
}

/** Lista e números só das tarefas deste teste. */
function eqtLista(array $filtros = []): array
{
    $svc = new TrabalhoService();
    $f = array_merge(TrabalhoService::filtrosPadrao(), ['module' => 'EqtTeste'], $filtros);
    $r = $svc->build($f);

    return ['kpis' => $r['kpis'], 'todas' => $r['tasks']->keyBy('task_id'), 'recorte' => $svc->lista($f)['tasks']->pluck('task_id')->all(), 'numeros' => $svc->numeros($f)];
}

it('UC-APROV-09 — o histórico grava quem está logado, nunca o nome enviado no pedido', function () {
    $user = eqtUsuario(['jana.mcp.usage.all']);
    eqtTarefa('AUTOR', ['status' => McpTask::AWAITING_HUMAN]);

    eqtSessao($user)
        ->postJson('/forja/aprovacoes/EQT-AUTOR/decidir', ['destino' => 'todo', 'author' => 'outra-pessoa'])
        ->assertOk();

    expect(McpTaskEvent::where('task_id', 'EQT-AUTOR')->where('event_type', 'status_changed')->pluck('author')->all())
        ->toBe([$user->username]);
});

it('UC-APROV-10 — recusar de novo guarda o motivo novo e preserva o resto', function () {
    $user = eqtUsuario(['jana.mcp.usage.all']);
    $k = McpTask::REFUSAL_REASON_KEY;
    eqtTarefa('MOTIVO', ['status' => McpTask::AWAITING_HUMAN, 'custom_fields' => [$k => 'Motivo antigo', 'forja_papel' => 'CL']]);

    // O motivo antigo não serve de passe: recusar sem escrever nada continua barrado.
    eqtSessao($user)->postJson('/forja/aprovacoes/EQT-MOTIVO/decidir', ['destino' => 'cancelled'])->assertStatus(422);
    expect(McpTask::where('task_id', 'EQT-MOTIVO')->value('status'))->toBe(McpTask::AWAITING_HUMAN);

    eqtSessao($user)
        ->postJson('/forja/aprovacoes/EQT-MOTIVO/decidir', ['destino' => 'cancelled', 'motivo' => 'Motivo novo'])
        ->assertOk();

    $t = McpTask::where('task_id', 'EQT-MOTIVO')->firstOrFail();
    expect($t->status)->toBe('cancelled')
        ->and($t->custom_fields[$k])->toBe('Motivo novo')
        ->and($t->custom_fields['forja_papel'])->toBe('CL');
});

it('UC-RGT-12 — o prazo só aceita uma data que existe e cabe no campo', function (string $data, bool $aceita) {
    $user = eqtUsuario(['jana.mcp.usage.all', 'jana.mcp.tasks.read', 'jana.mcp.tasks.write']);
    eqtTarefa('PRAZO', ['due_date' => '2027-03-10']);

    $r = eqtSessao($user)->patch('/forja/roadmap-gantt/tasks/EQT-PRAZO/schedule', ['due_date' => $data]);
    $gravado = substr((string) DB::table('mcp_tasks')->where('task_id', 'EQT-PRAZO')->value('due_date'), 0, 10);

    if ($aceita) {
        $r->assertSessionHasNoErrors();
        expect($gravado)->toBe($data);
    } else {
        $r->assertSessionHasErrors('due_date');
        expect($gravado)->toBe('2027-03-10');
    }
})->with([
    'dia 29 de ano bissexto' => ['2028-02-29', true],
    'prazo no passado' => ['2026-01-05', true],
    'último dia aceito' => ['2037-12-31', true],
    'um dia depois do limite' => ['2038-01-01', false],
    'ano que não cabe no campo' => ['2040-01-01', false],
    'dia que não existe' => ['2027-02-30', false],
    'palavra no lugar da data' => ['tomorrow', false],
    'ano zero' => ['0000-01-01', false],
]);

it('UC-RGT-13 — mudar o prazo de tarefa que não existe avisa, sem erro de sistema', function () {
    $user = eqtUsuario(['jana.mcp.usage.all', 'jana.mcp.tasks.read', 'jana.mcp.tasks.write']);

    eqtSessao($user)
        ->patch('/forja/roadmap-gantt/tasks/EQT-NAO-EXISTE/schedule', ['due_date' => '2027-03-10'])
        ->assertRedirect()
        ->assertSessionHasErrors(['due_date' => 'Esta tarefa não existe mais. Recarregue a página.']);
});

it('UC-TRAB-20 — os números contam todas as tarefas, mesmo quando a lista é cortada', function (int $quantas) {
    $linhas = [];
    for ($i = 1; $i <= $quantas; $i++) {
        // A última é a P0 parada: na ordem por código ela fica depois do corte.
        $linhas[] = [
            'task_id' => sprintf('EQT-%04d', $i), 'title' => "Tarefa {$i}", 'module' => 'EqtTeste', 'type' => 'story',
            'status' => 'todo', 'priority' => $i === $quantas ? 'p0' : 'p2',
            'source_path' => 'teste', 'parsed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ];
    }
    foreach (array_chunk($linhas, 200) as $lote) {
        DB::table('mcp_tasks')->insert($lote);
    }

    $l = eqtLista(['sort' => 'id']);

    expect($l['todas']->count())->toBe(min($quantas, TrabalhoService::LIMIT))
        ->and($l['kpis']['total'])->toBe($quantas)
        ->and($l['kpis']['p0'])->toBe(1)
        ->and($l['kpis']['mostradas'])->toBe(min($quantas, TrabalhoService::LIMIT));

    // UC-TRAB-23: o recorte olha todas, então a P0 que ficou depois do corte aparece no clique.
    $p0 = eqtLista(['sort' => 'id', 'saude' => 'p0']);
    expect($p0['recorte'])->toBe([sprintf('EQT-%04d', $quantas)])
        ->and($p0['numeros'])->toMatchArray(['total' => $quantas, 'encontradas' => 1, 'mostradas' => 1]);
})->with([TrabalhoService::LIMIT - 1, TrabalhoService::LIMIT, TrabalhoService::LIMIT + 1]);

it('UC-TRAB-24 — a bloqueada não some do Quadro quando a fila passa do teto', function () {
    $linhas = [];
    for ($i = 1; $i <= TrabalhoService::LIMIT; $i++) {
        $linhas[] = [
            'task_id' => sprintf('EQT-%04d', $i), 'title' => "Tarefa {$i}", 'module' => 'EqtTeste', 'type' => 'story',
            'status' => 'todo', 'priority' => 'p2', 'source_path' => 'teste', 'parsed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ];
    }
    foreach (array_chunk($linhas, 200) as $lote) {
        DB::table('mcp_tasks')->insert($lote);
    }
    eqtTarefa('TRAVADA', ['status' => 'blocked']);

    // Na ordem padrão a bloqueada vem depois de toda a fila.
    $l = eqtLista();
    expect($l['todas'])->toHaveCount(TrabalhoService::LIMIT)
        ->and($l['todas']->keys()->last())->toBe('EQT-TRAVADA')
        ->and($l['kpis']['total'])->toBe(TrabalhoService::LIMIT + 1);
});

it('UC-TRAB-25 — a tela abre só com as abertas; a busca e o pedido de concluídas acham o resto', function () {
    eqtTarefa('ABRE');
    eqtTarefa('ACABOU', ['status' => 'done']);
    eqtTarefa('SAIU', ['status' => 'cancelled']);

    expect(eqtLista()['recorte'])->toBe(['EQT-ABRE'])
        ->and(eqtLista()['kpis']['total'])->toBe(1)
        ->and(eqtLista(['q' => 'EQT-'])['recorte'])->toEqualCanonicalizing(['EQT-ABRE', 'EQT-ACABOU'])
        ->and(eqtLista(['status' => 'done'])['recorte'])->toBe(['EQT-ACABOU'])
        ->and(eqtLista(['status' => 'all'])['recorte'])->toHaveCount(3);
});

it('UC-TRAB-21 — tarefa que vence hoje não está atrasada; a de ontem está', function () {
    eqtTarefa('ONTEM', ['due_date' => today()->subDay()]);
    eqtTarefa('HOJE', ['due_date' => today()]);
    eqtTarefa('AMANHA', ['due_date' => today()->addDay()]);
    eqtTarefa('FEITA', ['due_date' => today()->subDay(), 'status' => 'done']);

    $l = eqtLista(['status' => 'all']);

    expect($l['todas']->where('is_overdue', true)->keys()->all())->toBe(['EQT-ONTEM'])
        ->and($l['kpis']['atrasadas'])->toBe(1);
});

it('UC-TRAB-22 — o cartão conta o mesmo que a lista mostra, e dependência concluída não bloqueia', function () {
    eqtTarefa('ABERTA');
    eqtTarefa('PRONTA', ['status' => 'done']);
    eqtTarefa('PARADA', ['status' => 'blocked']);
    eqtTarefa('ESPERA', ['blocked_by' => ['EQT-ABERTA', 'EQT-PRONTA']]);
    eqtTarefa('LIVRE', ['blocked_by' => ['EQT-PRONTA']]);
    eqtTarefa('CONCLUIDA', ['status' => 'done', 'blocked_by' => ['EQT-ABERTA']]);
    eqtTarefa('SEM-RASTRO', ['blocked_by' => ['EQT-QUE-NUNCA-EXISTIU']]);

    $l = eqtLista(['saude' => 'bloqueadas', 'status' => 'all']);

    expect($l['recorte'])->toEqualCanonicalizing(['EQT-PARADA', 'EQT-ESPERA', 'EQT-SEM-RASTRO'])
        ->and($l['kpis']['bloqueadas'])->toBe(3)
        // O selo "Bloqueada por" e o cadeado leem este campo: só o que ainda trava.
        ->and($l['todas']['EQT-ESPERA']['blocked_by'])->toBe(['EQT-ABERTA'])
        ->and($l['todas']['EQT-LIVRE']['blocked_by'])->toBe([])
        ->and($l['todas']['EQT-CONCLUIDA']['blocked_by'])->toBe([]);

    // Mesma regra no cartão P0: a cancelada não entra no número nem no recorte.
    eqtTarefa('P0-ABERTA', ['priority' => 'p0']);
    eqtTarefa('P0-CANCELADA', ['priority' => 'p0', 'status' => 'cancelled']);
    $p0 = eqtLista(['saude' => 'p0']);
    expect($p0['recorte'])->toBe(['EQT-P0-ABERTA'])->and($p0['kpis']['p0'])->toBe(1);
});
