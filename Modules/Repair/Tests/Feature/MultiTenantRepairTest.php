<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Entities\RepairStatus;
use Modules\Repair\Services\KanbanProductionService;

/**
 * MultiTenantRepairTest — isolamento cross-tenant Tier 0 IRREVOGÁVEL.
 *
 * Cobre Repair (JobSheet + RepairStatus + KanbanProductionService) garantindo
 * que a empresa 98 (fictícia) nunca vê dado da 99 (fictícia) — ADR 0358.
 *
 * As consultas NÃO filtram `business_id` à mão: quem filtra é o global scope
 * `ScopeByBusiness` (trait HasBusinessScope), com sessão da 98 e um usuário
 * autenticado. Antes (auditoria 2026-12-22) cada assert fazia `where('business_id', 1)`
 * e dava verde mesmo sem o scope — media o SQL que o próprio teste escrevia.
 * Prova: com o ScopeByBusiness removido dos dois models, os 5 casos ficam vermelhos.
 *
 * NUNCA usar biz=4 (ROTA LIVRE cliente real) nem biz=1 (empresa real) — ADR 0358.
 *
 * Refs:
 *   - ADR 0093 (Multi-tenant Tier 0)
 *   - ADR 0358 (tenants de teste 98 e 99)
 *   - memory/proibicoes.md §"Multi-tenant Tier 0 IRREVOGÁVEL"
 */

uses(Tests\TestCase::class);

beforeEach(function () {
    // SQLite guard — schema sintético só roda se driver in-memory.
    if (DB::connection()->getDriverName() !== 'sqlite') {
        test()->markTestSkipped('MultiTenantRepairTest exige SQLite in-memory.');
    }

    // RepairStatus usa trait Spatie LogsActivity (D7.b LGPD audit trail) →
    // toda RepairStatus::create() dispara INSERT em `activity_log`. Sem essa
    // tabela o teste explode com "SQLSTATE no such table: activity_log".
    // Schema espelha vendor/spatie/laravel-activitylog/database/migrations/*
    // (4 migrations consolidadas).
    Schema::create('activity_log', function (Blueprint $t) {
        $t->bigIncrements('id');
        $t->string('log_name')->nullable();
        $t->text('description')->nullable();
        $t->unsignedBigInteger('subject_id')->nullable();
        $t->string('subject_type')->nullable();
        $t->unsignedBigInteger('causer_id')->nullable();
        $t->string('causer_type')->nullable();
        $t->text('properties')->nullable();
        $t->uuid('batch_uuid')->nullable();
        $t->string('event')->nullable();
        $t->unsignedInteger('business_id')->nullable();
        $t->timestamps();
    });

    // Schema mínimo pra repair_job_sheets + repair_statuses sem depender da
    // suite Repair full migrations.
    Schema::create('repair_statuses', function (Blueprint $t) {
        $t->increments('id');
        $t->integer('business_id');
        $t->string('name');
        $t->integer('sort_order')->default(0);
        $t->boolean('is_completed_status')->default(false);
        $t->timestamps();
    });

    Schema::create('repair_job_sheets', function (Blueprint $t) {
        $t->increments('id');
        $t->integer('business_id');
        $t->integer('status_id')->nullable();
        $t->string('job_sheet_no')->nullable();
        $t->string('serial_no')->nullable();
        $t->decimal('estimated_cost', 12, 2)->nullable();
        $t->timestamps();
    });

    // Contexto da empresa 98: sessão + usuário autenticado. O ScopeByBusiness só filtra
    // com auth()->check() e session('user.business_id'). O usuário é um Model sem `can()`
    // (o activity log exige Model como causer; sem Authorizable, o scope usa o ramo
    // comum, sem o OR business_id NULL do superadmin) e não é gravado no banco.
    session(['user.business_id' => 98]);
    $usuario = new class extends \Illuminate\Database\Eloquent\Model implements \Illuminate\Contracts\Auth\Authenticatable
    {
        use \Illuminate\Auth\Authenticatable;
    };
    $usuario->id = 980001;
    auth()->setUser($usuario);
});

