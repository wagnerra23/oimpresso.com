<?php

declare(strict_types=1);

uses(Tests\TestCase::class);

/**
 * Wave 18 — Saturação D4 Architecture (Cms 63 → ≥90).
 *
 * Garante o pattern Controller (thin) → Service e a instrumentação D9.a em cada Service.
 *
 * Por que análise textual em vez de boot HTTP:
 * - Sem dependência de schema/DB → roda em qualquer ambiente Pest.
 * - Detecta drift se alguém remover Service/OTel num PR futuro.
 *
 * Cobertura:
 *  D4.a Service/Controller ratio
 *   002. CmsLeadService.php existe
 *   003. SiteContentService.php existe (preservado da Wave 17)
 *  D4.d AuditLog + OTel
 *   006. CmsLeadService instrumentado com OtelHelper::spanBiz
 *   008. CmsPage Entity tem LogsActivity (audit trail D7.b)
 */

it('002. CmsLeadService.php existe e namespace canônico', function () {
    $path = base_path('Modules/Cms/Services/CmsLeadService.php');
    expect(file_exists($path))->toBeTrue("CmsLeadService.php deveria existir em {$path}");
    expect(file_get_contents($path))->toContain('namespace Modules\Cms\Services;');
});

it('003. SiteContentService.php preservado (Wave 17)', function () {
    $path = base_path('Modules/Cms/Services/SiteContentService.php');
    expect(file_exists($path))->toBeTrue();
});

it('006. CmsLeadService instrumentado com OtelHelper::spanBiz (D9.a)', function () {
    $src = file_get_contents(base_path('Modules/Cms/Services/CmsLeadService.php'));
    expect($src)->toContain('use App\Util\OtelHelper;');
    expect($src)->toContain("'cms.service.lead.capturar'");
});

it('008. CmsPage Entity usa LogsActivity (D7.b audit trail LGPD)', function () {
    $src = file_get_contents(base_path('Modules/Cms/Entities/CmsPage.php'));
    expect($src)->toContain('use Spatie\Activitylog\Traits\LogsActivity;');
    expect($src)->toContain('use LogsActivity;');
});
