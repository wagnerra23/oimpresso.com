<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Contracts\Tool;
use Modules\Forja\Services\ToolRegistry;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Auditoria do módulo Forja (2026-12-22) — achado crítico conferido no código:
 * o `Gate::before` (app/Providers/AuthServiceProvider.php) aprova para o papel
 * `Admin#{business_id}` toda permissão que não é de plataforma. `forja.tools.execute`,
 * `forja.team_scopes.manage` e `jana.mcp.tasks.read/write` não são. Resultado: o dono de
 * QUALQUER empresa executava as ferramentas internas (write_file, run_test, git_commit_wip,
 * consulta SQL do Boost), se concedia escrita em qualquer módulo e lia/mudava o roadmap do
 * time.
 *
 * O conserto põe nas três telas a permissão que abre o resto da Forja,
 * `jana.mcp.usage.all` (admin_only no catálogo MCP → fora do bypass do Admin#).
 *
 * UC-TOOLS-06 `[T0]` — o dono de empresa (Admin#98) não executa ferramenta nem vê a tela.
 * UC-TSCOPE-06 `[T0]` — o dono de empresa não concede acesso, nem a usuário de outra empresa.
 * UC-RGT-11 `[T0]` — o dono de empresa não abre o roadmap do time nem muda prazo.
 *
 * Controle em cada caso:
 *   - o MESMO usuário `can()` a permissão própria da tela (prova que o bypass existe e que o
 *     403 vem do gate novo, não de outra camada — §5 2026-09-27);
 *   - o MESMO usuário, recebendo `jana.mcp.usage.all`, passa.
 *
 * Tier 0 (ADR 0358): tenant fictício 98 × cliente fictício 99. NUNCA biz=4.
 * Ferramenta FALSA num ToolRegistry real: nada é escrito no disco.
 * Stack exige MySQL: em sqlite PULA (LC-13) — leia as assertions, não "0 failed".
 *
 * @see Modules/Forja/Http/Controllers/Admin/ToolsController.php
 * @see Modules/Forja/Http/Controllers/Admin/TeamScopesController.php
 * @see Modules/Forja/Http/Controllers/RoadmapGanttController.php
 */
const FPDONO_TOOL = 'uc_fpdono_fake_escrita';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: a stack UltimatePOS exige schema MySQL.');
    }
    foreach (['users', 'business', 'roles', 'permissions', 'mcp_tool_executions', 'mcp_user_module_access'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode com DB_CONNECTION=mysql e o schema baseline.");
        }
    }

    $registry = new ToolRegistry();
    $registry->register(new class implements Tool
    {
        public function name(): string { return FPDONO_TOOL; }

        public function description(): string { return 'Tool falsa de escrita do ForjaPlataformaDonoDeEmpresaTest.'; }

        public function inputSchema(): array { return ['type' => 'object', 'properties' => []]; }

        public function category(): string { return 'escrita'; }

        public function isReadOnly(): bool { return false; }

        public function execute(array $input): array { return ['ok' => true, 'output' => [], 'error' => null]; }
    });
    app()->instance(ToolRegistry::class, $registry);

    // Ninguém é superadmin neste teste.
    config(['constants.administrator_usernames' => 'ninguem-fpdono-'.uniqid()]);

    $this->tenant = $this->seededTenant();
    $this->dono = fpdonoDonoDaEmpresa($this->tenant);
});

/** Dono da empresa: papel `Admin#{business_id}` e nenhuma permissão direta. */
function fpdonoDonoDaEmpresa($business): User
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user = test()->usuarioComPermissoes([], $business);
    DB::table('users')->where('id', $user->id)->update([
        'username' => 'fpdono_'.uniqid(),
        'user_type' => 'user',
        'allow_login' => 1,
    ]);

    $attrs = ['name' => 'Admin#'.$business->id, 'guard_name' => 'web'];
    if (Schema::hasColumn('roles', 'business_id')) {
        $attrs['business_id'] = $business->id;
    }
    $user = User::findOrFail($user->id);
    $user->assignRole(Role::firstOrCreate($attrs));
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function fpdonoSessao(User $user)
{
    return test()
        ->actingAs($user)
        ->withSession([
            'user.business_id' => (int) $user->business_id,
            'user' => ['business_id' => (int) $user->business_id, 'id' => $user->id],
        ]);
}

