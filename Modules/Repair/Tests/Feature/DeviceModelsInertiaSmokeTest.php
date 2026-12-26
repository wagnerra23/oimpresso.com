<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Repair\Entities\DeviceModel;
use Spatie\Permission\Models\Permission;
use Tests\Support\WithSeededTenant;

/**
 * DeviceModelsInertiaSmokeTest — Blade T1 Migration C (2026-05-17).
 *
 * Cobre branches Inertia opt-in via flags MWART em DeviceModelController:
 *   - /repair/device-models           (index — flag MWART_REPAIR_DEVICE_MODELS_INDEX)
 *   - /repair/device-models/create    (create — flag MWART_REPAIR_DEVICE_MODELS_CREATE)
 *   - /repair/device-models/{id}/edit (edit — flag MWART_REPAIR_DEVICE_MODELS_EDIT)
 *
 * Coexistência preservada: flag OFF → Blade legacy.
 *
 * Refs:
 *   - ADR 0093 (Multi-tenant Tier 0 IRREVOGÁVEL)
 *   - ADR 0358 (empresas de teste 98 e 99; nunca 1 nem 4)
 *
 * Revisado na auditoria de 2026-12-22 (lote 2.3): os 3 renders Inertia mandavam
 * `X-Inertia-Version: 'test'`, levavam 409 e o `if (status !== 200) markTestSkipped()`
 * engolia; os 2 casos entre empresas só rodavam em sqlite, onde o beforeEach já pulava
 * por falta da tabela de permissões. Agora tudo roda em MySQL com a 98 e a 99, e
 * resposta diferente da esperada é vermelho, não skip.
 *   - ADR 0104 (MWART canônico — único caminho)
 *   - RUNBOOK: memory/requisitos/Repair/RUNBOOK-device-models.md
 */

uses(Tests\TestCase::class, WithSeededTenant::class);

/** Marcador dos registros deste arquivo — o banco do CT 100 PERSISTE entre runs. */
const DMS_TAG = '[dm-smoke]';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: o schema UltimatePOS exige MySQL (ADR 0358).');
    }
    foreach (['business', 'users', 'permissions', 'repair_device_models'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente; rode migrate + seed mínimo.");
        }
    }
    dmsLimpa();
});

afterEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite' && Schema::hasTable('repair_device_models')) {
        dmsLimpa();
    }
    config([
        'mwart.repair_device_models_index.enabled' => false,
        'mwart.repair_device_models_index.business_ids' => [],
        'mwart.repair_device_models_create.enabled' => false,
        'mwart.repair_device_models_create.business_ids' => [],
        'mwart.repair_device_models_edit.enabled' => false,
        'mwart.repair_device_models_edit.business_ids' => [],
    ]);
});

function dmsLimpa(): void
{
    DB::table('repair_device_models')->where('name', 'like', '%'.DMS_TAG.'%')->delete();
}

/** Usuário NOVO da empresa 98 com as permissões da tela, e a sessão que o layout exige. */
function bladeT1cBootstrap(): array
{
    $business = test()->seededTenant();
    $user = User::factory()->create(['business_id' => $business->id, 'username' => 'dms_'.uniqid()]);
    foreach (['access_all_locations', 'repair.view', 'repair.create', 'repair.update'] as $p) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
    }
    session([
        'user.business_id' => $business->id,
        'user.id' => $user->id,
        'business.id' => $business->id,
        'business.currency_symbol' => 'R$',
        'business' => ['id' => $business->id, 'name' => $business->name, 'currency_symbol' => 'R$'],
        'currency' => ['code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
        'is_admin' => true,
    ]);

    return [$business, $user];
}

