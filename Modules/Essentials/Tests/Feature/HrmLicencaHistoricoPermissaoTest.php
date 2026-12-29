<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Essentials\Entities\EssentialsLeave;
use Modules\Essentials\Entities\EssentialsLeaveType;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Lote 2.3 da auditoria do Essentials (2026-12-22, item D11): o histórico de uma licença
 * (`GET /hrm/leave/activity/{id}`) segue a regra R3 do charter `Licencas/Index`.
 *
 * - `crud_all_leave`: vê o histórico de qualquer licença da empresa.
 * - `crud_own_leave`: vê só o da própria licença.
 * - nenhuma das duas: não vê nada.
 *
 * Antes bastava a empresa ter o módulo. Usuários sem o papel `Admin#98`, porque o
 * `Gate::before` libera tudo para ele e o caso deixaria de existir.
 *
 * Tier 0 (ADR 0093 + ADR 0358): empresa fictícia 98; licença da 99 dá 404. NUNCA biz=4.
 */
const EHLP_BIZ = 98;
const EHLP_BIZ_FORA = 99;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL.');
    }
    foreach (['essentials_leaves', 'essentials_leave_types', 'activity_log'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode o migrate do Essentials.");
        }
    }
    $fora = User::where('business_id', EHLP_BIZ_FORA)->first();
    if (! DB::table('business')->where('id', EHLP_BIZ)->exists() || ! $fora) {
        $this->markTestSkipped('Sem as empresas 98 e 99 — o seed canônico não rodou.');
    }

    $this->semPermissao = ehlpUsuario('sem');
    $this->soPropria = ehlpUsuario('propria', 'essentials.crud_own_leave');
    $this->todas = ehlpUsuario('todas', 'essentials.crud_all_leave');

    $tipo = EssentialsLeaveType::create(['business_id' => EHLP_BIZ, 'leave_type' => 'EHLP '.uniqid()]);
    $this->daPropria = ehlpLicenca(EHLP_BIZ, (int) $this->soPropria->id, (int) $tipo->id);
    $this->deColega = ehlpLicenca(EHLP_BIZ, (int) $this->todas->id, (int) $tipo->id);

    $tipoFora = EssentialsLeaveType::create(['business_id' => EHLP_BIZ_FORA, 'leave_type' => 'EHLP '.uniqid()]);
    $this->daOutraEmpresa = ehlpLicenca(EHLP_BIZ_FORA, (int) $fora->id, (int) $tipoFora->id);

    app(PermissionRegistrar::class)->forgetCachedPermissions();
    session()->flush();
});

function ehlpUsuario(string $rotulo, ?string $permissao = null): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'EHLP '.$rotulo, 'username' => 'ehlp_'.$rotulo.'_'.uniqid(), 'password' => bcrypt('x'),
        'business_id' => EHLP_BIZ, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $user = User::findOrFail($id);
    if ($permissao !== null) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => $permissao, 'guard_name' => 'web']));
    }

    return $user;
}

function ehlpLicenca(int $biz, int $userId, int $tipoId): int
{
    // INSERT não passa pelo global scope; business_id explícito cria na empresa pedida.
    return (int) EssentialsLeave::create([
        'business_id' => $biz, 'user_id' => $userId, 'essentials_leave_type_id' => $tipoId,
        'ref_no' => 'EHLP-'.uniqid(), 'start_date' => '2099-05-01', 'end_date' => '2099-05-02',
        'reason' => 'fixture do HrmLicencaHistoricoPermissaoTest', 'status' => 'pending',
    ])->id;
}

it('D11 · sem crud_own nem crud_all, o histórico de licença é negado', function () {
    $this->actingAs($this->semPermissao);

    $this->get("/hrm/leave/activity/{$this->daPropria}")->assertForbidden();
    $this->get("/hrm/leave/activity/{$this->deColega}")->assertForbidden();
});

it('D11 · com crud_own_leave, abre o histórico da própria licença e não o do colega', function () {
    $this->actingAs($this->soPropria);

    $this->get("/hrm/leave/activity/{$this->daPropria}")->assertOk();
    $this->get("/hrm/leave/activity/{$this->deColega}")->assertForbidden();
});

it('D11 · com crud_all_leave, abre o histórico de qualquer licença da empresa', function () {
    $this->actingAs($this->todas);

    $this->get("/hrm/leave/activity/{$this->daPropria}")->assertOk();
    $this->get("/hrm/leave/activity/{$this->deColega}")->assertOk();
});

it('D11 · [T0] licença de outra empresa, ou id inexistente, dá 404 mesmo com crud_all_leave', function () {
    $this->actingAs($this->todas);

    $this->get("/hrm/leave/activity/{$this->daOutraEmpresa}")->assertNotFound();
    $this->get('/hrm/leave/activity/999999999')->assertNotFound();
});
