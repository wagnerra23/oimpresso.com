<?php
// @covers-us US-ESS-001
// @covers-us US-ESS-003
// @covers-us US-ESS-004
// @covers-us US-ESS-010

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Essentials\Entities\ToDo;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Isolamento multi-tenant Tier 0 do Todo do Essentials — pelo CAMINHO REAL.
 *
 * Até 2026-12-22 este arquivo testava o `where('business_id', 99)` que ele mesmo
 * escrevia (tautologia: passava com o controller sem filtro nenhum) e gravava na
 * empresa 1 real sem transação. Agora cada cenário passa pelo `ToDoController`
 * (HTTP) ou pelo `ScopeByBusiness` do Model, com sessão do tenant 98 e alvo no 99,
 * e cada um tem controle positivo no próprio tenant — senão o "não achou" pode ser
 * só a rota quebrada.
 *
 * Fixtures por `DB::table`: o `ToDo` usa `HasBusinessScope`, e o fixture não pode
 * depender do escopo que se mede. Admin#98: o controller não aplica o filtro
 * "só próprias/atribuídas", isolando a pergunta de TENANT.
 *
 * ADR 0093 (Tier 0) · ADR 0358 (tenant 98 × adversário 99). NUNCA biz=4 nem biz=1.
 */
const MTT_BIZ = 98;
const MTT_BIZ_ALHEIO = 99;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL (lane essentials-pest).');
    }
    if (! Schema::hasTable('essentials_to_dos')) {
        $this->markTestSkipped('essentials_to_dos ausente — rode o migrate do Essentials.');
    }
    $this->seededTenant();
    $this->seededSupportClientTenant();

    $user = User::where('business_id', MTT_BIZ)->first();
    if (! $user) {
        $this->markTestSkipped('Sem user em business_id=98 — o seed canônico não rodou.');
    }
    $role = Role::firstOrCreate(['name' => 'Admin#'.MTT_BIZ, 'guard_name' => 'web'], ['business_id' => MTT_BIZ]);
    if (! $user->hasRole($role->name)) {
        $user->assignRole($role->name);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->mttUser = $user;

    session()->flush();
    $this->actingAs($user);
});

