<?php
// @covers-us US-ESS-022

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;

/**
 * Tarefa nova pela conversa da Jana no app (pedido [W] 2026-12-15, "Tarefas na conversa").
 * POST /api/app/tarefas e GET /api/app/tarefas/responsaveis — a gravação é a da tela web
 * (TodoService::criar, ADR 0440: o usuário confirma no cartão, o sistema grava).
 *
 * Tier 0 (ADR 0093): responsável de OUTRA empresa → 422 e nada gravado; a lista de responsáveis
 * só traz gente da empresa do token. Sem permissão de atribuir, a tarefa fica com quem criou.
 *
 * Tenant 98 (ADR 0358), adversário 99. Usuários criados aqui, sem papel.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! file_exists(storage_path('oauth-public.key'))) {
        \Illuminate\Support\Facades\Artisan::call('passport:keys', ['--force' => true]);
    }
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    foreach (['essentials_to_dos', 'essentials_todos_users'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}).");
        }
    }
    Notification::fake();

    $this->tenant = $this->seededTenant();
    $this->adversario = $this->seededSupportClientTenant();

    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $mu);
});

function appNovaUsuario(int $businessId, string $nome): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => $nome, 'last_name' => 'Teste', 'username' => 'app_nova_' . uniqid(), 'password' => 'x',
        'business_id' => $businessId, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return User::findOrFail($id);
}

/** Libera `essentials.assign_todos` só neste teste. */
function appNovaPodeAtribuir(): void
{
    Gate::before(fn ($u, string $habilidade) => $habilidade === 'essentials.assign_todos' ? true : null);
}

it('cria a tarefa com responsável da mesma empresa, prazo e aviso ao responsável', function () {
    appNovaPodeAtribuir();
    $eu = appNovaUsuario((int) $this->tenant->id, 'Ana');
    $felipe = appNovaUsuario((int) $this->tenant->id, 'Felipe');
    Passport::actingAs($eu, [], 'api');
    $prazo = now()->addDays(2)->toDateString();

    $r = $this->postJson('/api/app/tarefas', ['titulo' => 'Conferir arte do Bistrô', 'responsavel_id' => $felipe->id, 'prazo' => $prazo])
        ->assertCreated();

    expect($r->json('titulo'))->toBe('Conferir arte do Bistrô')
        ->and($r->json('responsavel'))->toBe('Felipe Teste')
        ->and($r->json('prazo'))->toBe($prazo)
        ->and($r->json('mensagem'))->toBe('Tarefa criada: Conferir arte do Bistrô — para Felipe Teste.');
    $id = (int) str_replace('todo:', '', (string) $r->json('id'));
    $linha = DB::table('essentials_to_dos')->where('id', $id)->first();
    expect((int) $linha->business_id)->toBe((int) $this->tenant->id)
        ->and((int) $linha->created_by)->toBe((int) $eu->id)
        ->and(DB::table('essentials_todos_users')->where('todo_id', $id)->pluck('user_id')->map(fn ($v) => (int) $v)->all())->toBe([(int) $felipe->id]);
    Notification::assertSentTo($felipe, \Modules\Essentials\Notifications\NewTaskNotification::class);
});

it('Tier 0: responsável de outra empresa → 422 e nada é gravado; o da mesma empresa grava (controle)', function () {
    appNovaPodeAtribuir();
    $eu = appNovaUsuario((int) $this->tenant->id, 'Ana');
    $intruso = appNovaUsuario((int) $this->adversario->id, 'Zeca');
    Passport::actingAs($eu, [], 'api');
    $antes = DB::table('essentials_to_dos')->count();

    $this->postJson('/api/app/tarefas', ['titulo' => 'Tarefa cruzada', 'responsavel_id' => $intruso->id])
        ->assertStatus(422)->assertJsonPath('erro', 'responsavel');
    expect(DB::table('essentials_to_dos')->count())->toBe($antes);

    $this->postJson('/api/app/tarefas', ['titulo' => 'Tarefa minha', 'responsavel_id' => $eu->id])->assertCreated();
    expect(DB::table('essentials_to_dos')->count())->toBe($antes + 1);
});

it('sem permissão de atribuir, a tarefa fica com quem criou e a lista só traz a própria pessoa', function () {
    $eu = appNovaUsuario((int) $this->tenant->id, 'Ana');
    $colega = appNovaUsuario((int) $this->tenant->id, 'Bruno');
    Passport::actingAs($eu, [], 'api');

    expect($this->getJson('/api/app/tarefas/responsaveis')->assertOk()->json('responsaveis'))
        ->toBe([['id' => (int) $eu->id, 'nome' => 'Ana Teste']]);

    $r = $this->postJson('/api/app/tarefas', ['titulo' => 'Ligar para a gráfica', 'responsavel_id' => $colega->id])->assertCreated();
    $id = (int) str_replace('todo:', '', (string) $r->json('id'));
    expect(DB::table('essentials_todos_users')->where('todo_id', $id)->pluck('user_id')->map(fn ($v) => (int) $v)->all())->toBe([(int) $eu->id]);
});

it('Tier 0: com permissão, a lista de responsáveis só traz gente da empresa do token', function () {
    appNovaPodeAtribuir();
    $eu = appNovaUsuario((int) $this->tenant->id, 'Ana');
    $intruso = appNovaUsuario((int) $this->adversario->id, 'Zeca');
    Passport::actingAs($eu, [], 'api');

    $ids = array_column($this->getJson('/api/app/tarefas/responsaveis')->assertOk()->json('responsaveis'), 'id');

    expect($ids)->toContain((int) $eu->id)->and($ids)->not->toContain((int) $intruso->id);
});

it('título curto ou prazo fora do formato → 422', function () {
    $eu = appNovaUsuario((int) $this->tenant->id, 'Ana');
    Passport::actingAs($eu, [], 'api');

    $this->postJson('/api/app/tarefas', ['titulo' => 'ab'])->assertStatus(422);
    $this->postJson('/api/app/tarefas', ['titulo' => 'Tarefa válida', 'prazo' => '15/12/2026'])->assertStatus(422);
});

it('empresa sem o módulo de tarefas → 403 e nada gravado', function () {
    // O mock troca ANTES da primeira requisição: a rota guarda o controller (e o ModuleUtil
    // do construtor) depois da primeira chamada, e uma troca no meio do teste não teria efeito.
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(false);
    app()->instance(ModuleUtil::class, $mu);
    $eu = appNovaUsuario((int) $this->tenant->id, 'Ana');
    Passport::actingAs($eu, [], 'api');
    $antes = DB::table('essentials_to_dos')->where('business_id', (int) $this->tenant->id)->count();

    $this->postJson('/api/app/tarefas', ['titulo' => 'Tarefa válida'])->assertForbidden()->assertJsonPath('erro', 'sem_permissao');
    expect(DB::table('essentials_to_dos')->where('business_id', (int) $this->tenant->id)->count())->toBe($antes);
    $this->getJson('/api/app/tarefas/responsaveis')->assertForbidden();
});
