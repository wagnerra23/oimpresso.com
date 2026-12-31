<?php

declare(strict_types=1);
// @covers-us US-VOZDOCLIENTE-009
// Cobre UC-VOZ-36 (VozDoCliente/Caixa.casos.md): a entrega que o cartão da Jana mostra entra pelo `tasks-update`.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Laravel\Mcp\Request as McpRequest;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Mcp\Tools\TasksUpdateTool;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** `mcp_*` é governança da plataforma, sem business_id (ADR 0070): não há tenant. */
beforeEach(function () {
    if (! Schema::hasTable('mcp_tasks')) {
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

    McpTask::create(['task_id' => 'US-TENT-001', 'title' => 'Com entrega', 'module' => 'TENT', 'type' => 'story', 'status' => 'doing',
        'priority' => 'p1', 'source_path' => 'x', 'parsed_at' => now(), 'custom_fields' => ['meta_do_ciclo' => 7]]);
});

afterEach(function () {
    app('auth')->resolveUsersUsing(fn ($guard = null) => null);
});

function tentUpdate(array $params): string
{
    return (string) (new TasksUpdateTool())->handle(new McpRequest(['task_id' => 'US-TENT-001'] + $params))->content();
}

function tentCampos(): array
{
    return (array) McpTask::where('task_id', 'US-TENT-001')->first()->custom_fields;
}

it('UC-VOZ-36 grava a entrega junto com a situação e não apaga o que a tarefa já guardava', function () {
    $out = tentUpdate(['status' => 'review', 'entrega' => ['causa' => 'O frete não somava', 'link' => 'https://github.com/wagnerra23/oimpresso.com/pull/90001']]);
    expect($out)->toStartWith('✅');
    expect(McpTask::where('task_id', 'US-TENT-001')->value('status'))->toBe('review');

    tentUpdate(['entrega' => ['testes' => '12 passaram', 'causa' => '—']]);
    expect(tentCampos())->toEqual([
        'meta_do_ciclo' => 7,
        'entrega' => ['link' => 'https://github.com/wagnerra23/oimpresso.com/pull/90001', 'testes' => '12 passaram'],
    ]);
});

it('UC-VOZ-36 recusa campo desconhecido, texto longo demais e link que não é https, sem gravar nada', function (array $entrega) {
    expect(tentUpdate(['status' => 'review', 'entrega' => $entrega]))->toStartWith('❌');
    expect(tentCampos())->toEqual(['meta_do_ciclo' => 7]);
    expect(McpTask::where('task_id', 'US-TENT-001')->value('status'))->toBe('doing');
})->with([
    'campo desconhecido' => [['aprovacao' => 'sim']],
    'resposta longa'     => [['resposta' => str_repeat('a', 501)]],
    'novidade longa'     => [['novidade' => str_repeat('a', 161)]],
    'link sem https'     => [['link' => 'javascript:alert(1)']],
    'vazio'              => [[]],
]);
