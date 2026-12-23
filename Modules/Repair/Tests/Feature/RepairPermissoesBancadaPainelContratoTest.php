<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Repair\Entities\RepairStatus;
use Modules\Repair\Services\KanbanProductionService;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Spatie\Permission\Models\Permission;
use Tests\Support\WithSeededTenant;

/**
 * Lote 1.1 da auditoria do Repair (2026-12-22) — permissões da Bancada, do Painel e do
 * início de pipeline FSM.
 *
 * Antes: `ProducaoOficinaController@index/move`, `DashboardController@index` e
 * `RepairFsmActionController@startPipeline` só exigiam login. O `move` trocava o status
 * da OS sem `job_sheet.edit` e sem o registro `status_changed`.
 *
 * Tenant 98 (fictício, ADR 0358); o vizinho de isolamento é o 99. biz=4 proibido.
 * Tudo dentro de transação revertida (DatabaseTransactions).
 */
uses(Tests\TestCase::class, WithSeededTenant::class, DatabaseTransactions::class);

beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null) {
        $this->markTestSkipped($motivo);
    }
});

function rpbUsuario(int $businessId, array $permissoes): \App\User
{
    $user = Fx::usuario($businessId, superadmin: false);
    foreach (array_merge(['access_all_locations'], $permissoes) as $nome) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']));
    }
    Fx::sessao($businessId, (int) $user->id);

    return $user;
}

/** Dois status ativos (nenhum concluído: mover para concluído dispara a venda da OS). */
function rpbOsEmExecucao(int $businessId, int $criadoPor): array
{
    $inicio = (int) DB::table('repair_statuses')->insertGetId([
        'business_id' => $businessId, 'name' => 'RPB-INICIO', 'sort_order' => -1000,
        'is_completed_status' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $fim = (int) DB::table('repair_statuses')->insertGetId([
        'business_id' => $businessId, 'name' => 'RPB-FIM', 'sort_order' => 100000,
        'is_completed_status' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $contato = Fx::cliente($businessId, $criadoPor, 'Cliente RPB');
    $os = Fx::os($businessId, $contato, $fim, $criadoPor);

    return ['os' => $os, 'fim' => $fim, 'inicio' => $inicio];
}

it('mover card na bancada sem job_sheet.edit dá 403 e não troca o status', function () {
    $biz = (int) $this->seededTenant()->id;
    $user = rpbUsuario($biz, ['repair.view']);
    $fx = rpbOsEmExecucao($biz, (int) $user->id);

    $this->actingAs($user)
        ->post("/repair/producao-oficina/{$fx['os']}/move", ['column' => 'recepcao'])
        ->assertForbidden();

    expect((int) DB::table('repair_job_sheets')->where('id', $fx['os'])->value('status_id'))->toBe($fx['fim']);
});

it('mover card com job_sheet.edit troca o status e grava status_changed', function () {
    $biz = (int) $this->seededTenant()->id;
    $user = rpbUsuario($biz, ['job_sheet.edit']);
    $fx = rpbOsEmExecucao($biz, (int) $user->id);

    $statuses = RepairStatus::where('business_id', $biz)->orderBy('sort_order')->get();
    $esperado = (new KanbanProductionService())->findStatusForColumn($statuses, 'recepcao');
    // Sem isso o teste passaria por nada ter mudado.
    expect($esperado)->not->toBeNull()->not->toBe($fx['fim']);

    $this->actingAs($user)
        ->post("/repair/producao-oficina/{$fx['os']}/move", ['column' => 'recepcao'])
        ->assertRedirect();

    expect((int) DB::table('repair_job_sheets')->where('id', $fx['os'])->value('status_id'))->toBe((int) $esperado);
    expect(DB::table('activity_log')
        ->where('subject_type', \Modules\Repair\Entities\JobSheet::class)
        ->where('subject_id', $fx['os'])
        ->where('description', 'status_changed')
        ->exists())->toBeTrue();
});

it('mover card de OS de outra empresa dá 404 e não troca o status dela', function () {
    $biz = (int) $this->seededTenant()->id;
    $vizinho = (int) $this->seededSupportClientTenant()->id;
    $donoVizinho = Fx::usuario($vizinho, superadmin: false);
    $fxVizinho = rpbOsEmExecucao($vizinho, (int) $donoVizinho->id);

    $user = rpbUsuario($biz, ['job_sheet.edit']);
    rpbOsEmExecucao($biz, (int) $user->id);

    $this->actingAs($user)
        ->post("/repair/producao-oficina/{$fxVizinho['os']}/move", ['column' => 'recepcao'])
        ->assertNotFound();

    expect((int) DB::table('repair_job_sheets')->where('id', $fxVizinho['os'])->value('status_id'))->toBe($fxVizinho['fim']);
});

it('a bancada exige permissão de ver OS', function () {
    $biz = (int) $this->seededTenant()->id;

    $semNada = rpbUsuario($biz, []);
    $this->actingAs($semNada)->get('/repair/producao-oficina')->assertForbidden();

    $comVer = rpbUsuario($biz, ['repair.view']);
    $this->actingAs($comVer)->get('/repair/producao-oficina')->assertOk();
});

it('o painel do Repair exige permissão de ver OS', function () {
    $biz = (int) $this->seededTenant()->id;

    $semNada = rpbUsuario($biz, []);
    $this->actingAs($semNada)->get('/repair/dashboard')->assertForbidden();
});

it('iniciar pipeline FSM sem job_sheet.edit dá 403 e não põe a OS em etapa', function () {
    $biz = (int) $this->seededTenant()->id;
    $user = rpbUsuario($biz, ['repair.view']);
    $fx = rpbOsEmExecucao($biz, (int) $user->id);

    $this->actingAs($user)
        ->postJson("/repair/job-sheets/{$fx['os']}/fsm-start-pipeline")
        ->assertForbidden();

    expect(DB::table('repair_job_sheets')->where('id', $fx['os'])->value('current_stage_id'))->toBeNull();
});
