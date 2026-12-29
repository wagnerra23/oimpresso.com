<?php
// @covers-us US-ESS-005
// @covers-us US-ESS-006
// @covers-us US-ESS-010

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Modules\Essentials\Entities\EssentialsLeave;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Isolamento multi-tenant Tier 0 das licenças (férias/afastamento) — pelo CAMINHO REAL.
 *
 * Até 2026-12-22 este arquivo testava o `where('business_id', 99)` que ele mesmo
 * escrevia (tautologia) e gravava na empresa 1 real sem transação. Agora cada
 * cenário passa pelo `EssentialsLeaveController` (HTTP) ou pelo `ScopeByBusiness`
 * do Model, com sessão do tenant 98 e alvo no 99, sempre com controle positivo no
 * próprio tenant.
 *
 * Fixtures por `DB::table`: o `EssentialsLeave` usa `HasBusinessScope`, e o fixture
 * não pode depender do escopo que se mede. Admin#98 → Gate::before autoriza as
 * cláusulas de permissão (crud_all_leave / approve_leave): a pergunta é de TENANT.
 *
 * ADR 0093 (Tier 0) · ADR 0358 (tenant 98 × adversário 99). NUNCA biz=4 nem biz=1.
 */
const MTL_BIZ = 98;
const MTL_BIZ_ALHEIO = 99;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL (lane essentials-pest).');
    }
    if (! Schema::hasTable('essentials_leaves')) {
        $this->markTestSkipped('essentials_leaves ausente — rode o migrate do Essentials.');
    }
    $this->seededTenant();
    $this->seededSupportClientTenant();

    $user = User::where('business_id', MTL_BIZ)->first();
    $alheio = User::withoutGlobalScopes()->where('business_id', MTL_BIZ_ALHEIO)->first();
    if (! $user || ! $alheio) {
        $this->markTestSkipped('Sem user nos tenants 98/99 — o seed canônico não rodou.');
    }
    $role = Role::firstOrCreate(['name' => 'Admin#'.MTL_BIZ, 'guard_name' => 'web'], ['business_id' => MTL_BIZ]);
    if (! $user->hasRole($role->name)) {
        $user->assignRole($role->name);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Notification::fake();
    $this->mtlUser = $user;
    $this->mtlAlheio = $alheio;

    session()->flush();
    $this->actingAs($user);
});

function mtlLicenca(int $biz, int $userId, string $status = 'pending'): int
{
    return (int) DB::table('essentials_leaves')->insertGetId([
        'business_id' => $biz, 'user_id' => $userId, 'essentials_leave_type_id' => null,
        'ref_no' => 'MTL-'.substr(md5(uniqid('', true)), 0, 10),
        'start_date' => '2099-05-01', 'end_date' => '2099-05-02',
        'reason' => 'fixture do MultiTenantLeaveTest', 'status' => $status,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function mtlStatus(int $id): ?string
{
    return DB::table('essentials_leaves')->where('id', $id)->value('status');
}

it('LIST · a lista do tenant 98 traz a licença do 98 e nunca a do 99', function () {
    $minha = mtlLicenca(MTL_BIZ, (int) $this->mtlUser->id);
    $alheia = mtlLicenca(MTL_BIZ_ALHEIO, (int) $this->mtlAlheio->id);
    $manifest = public_path('build-inertia/manifest.json');

    // `licencas` é Inertia::defer — sem o partial a lista viria vazia (vácuo).
    $resp = $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
        'X-Inertia-Partial-Data' => 'licencas',
        'X-Inertia-Partial-Component' => 'Essentials/Licencas/Index',
    ])->get('/hrm/leave')->assertStatus(200);

    $refs = collect($resp->json('props.licencas.data') ?? [])->pluck('ref_no')->all();
    expect($refs)->toContain(DB::table('essentials_leaves')->where('id', $minha)->value('ref_no'));
    expect($refs)->not->toContain(DB::table('essentials_leaves')->where('id', $alheia)->value('ref_no'));
});

it('DELETE · excluir a licença do 99 com sessão do 98 não apaga (a do 98 some)', function () {
    $minha = mtlLicenca(MTL_BIZ, (int) $this->mtlUser->id);
    $alheia = mtlLicenca(MTL_BIZ_ALHEIO, (int) $this->mtlAlheio->id);
    $ajax = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    $this->withHeaders($ajax)->delete("/hrm/leave/{$minha}")->assertOk()->assertJsonPath('success', true);
    expect(DB::table('essentials_leaves')->where('id', $minha)->exists())->toBeFalse();

    $this->withHeaders($ajax)->delete("/hrm/leave/{$alheia}");
    expect(DB::table('essentials_leaves')->where('id', $alheia)->exists())->toBeTrue();
});

it('STATUS · mudar o status da licença do 99 com sessão do 98 não muda nada (a do 98 muda)', function () {
    $minha = mtlLicenca(MTL_BIZ, (int) $this->mtlUser->id);
    $alheia = mtlLicenca(MTL_BIZ_ALHEIO, (int) $this->mtlAlheio->id);
    $ajax = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    // `cancelled` não passa pela checagem de saldo do tipo: a pergunta fica só no tenant.
    $this->withHeaders($ajax)
        ->post('/hrm/change-status', ['leave_id' => $minha, 'status' => 'cancelled', 'status_note' => 'MTL'])
        ->assertOk()->assertJsonPath('success', true);
    expect(mtlStatus($minha))->toBe('cancelled');

    $resp = $this->withHeaders($ajax)
        ->post('/hrm/change-status', ['leave_id' => $alheia, 'status' => 'cancelled', 'status_note' => 'MTL']);
    expect($resp->status() === 200 && $resp->json('success') === true)->toBeFalse();
    expect(mtlStatus($alheia))->toBe('pending');
});

it('ESCOPO · o Model, com sessão do 98, não acha a licença do 99 por id (e acha a do 98)', function () {
    $minha = mtlLicenca(MTL_BIZ, (int) $this->mtlUser->id);
    $alheia = mtlLicenca(MTL_BIZ_ALHEIO, (int) $this->mtlAlheio->id);

    // A rota popula a sessão (SetSessionData) — sem request o escopo ficaria sem empresa.
    $this->get('/hrm/leave');
    expect((int) session('user.business_id'))->toBe(MTL_BIZ);

    // Sem `where` no teste: quem filtra é o ScopeByBusiness (HasBusinessScope).
    expect(EssentialsLeave::find($minha))->not->toBeNull();
    expect(EssentialsLeave::find($alheia))->toBeNull();
});