/** Grava ignorando o scope: o arranjo põe dado nas DUAS empresas. */
function mtrCriarOs(int $biz, string $numero): JobSheet
{
    return JobSheet::withoutGlobalScopes()->create(['business_id' => $biz, 'job_sheet_no' => $numero, 'status_id' => null]); // SUPERADMIN: arranjo do teste grava nas duas empresas
}

function mtrCriarStatus(int $biz, string $nome, int $ordem, bool $pronto = false): RepairStatus
{
    return RepairStatus::withoutGlobalScopes()->create(['business_id' => $biz, 'name' => $nome, 'sort_order' => $ordem, 'is_completed_status' => $pronto]); // SUPERADMIN: arranjo do teste grava nas duas empresas
}

afterEach(function () {
    // afterEach roda MESMO em teste pulado (PHPUnit 12: tearDown gated só por
    // hasMetRequirements, que já é true antes do beforeEach/markTestSkipped).
    // repair_statuses/repair_job_sheets são reais-migradas e activity_log é CORE —
    // dropá-las no MySQL persistente do nightly corromperia o schema compartilhado.
    // DDL só em sqlite (espelha o skip-guard do beforeEach).
    if (DB::connection()->getDriverName() === 'sqlite') {
        Schema::dropIfExists('repair_job_sheets');
        Schema::dropIfExists('repair_statuses');
        Schema::dropIfExists('activity_log');
    }
});

test('JobSheet da 99 não aparece para a sessão da 98 (global scope, com controle positivo)', function () {
    mtrCriarOs(98, 'OS-A-001');
    mtrCriarOs(98, 'OS-A-002');
    mtrCriarOs(99, 'OS-X-999');

    // Controle: as 3 existem no banco.
    expect(JobSheet::withoutGlobalScopes()->count())->toBe(3); // SUPERADMIN: controle do arranjo

    // Sem filtro manual: só o scope separa.
    $vistas = JobSheet::orderBy('job_sheet_no')->pluck('job_sheet_no')->all();
    expect($vistas)->toBe(['OS-A-001', 'OS-A-002']);
});

test('RepairStatus da 99 não aparece para a sessão da 98 (mesmo nome e ordem)', function () {
    $s98 = mtrCriarStatus(98, 'Recepção', 1);
    mtrCriarStatus(99, 'Recepção', 1);

    $vistos = RepairStatus::pluck('id')->all();
    expect($vistos)->toBe([$s98->id]);
});

test('KanbanProductionService recebe só os status da 98 vindos do scope', function () {
    mtrCriarStatus(98, 'Recepção', 1);
    mtrCriarStatus(98, 'Pronto', 99, true);
    mtrCriarStatus(99, 'Triagem', 1);
    mtrCriarStatus(99, 'Aprovado', 2);
    mtrCriarStatus(99, 'Entregue', 3, true);

    $statuses = RepairStatus::orderBy('sort_order')->get();
    $map = (new KanbanProductionService())->mapStatusesToColumns($statuses);

    expect(count($map))->toBe(2);
    $pronto98 = RepairStatus::where('name', 'Pronto')->first();
    expect($pronto98)->not->toBeNull();
    expect($map[$pronto98->id])->toBe('pronto');
});

test('find() por id da 99 com sessão da 98 devolve null (com controle positivo)', function () {
    $js98 = mtrCriarOs(98, 'OS-A-100');
    $js99 = mtrCriarOs(99, 'OS-X-999');

    expect(JobSheet::find($js98->id))->not->toBeNull();
    expect(JobSheet::find($js99->id))->toBeNull();
});

test('findStatusForColumn não acha o Pronto da 99 quando a 98 não tem', function () {
    mtrCriarStatus(98, 'Triagem', 1);
    mtrCriarStatus(99, 'Pronto', 99, true);

    $statuses = RepairStatus::orderBy('sort_order')->get();
    expect($statuses)->toHaveCount(1);
    expect((new KanbanProductionService())->findStatusForColumn($statuses, 'pronto'))->toBeNull();
});
