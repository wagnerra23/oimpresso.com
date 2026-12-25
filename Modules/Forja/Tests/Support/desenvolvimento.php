<?php

declare(strict_types=1);

use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\GitTaskLinkerService;
use Spatie\Permission\PermissionRegistrar;

/*
 * Ajuda dos testes da empresa de software (UC-DEV-*). Empresa 98 faz o papel da operadora e a 99 o
 * de cliente (ADR 0358). Exige MySQL. Cada teste liga só o que usa.
 */

function dvPreparar(string ...$ligar): void
{
    $t = test();
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('mcp_tasks')) {
        $t->markTestSkipped('Exige o schema MySQL.');
    }
    $t->equipe = $t->seededTenant();
    $t->cliente = $t->seededSupportClientTenant();
    config(['constants.operator_business_id' => (int) $t->equipe->id]);
    DB::table('system')->whereIn('key', ['desenvolvimento_recursos', 'desenvolvimento_ajustes'])->delete();
    foreach ($ligar as $recurso) {
        Recursos::gravar($recurso, true);
    }
}

function dvUser(array $permissoes, $empresa = null, array $campos = []): User
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $u = test()->usuarioComPermissoes($permissoes, $empresa ?? test()->equipe);
    DB::table('users')->where('id', $u->id)->update($campos + ['username' => 'dv_'.uniqid(), 'user_type' => 'user', 'allow_login' => 1]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return User::findOrFail($u->id);
}

function dvSess(User $u)
{
    return test()->actingAs($u)->withSession([
        'user' => ['business_id' => (int) $u->business_id, 'id' => $u->id], 'business' => ['id' => (int) $u->business_id],
    ]);
}

function dvT(string $id, array $campos = []): McpTask
{
    $t = new McpTask();
    $t->forceFill($campos + [
        'task_id' => "DV-{$id}", 'identifier' => "DV-{$id}", 'title' => "Tarefa {$id}", 'module' => 'DvTeste',
        'status' => 'todo', 'type' => 'story', 'priority' => 'p2',
    ])->save();

    return $t;
}

function dvSituacao(string $id): string
{
    return (string) McpTask::where('task_id', "DV-{$id}")->value('status');
}

/** Relata, aceita como dono e devolve o número do chamado. */
function dvChamadoAceito(User $dono, User $relator, string $texto = 'O estoque ficou errado na troca.'): int
{
    $id = (int) dvSess($relator)->postJson('/voz-do-cliente/sinal', ['tipo' => 'problema', 'texto' => $texto, 'severidade' => 2, 'tela' => 'Estoque'])->json('id');
    dvSess($dono)->from('/voz-do-cliente')->post("/voz-do-cliente/{$id}/aceitar", ['titulo' => 'Corrigir o estoque na troca'])->assertSessionHasNoErrors();

    return $id;
}

function dvPr(string $titulo, string $acao = 'closed', bool $juntado = true, string $ramo = 'conserto'): void
{
    app(GitTaskLinkerService::class)->handlePullRequestEvent([
        'action' => $acao,
        'pull_request' => ['number' => random_int(1000, 99999), 'title' => $titulo, 'body' => '', 'merged' => $juntado, 'user' => ['login' => 'x'], 'head' => ['ref' => $ramo]],
        'repository' => ['full_name' => 'a/b'],
    ]);
}

function dvEquipe(array $permissoes = []): User
{
    return dvUser(['jana.mcp.usage.all', ...$permissoes]);
}

function dvDono(): User
{
    return dvUser(['superadmin', 'jana.mcp.usage.all']);
}
