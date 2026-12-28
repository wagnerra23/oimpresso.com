<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Lote 2.1 da auditoria do Essentials (2026-12-22, itens D2 e D3): tarefa e Base de
 * conhecimento só aceitam usuário e pai da empresa da sessão.
 *
 * Antes, `users.*`, `user_ids.*` e `parent_id` só exigiam que o id existisse em qualquer
 * empresa: a tarefa era atribuída e notificada a usuário de fora, e o livro restrito
 * ganhava leitor de fora.
 *
 * Tier 0 (ADR 0093 + ADR 0358): sessão na empresa fictícia 98; o id de fora vem da 99.
 * Cada recusa tem controle positivo com id da 98, para provar que a regra separa as duas
 * empresas e não recusa tudo. NUNCA biz=4.
 */
const EASE_BIZ = 98;
const EASE_BIZ_FORA = 99;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL.');
    }
    foreach (['essentials_to_dos', 'essentials_todos_users', 'essentials_kb', 'essentials_kb_users'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode o migrate do Essentials.");
        }
    }
    $user = User::where('business_id', EASE_BIZ)->first();
    $fora = User::where('business_id', EASE_BIZ_FORA)->first();
    if (! $user || ! $fora) {
        $this->markTestSkipped('Sem usuário nas empresas 98 e 99 — o seed canônico não rodou.');
    }
    $role = Role::firstOrCreate(['name' => 'Admin#'.EASE_BIZ, 'guard_name' => 'web'], ['business_id' => EASE_BIZ]);
    if (! $user->hasRole($role->name)) {
        $user->assignRole($role);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Notification::fake();

    // Colega da mesma empresa: o controle positivo.
    $this->colega = (int) DB::table('users')->insertGetId([
        'first_name' => 'Colega 98', 'username' => 'ease_colega_'.uniqid(), 'password' => bcrypt('x'),
        'business_id' => EASE_BIZ, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->eu = $user;
    $this->fora = (int) $fora->id;
    session()->flush();
    $this->actingAs($user);
});

function easeLivro(int $biz, int $autor): int
{
    return (int) DB::table('essentials_kb')->insertGetId([
        'business_id' => $biz, 'title' => 'EASE livro '.uniqid(), 'content' => '<p>x</p>',
        'status' => 'published', 'kb_type' => 'knowledge_base', 'parent_id' => null,
        'share_with' => 'only_with', 'created_by' => $autor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function easeTarefa(int $biz, int $autor): int
{
    return (int) DB::table('essentials_to_dos')->insertGetId([
        'business_id' => $biz, 'task' => 'EASE '.uniqid(), 'task_id' => 'EASE-'.substr(md5(uniqid('', true)), 0, 10),
        'date' => now(), 'status' => 'new', 'priority' => 'medium',
        'created_by' => $autor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('D2 · [T0] criar tarefa atribuída a usuário de outra empresa é recusado e ninguém é notificado', function () {
    $task = 'EASE D2 fora '.uniqid();

    $this->post('/essentials/todo', ['task' => $task, 'date' => now()->format('Y-m-d'), 'users' => [$this->fora]])
        ->assertSessionHasErrors('users.0');

    expect(DB::table('essentials_to_dos')->where('task', $task)->exists())->toBeFalse();
    Notification::assertNothingSent();
});

it('D2 · criar tarefa atribuída a colega da mesma empresa grava a atribuição', function () {
    $task = 'EASE D2 dentro '.uniqid();

    $this->post('/essentials/todo', ['task' => $task, 'date' => now()->format('Y-m-d'), 'users' => [$this->colega]])
        ->assertSessionHasNoErrors()->assertRedirect();

    $id = DB::table('essentials_to_dos')->where('task', $task)->value('id');
    expect($id)->not->toBeNull();
    expect(DB::table('essentials_todos_users')->where('todo_id', $id)->pluck('user_id')->map('intval')->all())
        ->toContain($this->colega);
});

it('D2 · [T0] editar tarefa trocando o atribuído por usuário de outra empresa é recusado', function () {
    $id = easeTarefa(EASE_BIZ, (int) $this->eu->id);

    $this->put("/essentials/todo/{$id}", ['task' => 'EASE editada', 'date' => now()->format('Y-m-d'), 'users' => [$this->fora]])
        ->assertSessionHasErrors('users.0');

    expect(DB::table('essentials_todos_users')->where('todo_id', $id)->where('user_id', $this->fora)->exists())->toBeFalse();

    $this->put("/essentials/todo/{$id}", ['task' => 'EASE editada', 'date' => now()->format('Y-m-d'), 'users' => [$this->colega]])
        ->assertSessionHasNoErrors();
});

it('D3 · [T0] livro restrito não aceita leitor de outra empresa ao criar; aceita colega', function () {
    $titulo = 'EASE D3 '.uniqid();
    $base = ['title' => $titulo, 'kb_type' => 'knowledge_base', 'share_with' => 'only_with'];

    $this->post('/essentials/knowledge-base', $base + ['user_ids' => [$this->fora]])
        ->assertSessionHasErrors('user_ids.0');
    expect(DB::table('essentials_kb')->where('title', $titulo)->exists())->toBeFalse();

    $this->post('/essentials/knowledge-base', $base + ['user_ids' => [$this->colega]])
        ->assertSessionHasNoErrors()->assertRedirect();
    $id = DB::table('essentials_kb')->where('title', $titulo)->value('id');
    expect(DB::table('essentials_kb_users')->where('kb_id', $id)->pluck('user_id')->map('intval')->all())
        ->toBe([$this->colega]);
});

it('D3 · [T0] livro restrito não aceita leitor de outra empresa ao editar', function () {
    $livro = easeLivro(EASE_BIZ, (int) $this->eu->id);
    $dados = ['title' => 'EASE D3 editado', 'share_with' => 'only_with'];

    $this->put("/essentials/knowledge-base/{$livro}", $dados + ['user_ids' => [$this->fora]])
        ->assertSessionHasErrors('user_ids.0');
    expect(DB::table('essentials_kb_users')->where('kb_id', $livro)->where('user_id', $this->fora)->exists())->toBeFalse();

    $this->put("/essentials/knowledge-base/{$livro}", $dados + ['user_ids' => [$this->colega]])
        ->assertSessionHasNoErrors();
    expect(DB::table('essentials_kb_users')->where('kb_id', $livro)->pluck('user_id')->map('intval')->all())
        ->toBe([$this->colega]);
});

it('D3 · [T0] seção pendurada em livro de outra empresa é recusada; em livro da empresa, aceita', function () {
    $livroFora = easeLivro(EASE_BIZ_FORA, $this->fora);
    $livroMeu = easeLivro(EASE_BIZ, (int) $this->eu->id);
    $titulo = 'EASE secao '.uniqid();

    $this->post('/essentials/knowledge-base', ['title' => $titulo, 'kb_type' => 'section', 'parent_id' => $livroFora])
        ->assertSessionHasErrors('parent_id');
    expect(DB::table('essentials_kb')->where('title', $titulo)->exists())->toBeFalse();

    $this->post('/essentials/knowledge-base', ['title' => $titulo, 'kb_type' => 'section', 'parent_id' => $livroMeu])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect((int) DB::table('essentials_kb')->where('title', $titulo)->value('parent_id'))->toBe($livroMeu);
});
