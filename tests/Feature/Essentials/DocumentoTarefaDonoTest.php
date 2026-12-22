<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leitura por id sem checar dono (auditoria Essentials 2026-12-22, D4 e D13).
 *
 * UC-EDOC-07 `[T0]` — `GET /essentials/document/{id}` só devolve o corpo do memo ao autor ou a
 *   quem recebeu o compartilhamento. Antes devolvia o memo de qualquer colega da empresa.
 * UC-ETDS-05 `[T0]` — `GET /essentials/view-todo-{id}-share-docs` só abre tarefa que o usuário
 *   criou ou que foi atribuída a ele (o mesmo escopo do `show`). Antes abria qualquer tarefa
 *   da empresa por id.
 *
 * Tier 0 (ADR 0093 + ADR 0358): sessão no tenant 98, adversário no 99. NUNCA biz=4.
 * Usuários novos SEM papel `Admin#98`: o admin vê toda tarefa por desenho, e com ele o caso
 * do não-atribuído não seria exercitado.
 *
 * `Tests\TestCase` NÃO se declara: `tests/Pest.php` já faz `uses(TestCase::class)->in('Feature')`.
 *
 * @covers-us US-ESS-007
 * @see Modules/Essentials/Http/Controllers/DocumentController.php
 * @see Modules/Essentials/Http/Controllers/ToDoController.php
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL.');
    }
    foreach (['essentials_documents', 'essentials_document_shares', 'essentials_to_dos', 'essentials_todos_users'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode o migrate do módulo Essentials.");
        }
    }

    $biz = $this->seededTenant();
    $this->biz = (int) $biz->id;
    $this->autor = $this->usuarioComPermissoes([], $biz);
    $this->destinatario = $this->usuarioComPermissoes([], $biz);
    $this->terceiro = $this->usuarioComPermissoes([], $biz);
    $this->alheio = $this->seededSupportClientTenant();
});

function dtdEntrar($test, User $user): void
{
    session()->flush(); // SetSessionData reconstrói a sessão a partir do usuário autenticado
    $test->actingAs($user);
}

function dtdMemo(int $biz, int $userId): int
{
    return DB::table('essentials_documents')->insertGetId([
        'business_id' => $biz,
        'user_id' => $userId,
        'type' => 'memos',
        'name' => 'DTD-'.uniqid(),
        'description' => 'corpo restrito',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function dtdTarefa(int $biz, int $createdBy): int
{
    return (int) DB::table('essentials_to_dos')->insertGetId([
        'business_id' => $biz,
        'task' => 'DTD tarefa '.uniqid(),
        'task_id' => 'DTD-'.substr(md5(uniqid('', true)), 0, 10),
        'date' => now(),
        'status' => 'new',
        'priority' => 'medium',
        'created_by' => $createdBy,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('UC-EDOC-07 · o memo abre para o autor e para quem recebeu o compartilhamento', function () {
    $memo = dtdMemo($this->biz, $this->autor->id);
    DB::table('essentials_document_shares')->insert([
        'document_id' => $memo, 'value_type' => 'user', 'value' => $this->destinatario->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    dtdEntrar($this, $this->autor);
    $this->getJson("/essentials/document/{$memo}")->assertOk()->assertJsonPath('description', 'corpo restrito');

    dtdEntrar($this, $this->destinatario);
    $this->getJson("/essentials/document/{$memo}")->assertOk()->assertJsonPath('id', $memo);
});

it('UC-EDOC-07 · colega sem compartilhamento recebe 403; memo de outra empresa dá 404', function () {
    $memo = dtdMemo($this->biz, $this->autor->id);
    $memoAlheio = dtdMemo((int) $this->alheio->id, $this->terceiro->id);

    dtdEntrar($this, $this->terceiro);
    $this->getJson("/essentials/document/{$memo}")->assertForbidden()->assertJsonMissing(['description' => 'corpo restrito']);
    $this->getJson("/essentials/document/{$memoAlheio}")->assertNotFound();
});

it('UC-ETDS-05 · docs compartilhados abrem para o criador e para o atribuído', function () {
    $tarefa = dtdTarefa($this->biz, $this->autor->id);
    DB::table('essentials_todos_users')->insert(['todo_id' => $tarefa, 'user_id' => $this->destinatario->id]);

    dtdEntrar($this, $this->autor);
    $this->getJson("/essentials/view-todo-{$tarefa}-share-docs")->assertOk()->assertJsonStructure(['task_id', 'sheets']);

    dtdEntrar($this, $this->destinatario);
    $this->getJson("/essentials/view-todo-{$tarefa}-share-docs")->assertOk();
});

it('UC-ETDS-05 · tarefa que não é minha nem atribuída a mim não abre (404), nem a de outra empresa', function () {
    $tarefa = dtdTarefa($this->biz, $this->autor->id);
    $tarefaAlheia = dtdTarefa((int) $this->alheio->id, $this->terceiro->id);

    dtdEntrar($this, $this->terceiro);
    $this->getJson("/essentials/view-todo-{$tarefa}-share-docs")->assertNotFound();
    $this->getJson("/essentials/view-todo-{$tarefaAlheia}-share-docs")->assertNotFound();
});