function fpdonoDarPlataforma(User $user): User
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Permission::findOrCreate('jana.mcp.usage.all', 'web');
    $user->givePermissionTo('jana.mcp.usage.all');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

it('UC-TOOLS-06 — o dono de empresa (Admin#98) não executa ferramenta nem vê a tela de ferramentas', function () {
    // O bypass existe: sem o gate novo, este usuário passaria no abort_unless do controller.
    expect($this->dono->can('forja.tools.execute'))->toBeTrue();
    expect($this->dono->can('jana.mcp.usage.all'))->toBeFalse();

    $antes = DB::table('mcp_tool_executions')->max('id') ?? 0;

    fpdonoSessao($this->dono)
        ->postJson('/ads/admin/tools/'.FPDONO_TOOL.'/execute', ['input' => []])
        ->assertForbidden();
    fpdonoSessao($this->dono)->get('/ads/admin/tools')->assertForbidden();

    expect(DB::table('mcp_tool_executions')->where('id', '>', $antes)->count())->toBe(0);

    // Controle positivo: o MESMO usuário, com a permissão da plataforma, executa e audita.
    $plataforma = fpdonoDarPlataforma($this->dono);
    fpdonoSessao($plataforma)
        ->postJson('/ads/admin/tools/'.FPDONO_TOOL.'/execute', ['input' => []])
        ->assertOk()
        ->assertJsonPath('ok', true);

    expect(DB::table('mcp_tool_executions')->where('id', '>', $antes)->count())->toBe(1);
});

it('UC-TSCOPE-06 — o dono de empresa não concede acesso, nem a usuário de outra empresa', function () {
    expect($this->dono->can('forja.team_scopes.manage'))->toBeTrue();

    $outraEmpresa = $this->seededSupportClientTenant();
    expect((int) $outraEmpresa->id)->not->toBe((int) $this->tenant->id);
    $alvo = User::factory()->create([
        'business_id' => $outraEmpresa->id,
        'username' => 'fpdono_alvo_'.uniqid(),
        'user_type' => 'user',
        'allow_login' => 1,
    ]);

    $dados = ['user_id' => $alvo->id, 'module' => 'Compras', 'can_read' => true, 'can_write' => true, 'can_execute_tools' => true];

    fpdonoSessao($this->dono)->post('/ads/admin/team-scopes/grant', $dados)->assertForbidden();
    fpdonoSessao($this->dono)->get('/ads/admin/team-scopes')->assertForbidden();
    expect(DB::table('mcp_user_module_access')->where('user_id', $alvo->id)->count())->toBe(0);

    // Controle positivo: com a permissão da plataforma, a MESMA concessão grava.
    $plataforma = fpdonoDarPlataforma($this->dono);
    fpdonoSessao($plataforma)->post('/ads/admin/team-scopes/grant', $dados)->assertSessionHasNoErrors();
    expect(DB::table('mcp_user_module_access')->where('user_id', $alvo->id)->where('module', 'Compras')->exists())->toBeTrue();
});

it('UC-RGT-11 — o dono de empresa não abre o roadmap do time nem muda prazo', function () {
    if (! Schema::hasTable('mcp_tasks')) {
        $this->markTestSkipped('Tabela mcp_tasks ausente — schema baseline não aplicado.');
    }

    expect($this->dono->can('jana.mcp.tasks.read'))->toBeTrue();
    expect($this->dono->can('jana.mcp.tasks.write'))->toBeTrue();

    fpdonoSessao($this->dono)->get('/forja/roadmap-gantt')->assertForbidden();
    fpdonoSessao($this->dono)
        ->patchJson('/forja/roadmap-gantt/tasks/999999999/schedule', ['due_date' => '2027-01-15'])
        ->assertForbidden();

    // Controle positivo: com a permissão da plataforma, o roadmap abre.
    $plataforma = fpdonoDarPlataforma($this->dono);
    fpdonoSessao($plataforma)->get('/forja/roadmap-gantt')->assertOk();
});
