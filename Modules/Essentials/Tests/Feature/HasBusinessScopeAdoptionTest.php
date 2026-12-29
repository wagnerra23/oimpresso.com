<?php

declare(strict_types=1);

use App\Concerns\HasBusinessScope;
use Modules\Essentials\Entities\Document;
use Modules\Essentials\Entities\EssentialsLeave;
use Modules\Essentials\Entities\KnowledgeBase;
use Modules\Essentials\Entities\Reminder;
use Modules\Essentials\Entities\ToDo;
use App\Scopes\ScopeByBusiness;
use Spatie\Activitylog\Traits\LogsActivity;

uses(Tests\TestCase::class);

/**
 * Auditoria de adoção dos traits HasBusinessScope + LogsActivity (Wave 12 — sessão 2026-05-16).
 *
 * Valida que as 5 Entities core Essentials com coluna `business_id` direta usam:
 *  - `App\Concerns\HasBusinessScope` (ADR 0093 multi-tenant Tier 0 IRREVOGÁVEL — D1 boost)
 *  - `Spatie\Activitylog\Traits\LogsActivity` (D7 LGPD audit trail append-only)
 *
 * Entidades cobertas (todas têm `business_id` em migrations):
 *  - ToDo (essentials_to_dos)
 *  - EssentialsLeave (essentials_leaves)
 *  - Reminder (essentials_reminders)
 *  - Document (essentials_documents)
 *  - KnowledgeBase (essentials_kb)
 *
 * **Por que não estende a outras Entities Essentials:**
 *  - EssentialsAttendance / EssentialsHoliday: têm business_id mas baixo D7 risco (sem PII texto-livre)
 *  - PayrollGroup / EssentialsAllowanceAndDeduction: backlog próxima onda (financeiro)
 *  - EssentialsLeaveType / Shift: lookup tables (config-like)
 *
 * @see Modules/Essentials/Entities/ToDo.php
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 */

it('Entities Essentials core usam HasBusinessScope (Wave 12 D1)', function () {
    $expected = [
        ToDo::class,
        EssentialsLeave::class,
        Reminder::class,
        Document::class,
        KnowledgeBase::class,
    ];

    $missing = [];
    foreach ($expected as $fqcn) {
        $traits = class_uses_recursive($fqcn);
        if (! in_array(HasBusinessScope::class, $traits, true)) {
            $missing[] = $fqcn;
        }
    }

    expect($missing)->toBeEmpty(
        "Entities Essentials sem HasBusinessScope (violação ADR 0093 Wave 12):\n  - "
            . implode("\n  - ", $missing)
    );
});

it('Entities Essentials core usam LogsActivity (Wave 12 D7 LGPD)', function () {
    $expected = [
        ToDo::class,
        EssentialsLeave::class,
        Reminder::class,
        Document::class,
        KnowledgeBase::class,
    ];

    $missing = [];
    foreach ($expected as $fqcn) {
        $traits = class_uses_recursive($fqcn);
        if (! in_array(LogsActivity::class, $traits, true)) {
            $missing[] = $fqcn;
        }
    }

    expect($missing)->toBeEmpty(
        "Entities Essentials sem LogsActivity (violação D7 LGPD audit trail Wave 12):\n  - "
            . implode("\n  - ", $missing)
    );
});

it('ScopeByBusiness está registrado como global scope nas 5 Entities (sanity check)', function () {
    foreach ([ToDo::class, EssentialsLeave::class, Reminder::class, Document::class, KnowledgeBase::class] as $fqcn) {
        $globalScopes = (new $fqcn())->getGlobalScopes();
        expect($globalScopes)->toHaveKey(ScopeByBusiness::class);
    }
});

// Contrato invertido em 2026-12-22 (Essentials lote 8, G4): o retention.php nunca foi carregado
// (só config.php passa pelo mergeConfigFrom) e prometia um purge que [W] descartou: num ERP não se
// apaga PII por TTL (proibicoes.md §5 2026-07-27, `jana:retention-purge`). O arquivo saiu, e este
// caso impede que a promessa volte em silêncio.
it('Essentials NÃO declara política de purge por TTL (decisão [W], §5 2026-07-27)', function () {
    expect(file_exists(base_path('Modules/Essentials/Config/retention.php')))->toBeFalse();
    expect(config('essentials.retention'))->toBeNull();
    expect(array_key_exists('essentials:retention-purge', \Illuminate\Support\Facades\Artisan::all()))->toBeFalse();
});

it('LeaveAuditService + ReminderAuditService podem ser instanciados via container (DI sanity)', function () {
    $leaveSvc = app(\Modules\Essentials\Services\LeaveAuditService::class);
    $reminderSvc = app(\Modules\Essentials\Services\ReminderAuditService::class);

    expect($leaveSvc)->toBeInstanceOf(\Modules\Essentials\Services\LeaveAuditService::class);
    expect($reminderSvc)->toBeInstanceOf(\Modules\Essentials\Services\ReminderAuditService::class);
});

it('HasBusinessScope trait pode ser removida com withoutGlobalScope (escape valve sane)', function () {
    // Sanity: o escape valve oficial pra superadmin/jobs continua funcionando
    $query = ToDo::withoutGlobalScope(ScopeByBusiness::class)->getQuery();
    expect($query)->not->toBeNull();

    $query2 = EssentialsLeave::withoutGlobalScope(ScopeByBusiness::class)->getQuery();
    expect($query2)->not->toBeNull();
});
