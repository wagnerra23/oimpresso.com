<?php

declare(strict_types=1);

use Modules\Cms\Services\CmsLeadService;
use Modules\Cms\Services\SiteContentService;

uses(Tests\TestCase::class);

/**
 * Wave 18 — Saturação D2 Pest + D4 architecture (Cms 63 → ≥90).
 *
 * Smoke tests de contrato: garante que as classes Service foram
 * registradas no autoloader corretamente e que a assinatura pública não regrediu.
 *
 * Não toca DB — apenas reflection + container resolve.
 *
 * Cobertura:
 *  027. CmsLeadService resolve via container
 *  028. CmsLeadService recebe PiiRedactor por DI (constructor)
 *  029. SiteContentService preservado e resolve via container
 *  032. CmsLeadService não usa withoutGlobalScopes sem justificativa
 */

it('027. CmsLeadService resolve via container Laravel', function () {
    $service = app(CmsLeadService::class);
    expect($service)->toBeInstanceOf(CmsLeadService::class);
});

it('028. CmsLeadService recebe PiiRedactor por DI (constructor)', function () {
    $params = (new ReflectionMethod(CmsLeadService::class, '__construct'))->getParameters();
    $types = collect($params)->map(fn ($p) => $p->getType()?->getName())->toArray();

    expect($types)->toContain('App\Support\Privacy\PiiRedactor');
});

it('029. SiteContentService preservado e resolve via container', function () {
    $service = app(SiteContentService::class);
    expect($service)->toBeInstanceOf(SiteContentService::class);
});

it('032. CmsLeadService não usa withoutGlobalScopes sem justificativa (multi-tenant ADR 0093)', function () {
    $src = file_get_contents(base_path('Modules/Cms/Services/CmsLeadService.php'));
    if (str_contains($src, 'withoutGlobalScopes')) {
        expect($src)->toContain('// SUPERADMIN:');
    } else {
        expect(true)->toBeTrue();
    }
});
