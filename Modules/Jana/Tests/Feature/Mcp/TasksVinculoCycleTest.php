<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Laravel\Mcp\Request as McpRequest;
use Modules\Jana\Entities\Mcp\McpCycle;
use Modules\Jana\Entities\Mcp\McpProject;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Mcp\Tools\TasksListTool;
use Modules\Jana\Mcp\Tools\TasksUpdateTool;
use Modules\Jana\Services\TaskRegistry\TaskParserService;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * ADR 0502 — vínculo task→cycle pelas tools MCP, e o sync do SPEC não o apaga.
 *
 * Origem (2026-12-17): criado o CYCLE-2026-W52, nenhuma tool conseguia pôr task
 * nele (`tasks-update` só tinha `sprint`), e o `syncAll()` zerava a cada 10 min
 * o `cycle_id` que o rollover do `cycles-close` gravava.
 *
 * Roda contra o MySQL real da lane jana-pest, dentro de transação desfeita.
 * `mcp_*` é governança da plataforma, sem business_id (ADR 0070) — não há tenant.
 */
beforeEach(function () {
    if (! Schema::hasTable('mcp_tasks') || ! Schema::hasTable('mcp_cycles')) {
        $this->markTestSkipped('schema mcp_* ausente nesta conexão.');
    }

    app('auth')->resolveUsersUsing(fn ($guard = null) => new class implements \Illuminate\Contracts\Auth\Authenticatable
    {
        public function can($abilities, $arguments = []): bool
        {
            return (string) $abilities === 'jana.mcp.tasks.write';
        }

        public function getAuthIdentifierName() { return 'id'; }
        public function getAuthIdentifier() { return 7; }
        public function getAuthPasswordName() { return 'password'; }
        public function getAuthPassword() { return ''; }
        public function getRememberToken() { return ''; }
        public function setRememberToken($value) {}
        public function getRememberTokenName() { return 'remember_token'; }
    });

    $this->projA = McpProject::create(['key' => 'TVCA', 'name' => 'Vínculo A']);
    $this->projB = McpProject::create(['key' => 'TVCB', 'name' => 'Vínculo B']);
    $this->cycle = McpCycle::create([
        'project_id' => $this->projA->id, 'key' => 'TVC-CYCLE-1', 'name' => 'Teste',
        'start_date' => '2026-12-21', 'end_date' => '2026-12-27', 'status' => 'planning',
    ]);
    $this->cycleOutro = McpCycle::create([
        'project_id' => $this->projB->id, 'key' => 'TVC-CYCLE-2', 'name' => 'Outro',
        'start_date' => '2026-12-21', 'end_date' => '2026-12-27', 'status' => 'planning',
    ]);

    $base = ['module' => 'TVC', 'type' => 'story', 'status' => 'todo', 'priority' => 'p1',
        'source_path' => 'memory/requisitos/TVC/SPEC.md', 'parsed_at' => now()];
    McpTask::create($base + ['task_id' => 'US-TVC-001', 'title' => 'Sem projeto']);
    McpTask::create($base + ['task_id' => 'US-TVC-002', 'title' => 'Do projeto A', 'project_id' => $this->projA->id]);
});

afterEach(function () {
    app('auth')->resolveUsersUsing(fn ($guard = null) => null);
});

function tvcUpdate(array $params): string
{
    return (string) (new TasksUpdateTool())->handle(new McpRequest($params))->content();
}

function tvcList(array $params): string
{
    return (string) (new TasksListTool())->handle(new McpRequest($params))->content();
}

it('vincula task ao cycle pela key e grava cycle_id', function () {
    $out = tvcUpdate(['task_id' => 'US-TVC-001', 'cycle' => 'TVC-CYCLE-1']);

    expect($out)->toContain('US-TVC-001');
    expect((int) McpTask::where('task_id', 'US-TVC-001')->value('cycle_id'))->toBe((int) $this->cycle->id);
});

it('vincula pelo id numérico e desvincula com "—"', function () {
    tvcUpdate(['task_id' => 'US-TVC-002', 'cycle' => (string) $this->cycle->id]);
    expect((int) McpTask::where('task_id', 'US-TVC-002')->value('cycle_id'))->toBe((int) $this->cycle->id);

    tvcUpdate(['task_id' => 'US-TVC-002', 'cycle' => '—']);
    expect(McpTask::where('task_id', 'US-TVC-002')->value('cycle_id'))->toBeNull();
});

it('recusa cycle de outro projeto e não grava nada', function () {
    $out = tvcUpdate(['task_id' => 'US-TVC-002', 'cycle' => 'TVC-CYCLE-2']);

    expect($out)->toStartWith('❌');
    expect(McpTask::where('task_id', 'US-TVC-002')->value('cycle_id'))->toBeNull();
});

it('recusa cycle inexistente', function () {
    $out = tvcUpdate(['task_id' => 'US-TVC-001', 'cycle' => 'TVC-NAO-EXISTE']);

    expect($out)->toStartWith('❌');
    expect(McpTask::where('task_id', 'US-TVC-001')->value('cycle_id'))->toBeNull();
});

it('tasks-list filtra por cycle e por "none"', function () {
    tvcUpdate(['task_id' => 'US-TVC-001', 'cycle' => 'TVC-CYCLE-1']);

    $doCycle = tvcList(['module' => 'TVC', 'cycle' => 'TVC-CYCLE-1']);
    expect($doCycle)->toContain('US-TVC-001');
    expect($doCycle)->not->toContain('US-TVC-002');

    $semCycle = tvcList(['module' => 'TVC', 'cycle' => 'none']);
    expect($semCycle)->toContain('US-TVC-002');
    expect($semCycle)->not->toContain('US-TVC-001');
});

it('o sync do SPEC não apaga o cycle_id gravado (estado vivo, ADR 0502)', function () {
    tvcUpdate(['task_id' => 'US-TVC-001', 'cycle' => 'TVC-CYCLE-1']);
    $task = McpTask::where('task_id', 'US-TVC-001')->firstOrFail();

    // Candidato como o parser monta para uma US cujo SPEC não declara `cycle:`.
    $cand = array_merge($task->only(['task_id', 'description', 'module', 'type', 'source_path']), [
        'cycle_id' => null,
        'title' => 'Título novo vindo do SPEC',
    ]);

    $svc = new TaskParserService();
    $extrair = (new ReflectionClass(TaskParserService::class))->getMethod('extrairCamposDescritivos');
    $extrair->setAccessible(true);
    $task->update($extrair->invoke($svc, $cand));

    $task->refresh();
    expect($task->title)->toBe('Título novo vindo do SPEC');
    expect((int) $task->cycle_id)->toBe((int) $this->cycle->id);
});
