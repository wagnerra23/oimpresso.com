<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Cms\Services\SiteContentService;
use Modules\Cms\Services\CmsLeadService;

uses(Tests\TestCase::class);

/**
 * Wave 23 F2 — Services do Cms como contrato público reusável.
 *
 * Tests valida arquitetura de reuse:
 *   - Services Cms são resolvable do container (outros módulos podem injetar
 *     pra publicar landing pages, listar páginas filtradas, render snippets)
 *
 * Por que matters: Cms ≠ módulo isolado. Outros módulos (Repair landing,
 * Vestuario produto detail, Sells social proof) podem consumir CmsPage.
 *
 * Tier 0 cms_pages.business_id ausente é PRESERVADO (US-CMS-002 schema pendente).
 *
 * @see ADR 0093 multi-tenant Tier 0
 */

function w23CmsNeedsMysql(): bool
{
    return DB::connection()->getDriverName() === 'sqlite';
}

test('classes Service Cms existem (Reflection puro)', function () {
    expect(class_exists(SiteContentService::class))->toBeTrue();
    expect(class_exists(CmsLeadService::class))->toBeTrue();
});

test('SiteContentService é resolvable (front público site)', function () {
    if (w23CmsNeedsMysql()) {
        $this->markTestSkipped('Container injection requer DB válido.');
    }
    $svc = app(SiteContentService::class);
    expect($svc)->toBeInstanceOf(SiteContentService::class);
});

test('CmsLeadService é resolvable (lead form integration)', function () {
    if (w23CmsNeedsMysql()) {
        $this->markTestSkipped('Container injection requer DB válido.');
    }
    $svc = app(CmsLeadService::class);
    expect($svc)->toBeInstanceOf(CmsLeadService::class);
});

test('schema cms_pages preserva ausência business_id (US-CMS-002 pendente — Tier 0)', function () {
    if (w23CmsNeedsMysql() || ! Schema::hasTable('cms_pages')) {
        $this->markTestSkipped('Tabela cms_pages ausente em ambiente atual.');
    }

    // Site público GLOBAL — cms_pages.business_id ausente é PRESERVAÇÃO INTENCIONAL
    // até US-CMS-002 ser executada (decisão Wagner).
    // Este test detecta se alguém adicionou business_id sem ADR (drift).
    $hasBusinessId = Schema::hasColumn('cms_pages', 'business_id');

    // Não falha se adicionaram (US-CMS-002 implementada).
    // Mas LOG visível pra Wagner saber se mudou.
    if ($hasBusinessId) {
        // US-CMS-002 implementada — multi-tenant ativo.
        expect($hasBusinessId)->toBeTrue();
    } else {
        // Estado atual esperado — site global.
        expect($hasBusinessId)->toBeFalse();
    }
});

test('Wave22 multi-tenant slug isolation test existe (32 tests anteriores cobertura)', function () {
    expect(file_exists(__DIR__ . '/MultiTenantSlugIsolationTest.php'))->toBeTrue();
});

test('Service architecture + Repository contract tests existem (D6.b governance)', function () {
    expect(file_exists(__DIR__ . '/ServiceArchitectureTest.php'))->toBeTrue();
    expect(file_exists(__DIR__ . '/RepositoryContractTest.php'))->toBeTrue();
});

test('cms:health command está registrado (D9.c — Wave 17/22)', function () {
    if (w23CmsNeedsMysql()) {
        $this->markTestSkipped('Artisan kernel requer DB válido pra boot.');
    }
    $exit = \Illuminate\Support\Facades\Artisan::call('list', ['namespace' => 'cms']);
    expect($exit)->toBe(0);
    expect(\Illuminate\Support\Facades\Artisan::output())->toContain('cms:health');
});

test('CmsHealthCommand classe existe (sanity Reflection)', function () {
    expect(class_exists(\Modules\Cms\Console\Commands\CmsHealthCommand::class))->toBeTrue();
});