/** Modelo gravado direto no banco, na empresa dada (o arranjo não depende do store). */
function dmsModelo(int $businessId, string $nome, int $criadoPor): int
{
    return (int) DB::table('repair_device_models')->insertGetId([
        'business_id' => $businessId,
        'name' => $nome.' '.DMS_TAG,
        'created_by' => $criadoPor,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

// ===== INDEX =====

it('Index: flag MWART OFF → Blade (sem header X-Inertia)', function () {
    [, $user] = bladeT1cBootstrap();
    config(['mwart.repair_device_models_index.enabled' => false]);

    $response = $this->actingAs($user)->get('/repair/device-models');

    $response->assertOk();
    expect($response->headers->get('X-Inertia'))->toBeNull();
});

it('Index: flag MWART ON → Inertia render Repair/DeviceModels/Index', function () {
    [, $user] = bladeT1cBootstrap();
    config([
        'mwart.repair_device_models_index.enabled' => true,
        'mwart.repair_device_models_index.business_ids' => [],
    ]);

    // Visita comum (sem X-Inertia): o assertInertia lê o data-page do HTML. Com o header
    // X-Inertia e uma versão inventada a resposta seria 409 — o handshake, não a tela.
    $response = $this->actingAs($user)->get('/repair/device-models');

    $response->assertOk();
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Repair/DeviceModels/Index')
        ->has('filters')
        ->has('brands')
        ->has('devices')
    );
});

it('Index: whitelist business_ids exclui biz fora → Blade', function () {
    [$business, $user] = bladeT1cBootstrap();
    config([
        'mwart.repair_device_models_index.enabled' => true,
        'mwart.repair_device_models_index.business_ids' => [$business->id + 999],
    ]);

    $response = $this->actingAs($user)->get('/repair/device-models');

    $response->assertOk();
    expect($response->headers->get('X-Inertia'))->toBeNull();
});

// ===== CREATE =====

it('Create: flag MWART OFF → Blade', function () {
    [, $user] = bladeT1cBootstrap();
    config(['mwart.repair_device_models_create.enabled' => false]);

    $response = $this->actingAs($user)->get('/repair/device-models/create');

    $response->assertOk();
    expect($response->headers->get('X-Inertia'))->toBeNull();
});

it('Create: flag MWART ON → Inertia render Repair/DeviceModels/Create', function () {
    [, $user] = bladeT1cBootstrap();
    config([
        'mwart.repair_device_models_create.enabled' => true,
        'mwart.repair_device_models_create.business_ids' => [],
    ]);

    $response = $this->actingAs($user)->get('/repair/device-models/create');

    $response->assertOk();
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Repair/DeviceModels/Create')
        ->has('brands')
        ->has('devices')
    );
});

// ===== EDIT =====

it('Edit: flag MWART ON com modelo do biz → Inertia render Repair/DeviceModels/Edit', function () {
    [$business, $user] = bladeT1cBootstrap();
    $id = dmsModelo((int) $business->id, 'TesteModelo-T1C', (int) $user->id);

    config([
        'mwart.repair_device_models_edit.enabled' => true,
        'mwart.repair_device_models_edit.business_ids' => [],
    ]);

    $response = $this->actingAs($user)->get("/repair/device-models/{$id}/edit");

    $response->assertOk();
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Repair/DeviceModels/Edit')
        ->where('model.id', $id)
        ->where('model.name', 'TesteModelo-T1C '.DMS_TAG)
        ->has('brands')
        ->has('devices')
    );
});

it('Edit: a 98 não abre modelo da 99 (R-REPA-001, ADR 0093) — com controle positivo', function () {
    [$business, $user] = bladeT1cBootstrap();
    $vizinho = $this->seededSupportClientTenant();
    expect((int) $business->id)->not->toBe((int) $vizinho->id);

    $proprio = dmsModelo((int) $business->id, 'Modelo-Proprio', (int) $user->id);
    $alheio = dmsModelo((int) $vizinho->id, 'Modelo-Alheio-99', (int) $user->id);

    config([
        'mwart.repair_device_models_edit.enabled' => true,
        'mwart.repair_device_models_edit.business_ids' => [],
    ]);

    // Controle positivo: o próprio abre (senão o 404 abaixo poderia ser "nada abre").
    $this->actingAs($user)->get("/repair/device-models/{$proprio}/edit")->assertOk();
    $this->actingAs($user)->get("/repair/device-models/{$alheio}/edit")->assertNotFound();
});

it('DeviceModel scope: a sessão da 98 não enxerga modelo da 99 (global scope, sem filtro manual)', function () {
    [$business, $user] = bladeT1cBootstrap();
    $vizinho = $this->seededSupportClientTenant();
    $this->actingAs($user);

    dmsModelo((int) $business->id, 'iPhone 13', (int) $user->id);
    dmsModelo((int) $business->id, 'Galaxy S22', (int) $user->id);
    dmsModelo((int) $vizinho->id, 'Pixel 7', (int) $user->id);

    // Sem `where business_id`: quem separa é o ScopeByBusiness (HasBusinessScope).
    $vistos = DeviceModel::where('name', 'like', '%'.DMS_TAG.'%')->orderBy('name')->pluck('name')->all();

    expect($vistos)->toBe(['Galaxy S22 '.DMS_TAG, 'iPhone 13 '.DMS_TAG]);
});