function mttTarefa(int $biz, int $autor, string $task, string $status = 'new'): int
{
    return (int) DB::table('essentials_to_dos')->insertGetId([
        'business_id' => $biz, 'task' => $task, 'task_id' => 'MTT-'.substr(md5(uniqid('', true)), 0, 10),
        'date' => now(), 'status' => $status, 'priority' => 'medium',
        'created_by' => $autor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function mttInertia($test, string $url, ?string $partial = null)
{
    $manifest = public_path('build-inertia/manifest.json');
    $headers = [
        'X-Inertia' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
    ];
    if ($partial !== null) {
        $headers['X-Inertia-Partial-Data'] = $partial;
        $headers['X-Inertia-Partial-Component'] = 'Essentials/Todo/Index';
    }

    return $test->withHeaders($headers)->get($url);
}

function mttCampo(int $id, string $coluna): mixed
{
    return DB::table('essentials_to_dos')->where('id', $id)->value($coluna);
}

it('LIST · a lista do tenant 98 traz a tarefa do 98 e nunca a do 99', function () {
    $minha = mttTarefa(MTT_BIZ, (int) $this->mttUser->id, 'MTT list minha '.uniqid());
    $alheia = mttTarefa(MTT_BIZ_ALHEIO, (int) $this->mttUser->id, 'MTT list alheia '.uniqid());

    // `todos` é Inertia::defer — sem o partial a lista viria vazia e o teste
    // passaria por AUSÊNCIA de dado, não por isolamento.
    $resp = mttInertia($this, '/essentials/todo', 'todos')->assertStatus(200);
    $ids = collect($resp->json('props.todos.data') ?? [])->pluck('id')->all();

    expect($ids)->toContain($minha);
    expect($ids)->not->toContain($alheia);
});

it('SHOW · tarefa do 99 devolve 404 com sessão do 98 (a do 98 abre)', function () {
    $minha = mttTarefa(MTT_BIZ, (int) $this->mttUser->id, 'MTT show minha '.uniqid());
    $alheia = mttTarefa(MTT_BIZ_ALHEIO, (int) $this->mttUser->id, 'MTT show alheia '.uniqid());

    mttInertia($this, "/essentials/todo/{$minha}")->assertStatus(200);
    expect(mttInertia($this, "/essentials/todo/{$alheia}")->status())->toBe(404);
});

it('EDIT · PUT na tarefa do 99 devolve 404 e não muda o título (a do 98 muda)', function () {
    $minha = mttTarefa(MTT_BIZ, (int) $this->mttUser->id, 'MTT edit minha');
    $alheia = mttTarefa(MTT_BIZ_ALHEIO, (int) $this->mttUser->id, 'MTT edit alheia');
    $payload = ['task' => 'MTT INVADIDO', 'date' => now()->format('Y-m-d'), 'priority' => 'high', 'status' => 'new'];

    $this->put("/essentials/todo/{$minha}", $payload)->assertSessionHasNoErrors()->assertRedirect();
    expect(mttCampo($minha, 'task'))->toBe('MTT INVADIDO');

    expect($this->put("/essentials/todo/{$alheia}", $payload)->status())->toBe(404);
    expect(mttCampo($alheia, 'task'))->toBe('MTT edit alheia');
});

it('DELETE · DELETE na tarefa do 99 não apaga a do 99 (a do 98 some)', function () {
    $minha = mttTarefa(MTT_BIZ, (int) $this->mttUser->id, 'MTT delete minha '.uniqid());
    $alheia = mttTarefa(MTT_BIZ_ALHEIO, (int) $this->mttUser->id, 'MTT delete alheia '.uniqid());

    $this->delete("/essentials/todo/{$minha}")->assertRedirect();
    expect(DB::table('essentials_to_dos')->where('id', $minha)->exists())->toBeFalse();

    $this->delete("/essentials/todo/{$alheia}");
    expect(DB::table('essentials_to_dos')->where('id', $alheia)->exists())->toBeTrue();
});

it('COMPLETE · trocar status da tarefa do 99 devolve 404 e não conclui (a do 98 conclui)', function () {
    $minha = mttTarefa(MTT_BIZ, (int) $this->mttUser->id, 'MTT status minha '.uniqid(), 'in_progress');
    $alheia = mttTarefa(MTT_BIZ_ALHEIO, (int) $this->mttUser->id, 'MTT status alheia '.uniqid(), 'in_progress');
    $payload = ['only_status' => 1, 'status' => 'completed'];

    $this->put("/essentials/todo/{$minha}", $payload)->assertSessionHasNoErrors();
    expect(mttCampo($minha, 'status'))->toBe('completed');

    expect($this->put("/essentials/todo/{$alheia}", $payload)->status())->toBe(404);
    expect(mttCampo($alheia, 'status'))->toBe('in_progress');
});

it('ESCOPO · o Model, com sessão do 98, não acha a tarefa do 99 por id (e acha a do 98)', function () {
    $minha = mttTarefa(MTT_BIZ, (int) $this->mttUser->id, 'MTT scope minha '.uniqid());
    $alheia = mttTarefa(MTT_BIZ_ALHEIO, (int) $this->mttUser->id, 'MTT scope alheia '.uniqid());

    // A rota popula a sessão (SetSessionData) — sem request o escopo ficaria sem empresa.
    $this->get('/essentials/todo');
    expect((int) session('user.business_id'))->toBe(MTT_BIZ);

    // Sem `where` no teste: quem filtra é o ScopeByBusiness (HasBusinessScope).
    expect(ToDo::find($minha))->not->toBeNull();
    expect(ToDo::find($alheia))->toBeNull();
});
