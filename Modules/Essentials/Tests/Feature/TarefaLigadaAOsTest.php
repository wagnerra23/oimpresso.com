<?php

declare(strict_types=1);

use App\Contracts\Producao\Nulo\SemOrdemDaTarefa;
use App\Contracts\Producao\OrdemDaTarefa;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-ESS-024 · tarefa ligada a uma Ordem de Serviço. Cobre UC-ETDC-05, UC-ETDC-06, UC-ETDC-07, UC-ETDE-03, UC-ETDE-04 e UC-ETDS-07.
 *
 * @covers-us US-ESS-024
 *
 * Tier 0 (ADR 0093 + ADR 0358): empresas 98 e 99. A OS usada é a da Comunicação Visual (`comvis_os`); a recusa tem
 * sempre o controle positivo ao lado, para provar que a regra separa e não recusa tudo.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL.');
    }
    foreach (['essentials_to_dos', 'essentials_todos_users', 'comvis_os', 'service_orders', 'repair_job_sheets', 'pcp_ordens'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente nesta lane.");
        }
    }
    Notification::fake();
    $this->pacotes = ['essentials_module', 'comunicacao_visual_module', 'repair_module', 'oficina_auto_module', 'producao_module'];
    $this->partialMock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $perm) => in_array($perm, $this->pacotes, true)));

    $this->B98 = $this->seededTenant();
    $this->B99 = $this->seededSupportClientTenant();
    $tarefas = ['essentials.add_todos', 'essentials.edit_todos', 'essentials.assign_todos'];
    $this->veOs = $this->usuarioComPermissoes([...$tarefas, 'comvis.os.view'], $this->B98);
    $this->semOs = $this->usuarioComPermissoes($tarefas, $this->B98);
    $this->os98 = etosOs((int) $this->B98->id);
    $this->os99 = etosOs((int) $this->B99->id);
});

function etosOs(int $biz, string $etapa = 'producao'): int
{
    return (int) DB::table('comvis_os')->insertGetId(['business_id' => $biz, 'numero' => 'OS-T'.random_int(100000, 999999),
        'status_etapa' => $etapa, 'valor_total' => '480.00', 'created_at' => now(), 'updated_at' => now()]);
}

function etosTarefa(int $biz, int $autor, ?int $os = null, array $com = []): int
{
    $id = (int) DB::table('essentials_to_dos')->insertGetId(['business_id' => $biz, 'task' => 'ETOS '.uniqid(),
        'task_id' => 'ETOS-'.substr(md5(uniqid('', true)), 0, 10), 'date' => '2026-12-01 00:00:00', 'status' => 'new', 'priority' => 'medium',
        'os_tipo' => $os !== null ? 'cv' : null, 'os_id' => $os, 'created_by' => $autor, 'created_at' => now(), 'updated_at' => now()]);
    foreach ($com as $u) {
        DB::table('essentials_todos_users')->insert(['todo_id' => $id, 'user_id' => $u]);
    }

    return $id;
}

function etosPar(int $tarefa): array
{
    $t = DB::table('essentials_to_dos')->where('id', $tarefa)->first(['os_tipo', 'os_id']);

    return [$t->os_tipo, $t->os_id !== null ? (int) $t->os_id : null];
}

/** Página Inertia pedida como o navegador pede; com `$so`, só as props adiadas. */
function etosProps($t, $user, string $url, ?string $so = null, ?string $pagina = null): array
{
    $t->flushSession();
    $t->actingAs($user);
    $cab = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
    if ($so !== null) {
        $cab += ['X-Inertia-Partial-Data' => $so, 'X-Inertia-Partial-Component' => $pagina];
    }

    return (array) $t->get($url, $cab)->assertOk()->json('props');
}

