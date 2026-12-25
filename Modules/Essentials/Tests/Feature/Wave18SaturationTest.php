<?php

declare(strict_types=1);

use App\Concerns\BelongsToBusinessViaParent;
use App\Concerns\HasBusinessScope;
use Modules\Essentials\Entities\DocumentShare;
use Modules\Essentials\Entities\EssentialsAllowanceAndDeduction;
use Modules\Essentials\Entities\EssentialsAttendance;
use Modules\Essentials\Entities\EssentialsHoliday;
use Modules\Essentials\Entities\EssentialsLeaveType;
use Modules\Essentials\Entities\EssentialsMessage;
use Modules\Essentials\Entities\EssentialsTodoComment;
use Modules\Essentials\Entities\EssentialsUserAllowancesAndDeduction;
use Modules\Essentials\Entities\EssentialsUserSalesTarget;
use Modules\Essentials\Entities\EssentialsUserShift;
use Modules\Essentials\Entities\PayrollGroup;
use Modules\Essentials\Entities\PayrollGroupTransaction;
use Modules\Essentials\Entities\Shift;
use App\Scopes\ScopeByBusiness;
use App\Scopes\ScopeByBusinessViaParent;
use Spatie\Activitylog\Traits\LogsActivity;

uses(Tests\TestCase::class);

/**
 * Wave 18 SATURATION — multi-tenant Tier 0 + D7 retention para Entities Essentials
 * que ainda não estavam cobertas pela auditoria Wave 12.
 *
 * Cobertura:
 *  - 7 Entities com business_id DIRETO → HasBusinessScope
 *    (EssentialsAttendance, EssentialsHoliday, EssentialsLeaveType, EssentialsMessage,
 *    EssentialsAllowanceAndDeduction, PayrollGroup, Shift)
 *  - 6 Entities filhas → BelongsToBusinessViaParent via FK chain
 *    (EssentialsTodoComment, EssentialsUserShift, EssentialsUserAllowancesAndDeduction,
 *    EssentialsUserSalesTarget, DocumentShare, PayrollGroupTransaction)
 *  - retention.php expanded com 9 entries novas D7
 *
 * 13 Entities × 2 datasets (with vs without scope) = cobertura full multi-tenant.
 *
 * @see Modules/Essentials/Entities/*.php (Wave 18 D1 SATURATION)
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 */

dataset('entities_business_direto', [
    'EssentialsAttendance' => [EssentialsAttendance::class],
    'EssentialsHoliday' => [EssentialsHoliday::class],
    'EssentialsLeaveType' => [EssentialsLeaveType::class],
    'EssentialsMessage' => [EssentialsMessage::class],
    'EssentialsAllowanceAndDeduction' => [EssentialsAllowanceAndDeduction::class],
    'PayrollGroup' => [PayrollGroup::class],
    'Shift' => [Shift::class],
]);

dataset('entities_via_parent', [
    'EssentialsTodoComment' => [EssentialsTodoComment::class],
    'EssentialsUserShift' => [EssentialsUserShift::class],
    'EssentialsUserAllowancesAndDeduction' => [EssentialsUserAllowancesAndDeduction::class],
    'EssentialsUserSalesTarget' => [EssentialsUserSalesTarget::class],
    'DocumentShare' => [DocumentShare::class],
    'PayrollGroupTransaction' => [PayrollGroupTransaction::class],
]);

it('Entities com business_id direto usam HasBusinessScope (Wave 18 D1 SATURATION)', function (string $fqcn) {
    // Entity sem HasBusinessScope viola ADR 0093 Tier 0 IRREVOGÁVEL
    $traits = class_uses_recursive($fqcn);
    expect($traits)->toContain(HasBusinessScope::class);
})->with('entities_business_direto');

it('Entities com business_id direto registram ScopeByBusiness no boot', function (string $fqcn) {
    // Entity sem ScopeByBusiness aplicado significa que o boot trait não rodou
    $globalScopes = (new $fqcn())->getGlobalScopes();
    expect($globalScopes)->toHaveKey(ScopeByBusiness::class);
})->with('entities_business_direto');

it('Entities filhas usam BelongsToBusinessViaParent (Wave 18 D1 SATURATION)', function (string $fqcn) {
    // Entity filha sem BelongsToBusinessViaParent viola ADR 0093 (pivot/child)
    $traits = class_uses_recursive($fqcn);
    expect($traits)->toContain(BelongsToBusinessViaParent::class);
})->with('entities_via_parent');

it('Entities filhas registram ScopeByBusinessViaParent no boot', function (string $fqcn) {
    // Entity sem ScopeByBusinessViaParent aplicado significa que o boot trait não rodou
    $globalScopes = (new $fqcn())->getGlobalScopes();
    expect($globalScopes)->toHaveKey(ScopeByBusinessViaParent::class);
})->with('entities_via_parent');

it('Entities filhas declaram businessParentRelation property', function (string $fqcn) {
    // Precisa declarar protected string $businessParentRelation pro ScopeByBusinessViaParent saber qual FK seguir
    $reflection = new ReflectionClass($fqcn);
    expect($reflection->hasProperty('businessParentRelation'))->toBeTrue();
})->with('entities_via_parent');

it('EssentialsMessage usa LogsActivity (D7 LGPD audit Wave 18)', function () {
    // EssentialsMessage precisa logar metadata (subject/to_email) — conteúdo pode citar PII
    $traits = class_uses_recursive(EssentialsMessage::class);
    expect($traits)->toContain(LogsActivity::class);
});

// O caso que conferia as 9 entradas do retention.php saiu junto com o arquivo (Essentials lote 8,
// G4: purge por TTL descartado por [W]). A ausência é provada em HasBusinessScopeAdoptionTest.

it('escape valve withoutGlobalScope continua funcionando nas Entities novas', function (string $fqcn) {
    // withoutGlobalScope deve funcionar (escape valve superadmin)
    $query = $fqcn::withoutGlobalScope(ScopeByBusiness::class)->getQuery();
    expect($query)->not->toBeNull();
})->with('entities_business_direto');
