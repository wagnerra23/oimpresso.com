<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\EstoqueFixture;

/**
 * Guard invertido de Tarefas e Metas (auditoria Essentials 2026-12-22, A1 e D6).
 *
 * O guard era `if (! (superadmin || pacote) && ! can(X)) abort`. Em empresa com o pacote a
 * primeira metade é falsa e o `abort` nunca roda: a permissão não valia nada. Agora é pacote
 * E permissão (superadmin passa direto; o admin da empresa passa pelo `Gate::before`).
 *
 * UC-ETODO-06 `[T0]` — criar, editar e excluir tarefa exigem `essentials.add_todos` /
 *   `edit_todos` / `delete_todos`.
 * UC-METAS-09 `[T0]` — ler e gravar faixas de meta exige `essentials.access_sales_target`; o
 *   colaborador de outra empresa é 404; o vendido do mês só soma venda da própria empresa.
 *
 * Tier 0 (ADR 0093 + ADR 0358): sessão no tenant 98, adversário no 99. NUNCA biz=4.
 * Usuários novos com EXATAMENTE as permissões de cada caso (sem `Admin#98`, que libera tudo).
 *
 * `Tests\TestCase` NÃO se declara: `tests/Pest.php` já faz `uses(TestCase::class)->in('Feature')`.
 *
 * @see Modules/Essentials/Http/Controllers/ToDoController.php
 * @see Modules/Essentials/Http/Controllers/SalesTargetController.php
 * @see Modules/Essentials/Http/Controllers/DashboardController.php
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL.');
    }
    foreach (['essentials_to_dos', 'essentials_user_sales_targets', 'transactions'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode o migrate do módulo Essentials.");
        }
    }

    $this->tenant = $this->seededTenant();
    $this->biz = (int) $this->tenant->id;
    $this->alheio = $this->seededSupportClientTenant();
});

function gppEntrar($test, User $user): void
{
    session()->flush(); // SetSessionData reconstrói a sessão a partir do usuário autenticado
    $test->actingAs($user);
}

function gppInertia($test, string $url)
{
    try {
        $version = (string) (new \App\Http\Middleware\HandleInertiaRequests)->version(request());
    } catch (\Throwable $e) {
        $version = '';
    }

    return $test->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $version])->get($url);
}

function gppTarefa(int $biz, int $createdBy): int
{
    return (int) DB::table('essentials_to_dos')->insertGetId([
        'business_id' => $biz,
        'task' => 'GPP tarefa '.uniqid(),
        'task_id' => 'GPP-'.substr(md5(uniqid('', true)), 0, 10),
        'date' => now(),
        'status' => 'new',
        'priority' => 'medium',
        'created_by' => $createdBy,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function gppVenda(int $biz, int $vendedor, float $total): void
{
    DB::table('transactions')->insert([
        'business_id' => $biz, 'location_id' => EstoqueFixture::locationId($biz), 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'transaction_date' => now(), 'final_total' => $total, 'total_before_tax' => $total,
        'shipping_charges' => 0, 'commission_agent' => $vendedor, 'created_by' => $vendedor,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

// ─── Tarefas ────────────────────────────────────────────────────────────────

it('UC-ETODO-06 · sem a permissão, criar, editar e excluir tarefa dão 403 e nada some', function () {
    $sem = $this->usuarioComPermissoes([], $this->tenant);
    $tarefa = gppTarefa($this->biz, $sem->id);
    gppEntrar($this, $sem);

    gppInertia($this, '/essentials/todo/create')->assertForbidden();
    gppInertia($this, "/essentials/todo/{$tarefa}/edit")->assertForbidden();
    $this->delete("/essentials/todo/{$tarefa}")->assertForbidden();

    expect(DB::table('essentials_to_dos')->where('id', $tarefa)->exists())->toBeTrue();
});

it('UC-ETODO-06 · com a permissão, criar, editar e excluir passam (controle positivo)', function () {
    $com = $this->usuarioComPermissoes(['essentials.add_todos', 'essentials.edit_todos', 'essentials.delete_todos'], $this->tenant);
    $tarefa = gppTarefa($this->biz, $com->id);
    gppEntrar($this, $com);

    gppInertia($this, '/essentials/todo/create')->assertOk();
    gppInertia($this, "/essentials/todo/{$tarefa}/edit")->assertOk();
    $this->delete("/essentials/todo/{$tarefa}")->assertRedirect();

    expect(DB::table('essentials_to_dos')->where('id', $tarefa)->exists())->toBeFalse();
});

it('UC-ETDC-05 · o Calendário leva à tela de criar tarefa, só para quem pode criar', function () {
    // Com o espaço antes: o cabeçalho tem um atalho com `data-href` para o mesmo endereço, e não é ele que se mede.
    $link = ' href="'.url('/essentials/todo/create').'"';
    $this->withoutVite();

    gppEntrar($this, $this->usuarioComPermissoes(['essentials.add_todos'], $this->tenant));
    $this->get('/calendar')->assertOk()->assertSee($link, false);

    gppEntrar($this, $this->usuarioComPermissoes([], $this->tenant));
    $this->get('/calendar')->assertOk()->assertDontSee($link, false);
});

it('UC-ETDS-07 · [T0] a tarefa no Calendário abre ela mesma, e a de outra empresa não aparece', function () {
    // O calendário só consulta módulo instalado; o banco do CI nasce sem essa marca.
    DB::table('system')->updateOrInsert(['key' => 'essentials_version'], ['value' => '1']);
    $eu = $this->usuarioComPermissoes([], $this->tenant);
    $minha = gppTarefa($this->biz, $eu->id);
    $alheia = gppTarefa((int) $this->alheio->id, $eu->id);
    gppEntrar($this, $eu);

    $eventos = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/calendar?'.http_build_query([
        'start' => now()->subDay()->toDateString(), 'end' => now()->addDay()->toDateString(), 'events' => ['todo'],
    ]))->assertOk()->json();
    $enderecos = array_map(fn (array $e) => parse_url((string) $e['url'], PHP_URL_PATH), $eventos);

    expect($enderecos)->toContain("/essentials/todo/{$minha}")->not->toContain("/essentials/todo/{$alheia}");
    gppInertia($this, "/essentials/todo/{$minha}")->assertOk();
});

it('UC-ETODO-06 · o administrador da empresa, sem permissão explícita, cria tarefa', function () {
    $papel = Role::firstOrCreate(['name' => 'Admin#'.$this->biz, 'guard_name' => 'web'], ['business_id' => $this->biz]);
    $papel->syncPermissions([]); // dentro da transação: passa só pelo papel, via Gate::before
    $novo = User::factory()->create(['business_id' => $this->biz]);
    $novo->assignRole($papel);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $admin = User::findOrFail($novo->id);
    expect($admin->getAllPermissions())->toBeEmpty();
    gppEntrar($this, $admin);

    gppInertia($this, '/essentials/todo/create')->assertOk();

    $nome = 'GPP admin '.uniqid();
    $this->post('/essentials/todo', ['task' => $nome, 'date' => now()->format('Y-m-d'), 'status' => 'new'])
        ->assertStatus(302);
    expect(DB::table('essentials_to_dos')->where('business_id', $this->biz)->where('task', $nome)
        ->where('created_by', $admin->id)->count())->toBe(1);
});

// ─── Metas ──────────────────────────────────────────────────────────────────

it('UC-METAS-09 · sem access_sales_target, a lista e a gravação de metas dão 403', function () {
    $sem = $this->usuarioComPermissoes([], $this->tenant);
    $colega = $this->usuarioComPermissoes([], $this->tenant);
    gppEntrar($this, $sem);

    gppInertia($this, '/hrm/sales-target')->assertForbidden();
    $this->get("/hrm/set-sales-target/{$colega->id}")->assertForbidden();

    $antes = DB::table('essentials_user_sales_targets')->where('user_id', $colega->id)->count();
    $this->post('/hrm/save-sales-target', [
        'user_id' => $colega->id,
        'sales_amount_start' => ['0' => '100'],
        'sales_amount_end' => ['0' => '200'],
        'commission' => ['0' => '5'],
    ])->assertForbidden();
    expect(DB::table('essentials_user_sales_targets')->where('user_id', $colega->id)->count())->toBe($antes);
});

it('UC-METAS-09 · com access_sales_target a lista abre; colaborador de outra empresa é 404', function () {
    $com = $this->usuarioComPermissoes(['essentials.access_sales_target'], $this->tenant);
    $deFora = User::factory()->create(['business_id' => $this->alheio->id]);
    gppEntrar($this, $com);

    gppInertia($this, '/hrm/sales-target')->assertOk()->assertJsonPath('component', 'Essentials/Metas');
    $this->get("/hrm/set-sales-target/{$deFora->id}")->assertNotFound();
});

it('UC-METAS-09 · o vendido do mês só soma venda da própria empresa (duas contas batem)', function () {
    $vendedor = $this->usuarioComPermissoes([], $this->tenant);
    $tag = 'GPPVend'.uniqid();
    DB::table('users')->where('id', $vendedor->id)->update(['surname' => '', 'first_name' => $tag, 'last_name' => '']);

    gppVenda($this->biz, $vendedor->id, 10.00);                 // conta
    gppVenda((int) $this->alheio->id, $vendedor->id, 7000.00);  // outra empresa: fora

    // Conta 1 — direto no banco, só a empresa da sessão.
    $esperado = (float) DB::table('transactions')->where('business_id', $this->biz)
        ->where('commission_agent', $vendedor->id)->where('type', 'sell')->where('status', 'final')
        ->sum('final_total');
    expect($esperado)->toBe(10.0);

    // Conta 2 — o endpoint de apuração (admin-only).
    $admin = User::factory()->create(['business_id' => $this->biz]);
    $papel = Role::firstOrCreate(['name' => 'Admin#'.$this->biz, 'guard_name' => 'web'], ['business_id' => $this->biz]);
    $admin->assignRole($papel);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    gppEntrar($this, User::findOrFail($admin->id));

    $linhas = $this->getJson('/essentials/user-sales-targets')->assertOk()->json('data');
    $minha = collect($linhas)->first(fn ($l) => str_contains((string) ($l[0] ?? ''), $tag));
    expect($minha)->not->toBeNull();

    // `num_f` formata com moeda e casas; só os dígitos importam: 10,00 → "1"; 7.010,00 → "701".
    expect(rtrim(preg_replace('/\D/', '', (string) $minha[2]), '0'))->toBe('1');
});