it('UC-ETDC-05 · criar a tarefa ligada a uma OS da empresa grava a origem e o id', function () {
    $this->actingAs($this->veOs);
    $task = 'ETOS cria '.uniqid();
    $this->post('/essentials/todo', ['task' => $task, 'date' => '2026-12-01', 'os_tipo' => 'cv', 'os_id' => $this->os98])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(etosPar((int) DB::table('essentials_to_dos')->where('task', $task)->value('id')))->toBe(['cv', $this->os98]);

    // Sem OS, ou com o par vazio que o formulário manda, a tarefa nasce avulsa.
    foreach ([[], ['os_tipo' => null, 'os_id' => null]] as $par) {
        $avulsa = 'ETOS avulsa '.uniqid();
        $this->post('/essentials/todo', ['task' => $avulsa, 'date' => '2026-12-01'] + $par)->assertSessionHasNoErrors();
        expect(etosPar((int) DB::table('essentials_to_dos')->where('task', $avulsa)->value('id')))->toBe([null, null]);
    }
});

it('UC-ETDC-06 · [T0] OS de outra empresa, sem permissão, sem pacote ou inexistente é recusada na rota', function () {
    $tenta = function ($user, array $par) {
        $this->flushSession();
        $this->actingAs($user);
        $task = 'ETOS recusa '.uniqid();
        $r = $this->post('/essentials/todo', ['task' => $task, 'date' => '2026-12-01'] + $par);

        return [$r, DB::table('essentials_to_dos')->where('task', $task)->exists()];
    };
    $casos = [
        'outra empresa' => [$this->veOs, ['os_tipo' => 'cv', 'os_id' => $this->os99], 'os_id'],
        'sem permissão de ver a OS' => [$this->semOs, ['os_tipo' => 'cv', 'os_id' => $this->os98], 'os_id'],
        'não existe' => [$this->veOs, ['os_tipo' => 'cv', 'os_id' => 999999999], 'os_id'],
        'origem desconhecida' => [$this->veOs, ['os_tipo' => 'venda', 'os_id' => $this->os98], 'os_tipo'],
        'só o id' => [$this->veOs, ['os_id' => $this->os98], 'os_tipo'],
    ];
    foreach ($casos as $nome => [$user, $par, $campo]) {
        [$r, $gravou] = $tenta($user, $par);
        $r->assertSessionHasErrors($campo);
        expect($gravou)->toBeFalse($nome);
    }
    $this->pacotes = ['essentials_module'];
    [$r, $gravou] = $tenta($this->veOs, ['os_tipo' => 'cv', 'os_id' => $this->os98]);
    $r->assertSessionHasErrors('os_id');
    expect($gravou)->toBeFalse();
});

it('UC-ETDC-07 · a lista para escolher traz as OS em aberto que a pessoa vê, sem valor', function () {
    $fechada = etosOs((int) $this->B98->id, 'concluida');
    $lista = fn ($user) => collect(etosProps($this, $user, '/essentials/todo/create', 'ordens', 'Essentials/Todo/Create')['ordens']);

    $ids = $lista($this->veOs)->where('tipo', 'cv')->pluck('id')->all();
    expect($ids)->toContain($this->os98)->not->toContain($this->os99)->not->toContain($fechada);
    expect(array_keys($lista($this->veOs)->firstWhere('id', $this->os98)))->toBe(['tipo', 'id', 'numero', 'cliente', 'href']);
    expect($lista($this->semOs)->all())->toBe([]);
});

