<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Modules\Cms\Http\Requests\DeleteCmsPageRequest;
use Modules\Cms\Services\CmsLeadService;
use Modules\Cms\Services\CmsRenderService;
use Modules\Cms\Services\SiteContentService;

uses(Tests\TestCase::class);

/**
 * Wave 27 — Cms polish 71-85 → ≥88 (2026-05-17).
 *
 * Scope da Wave 27 (Bucket `core_horizontal_estavel`):
 *   - D8.c: DeleteCmsPageRequest, a whitelist de `type` no delete.
 *   - D9.a: CmsRenderService com o span `cms.render.tracking_snippets`.
 *   - D2: regression test garantindo OtelHelper canônico + bindable via DI.
 *
 * Multi-tenant Tier 0 (ADR 0093): `cms_pages.business_id` AUSENTE preservado
 * intencionalmente (US-CMS-002 schema pendente) — site público GLOBAL.
 * Caso alguém adicione a coluna sem ADR, `Wave25CmsSaturationTest` detecta.
 *
 * Zero-cost: testes rodam sem DB — só Validator + Reflection + source-grep.
 */

// ---------- D8.c — DeleteCmsPageRequest ----------

it('027.01 DeleteCmsPageRequest aceita type vazio (delete sem filtro)', function () {
    $rules = (new DeleteCmsPageRequest)->rules();
    $v = Validator::make([], $rules);
    expect($v->fails())->toBeFalse();
});

it('027.02 DeleteCmsPageRequest aceita type whitelisted (page/blog/testimonial)', function () {
    $rules = (new DeleteCmsPageRequest)->rules();
    foreach (['page', 'blog', 'testimonial'] as $tipo) {
        $v = Validator::make(['type' => $tipo], $rules);
        expect($v->fails())->toBeFalse("type {$tipo} deveria ser aceito");
    }
});

it('027.03 DeleteCmsPageRequest rejeita type fora do whitelist (anti-mapping)', function () {
    $rules = (new DeleteCmsPageRequest)->rules();
    $v = Validator::make(['type' => '../../../etc/passwd'], $rules);
    expect($v->fails())->toBeTrue();
    expect($v->errors()->has('type'))->toBeTrue();
});

// ---------- D9.a — CmsRenderService observability ----------

it('027.10 CmsRenderService é resolvível via container (DI ok)', function () {
    $svc = app(CmsRenderService::class);
    expect($svc)->toBeInstanceOf(CmsRenderService::class);
});

it('027.11 CmsRenderService usa OtelHelper canônico (App\Util\OtelHelper)', function () {
    $src = file_get_contents(base_path('Modules/Cms/Services/CmsRenderService.php'));
    expect($src)->toContain('use App\Util\OtelHelper;');
    expect($src)->not->toContain('OpenTelemetry\API\Trace\TracerProviderInterface');
});

it('027.12 CmsRenderService tem span na leitura do rastreio', function () {
    $src = file_get_contents(base_path('Modules/Cms/Services/CmsRenderService.php'));

    $esperados = [
        'cms.render.tracking_snippets',
    ];

    foreach ($esperados as $span) {
        expect($src)->toContain("OtelHelper::spanBiz('{$span}'");
    }
});

it('027.13 os Services do Cms seguem instrumentados com OtelHelper', function () {
    $services = [
        base_path('Modules/Cms/Services/CmsLeadService.php'),
        base_path('Modules/Cms/Services/SiteContentService.php'),
        base_path('Modules/Cms/Services/CmsRenderService.php'),
    ];

    foreach ($services as $f) {
        expect(file_exists($f))->toBeTrue("Service ausente: {$f}");
        $src = file_get_contents($f);
        expect($src)->toContain('use App\Util\OtelHelper;');
        expect($src)->toContain('OtelHelper::spanBiz(');
    }
});

it('027.15 Services CMS preservados (CmsLeadService, SiteContentService) — sem regressão DI', function () {
    expect(app(CmsLeadService::class))->toBeInstanceOf(CmsLeadService::class);
    expect(app(SiteContentService::class))->toBeInstanceOf(SiteContentService::class);
});