it('UC-ETDE-03 · editar troca e desliga a OS; salvar sem o par não mexe na ligação', function () {
    $this->actingAs($this->veOs);
    $id = etosTarefa((int) $this->B98->id, (int) $this->veOs->id, $this->os98);
    $campos = ['task' => 'ETOS editada', 'date' => '2026-12-01'];

    $this->put("/essentials/todo/{$id}", $campos)->assertSessionHasNoErrors();
    expect(etosPar($id))->toBe(['cv', $this->os98]);
    $this->put("/essentials/todo/{$id}", ['only_status' => true, 'status' => 'completed'])->assertSessionHasNoErrors();
    expect(etosPar($id))->toBe(['cv', $this->os98]);

    $this->put("/essentials/todo/{$id}", $campos + ['os_tipo' => 'cv', 'os_id' => $this->os99])->assertSessionHasErrors('os_id');
    // Metade do par não apaga a outra metade.
    $this->put("/essentials/todo/{$id}", $campos + ['os_id' => null])->assertSessionHasErrors('os_tipo');
    expect(etosPar($id))->toBe(['cv', $this->os98]);

    $outra = etosOs((int) $this->B98->id);
    $this->put("/essentials/todo/{$id}", $campos + ['os_tipo' => 'cv', 'os_id' => $outra])->assertSessionHasNoErrors();
    expect(etosPar($id))->toBe(['cv', $outra]);
    $this->put("/essentials/todo/{$id}", $campos + ['os_tipo' => null, 'os_id' => null])->assertSessionHasNoErrors();
    expect(etosPar($id))->toBe([null, null]);
});

it('UC-ETDE-04 · quem não vê a OS edita o resto da tarefa sem desfazer a ligação', function () {
    $id = etosTarefa((int) $this->B98->id, (int) $this->veOs->id, $this->os98, [(int) $this->semOs->id]);
    $todo = etosProps($this, $this->semOs, "/essentials/todo/{$id}/edit")['todo'];
    expect($todo['os'])->toBeNull()->and($todo['os_oculta'])->toBeTrue();

    $this->put("/essentials/todo/{$id}", ['task' => 'ETOS colega', 'date' => '2026-12-01', 'os_tipo' => 'cv', 'os_id' => $this->os98])
        ->assertSessionHasNoErrors();
    expect(DB::table('essentials_to_dos')->where('id', $id)->value('task'))->toBe('ETOS colega')
        ->and(etosPar($id))->toBe(['cv', $this->os98]);
    // Trocar por outra OS que ela também não vê é recusado.
    $this->put("/essentials/todo/{$id}", ['task' => 'x', 'date' => '2026-12-01', 'os_tipo' => 'cv', 'os_id' => etosOs((int) $this->B98->id)])
        ->assertSessionHasErrors('os_id');
});

it('UC-ETDS-07 · [T0] o detalhe mostra a OS só para quem pode vê-la', function () {
    $id = etosTarefa((int) $this->B98->id, (int) $this->veOs->id, $this->os98, [(int) $this->semOs->id]);
    $ve = etosProps($this, $this->veOs, "/essentials/todo/{$id}")['todo'];
    expect($ve['os'])->toMatchArray(['tipo' => 'cv', 'id' => $this->os98, 'href' => '/comunicacao-visual/ordens/'.$this->os98])
        ->and($ve['os_oculta'])->toBeFalse()->and($ve['os'])->not->toHaveKey('valor');

    $naoVe = etosProps($this, $this->semOs, "/essentials/todo/{$id}")['todo'];
    expect($naoVe['os'])->toBeNull()->and($naoVe['os_oculta'])->toBeTrue();

    // Linha adulterada apontando para OS da 99: nada da outra empresa sai.
    $torta = etosTarefa((int) $this->B98->id, (int) $this->veOs->id, $this->os99);
    expect(etosProps($this, $this->veOs, "/essentials/todo/{$torta}")['todo']['os'])->toBeNull();
});

it('UC-ETDC-06 · sem o módulo de Produção a tarefa segue avulsa e a OS é recusada', function () {
    $this->app->bind(OrdemDaTarefa::class, SemOrdemDaTarefa::class);
    $this->actingAs($this->veOs);
    $this->post('/essentials/todo', ['task' => 'ETOS nulo', 'date' => '2026-12-01', 'os_tipo' => 'cv', 'os_id' => $this->os98])
        ->assertSessionHasErrors('os_id');
    $this->post('/essentials/todo', ['task' => 'ETOS nulo', 'date' => '2026-12-01'])->assertSessionHasNoErrors();
});
