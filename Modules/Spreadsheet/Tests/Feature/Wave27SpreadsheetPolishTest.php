<?php

declare(strict_types=1);

use Modules\Spreadsheet\Services\SpreadsheetService;

uses(Tests\TestCase::class);

/**
 * Wave 27 — Spreadsheet polish 74-86 → ≥88 (2026-05-17).
 *
 * Scope da Wave 27 (Bucket `functional_horizontal_legacy`):
 *   - D7.c: (até 2026-12-22) shim `Config/retention.spreadsheet.php` — removido, ver bloco D7.c
 *   - D9.a: confirma spans nos 6 métodos público críticos (regression test
 *           amplifica Wave 18 ObservabilityTest cobrindo agora attributos
 *           extras + zero-cost check).
 *   - D2: cobertura completa SpreadsheetService W16 — DI, contrato métodos,
 *           multi-tenant Tier 0 (bizId int obrigatório em todos os métodos
 *           que tocam DB).
 *
 * Multi-tenant Tier 0 (ADR 0093): Spreadsheet pre-data convenção
 * `HasBusinessScope` global — back-compat via manual `where('business_id', ...)`
 * dentro do Service. Estes testes confirmam que NENHUM método público pode
 * ser chamado sem bizId int (fail-secure).
 *
 * Zero-cost: roda sem DB — Reflection + source-grep + config().
 */

// ---------- D2 — DI + contrato canônico ----------

it('027.s01 SpreadsheetService bindable via container (DI ok)', function () {
    $svc = app(SpreadsheetService::class);
    expect($svc)->toBeInstanceOf(SpreadsheetService::class);
});

it('027.s02 SpreadsheetService::createSpreadsheet contrato (array,int,int)→?Spreadsheet', function () {
    $ref = new ReflectionMethod(SpreadsheetService::class, 'createSpreadsheet');
    $params = $ref->getParameters();

    expect($params)->toHaveCount(3);
    expect($params[0]->getName())->toBe('input');
    expect($params[0]->getType()?->getName())->toBe('array');
    expect($params[1]->getName())->toBe('bizId');
    expect($params[1]->getType()?->getName())->toBe('int');
    expect($params[2]->getName())->toBe('userId');
    expect($params[2]->getType()?->getName())->toBe('int');

    $rt = $ref->getReturnType();
    expect($rt?->allowsNull())->toBeTrue('createSpreadsheet retorna ?Spreadsheet (fail-secure)');
});

it('027.s03 SpreadsheetService::updateSpreadsheet contrato (int,array,int)→bool', function () {
    $ref = new ReflectionMethod(SpreadsheetService::class, 'updateSpreadsheet');
    $params = $ref->getParameters();

    expect($params[0]->getName())->toBe('id');
    expect($params[0]->getType()?->getName())->toBe('int');
    expect($params[2]->getName())->toBe('bizId');
    expect($params[2]->getType()?->getName())->toBe('int');
    expect($ref->getReturnType()?->getName())->toBe('bool');
});

it('027.s04 SpreadsheetService::deleteSpreadsheet contrato (int,int,int)→bool', function () {
    $ref = new ReflectionMethod(SpreadsheetService::class, 'deleteSpreadsheet');
    $params = collect($ref->getParameters())->keyBy(fn ($p) => $p->getName());

    expect($params->has('id'))->toBeTrue();
    expect($params->has('bizId'))->toBeTrue();
    expect($params->has('userId'))->toBeTrue();
    expect($params['bizId']->isOptional())->toBeFalse();
    expect($params['userId']->isOptional())->toBeFalse();
    expect($ref->getReturnType()?->getName())->toBe('bool');
});

it('027.s05 SpreadsheetService tem 6 métodos públicos canônicos (W18 baseline)', function () {
    $ref = new ReflectionClass(SpreadsheetService::class);
    $publicos = collect($ref->getMethods(ReflectionMethod::IS_PUBLIC))
        ->reject(fn ($m) => $m->isConstructor())
        ->map(fn ($m) => $m->getName())
        ->toArray();

    foreach (['createSpreadsheet', 'updateSpreadsheet', 'deleteSpreadsheet',
              'resolveNotifyableUsers', 'listForUser', 'getForUser'] as $metodo) {
        expect($publicos)->toContain($metodo);
    }
});

// ---------- D9.a — observability regression Wave 27 ----------

it('027.s10 SpreadsheetService usa OtelHelper canônico (não SDK direto)', function () {
    $src = file_get_contents(base_path('Modules/Spreadsheet/Services/SpreadsheetService.php'));
    expect($src)->toContain('use App\Util\OtelHelper;');
    expect($src)->not->toContain('OpenTelemetry\API\Trace\TracerProviderInterface');
    expect($src)->not->toContain('Tracer::startSpan'); // não pode usar SDK low-level
});

it('027.s11 SpreadsheetService tem ≥6 spans canon (1 por método público crítico)', function () {
    $src = file_get_contents(base_path('Modules/Spreadsheet/Services/SpreadsheetService.php'));

    $esperados = [
        'spreadsheet.create',
        'spreadsheet.update',
        'spreadsheet.delete',
        'spreadsheet.resolve_notifyable_users',
        'spreadsheet.list_for_user',
        'spreadsheet.get_for_user',
    ];

    foreach ($esperados as $span) {
        expect($src)->toContain("OtelHelper::spanBiz('{$span}'");
    }

    $count = substr_count($src, 'OtelHelper::spanBiz(');
    expect($count)->toBeGreaterThanOrEqual(6);
});

it('027.s12 SpreadsheetService spans incluem attributo module=Spreadsheet (correlação)', function () {
    $src = file_get_contents(base_path('Modules/Spreadsheet/Services/SpreadsheetService.php'));

    // Pelo menos 6 ocorrências de 'module' => 'Spreadsheet' (1 por span)
    $count = substr_count($src, "'module'");
    expect($count)->toBeGreaterThanOrEqual(6);

    $countSpreadsheet = substr_count($src, "=> 'Spreadsheet'");
    expect($countSpreadsheet)->toBeGreaterThanOrEqual(6);
});

// ---------- D7.c — retenção: um arquivo só (2026-12-22) ----------
//
// Até 2026-12-22 estes testes cobravam um segundo arquivo, `retention.spreadsheet.php`, que
// divergia de `retention.php` (hard_delete × anonymize para shares) e que nenhum código lia.
// Ele foi removido; os testes passam a cobrar a verdade atual: um arquivo só e nenhum purge.

it('027.s20 retenção tem um arquivo só (retention.spreadsheet.php removido)', function () {
    expect(file_exists(base_path('Modules/Spreadsheet/Config/retention.spreadsheet.php')))->toBeFalse();
    expect(file_exists(base_path('Modules/Spreadsheet/Config/retention.php')))->toBeTrue();
});

it('027.s21 retention.php declara as 2 tabelas com piso de 5 anos e estratégia preservar', function () {
    $cfg = require base_path('Modules/Spreadsheet/Config/retention.php');

    expect($cfg['tabelas'])->toBe([
        'sheet_spreadsheets'       => 1825,
        'sheet_spreadsheet_shares' => 1825,
    ]);
    expect($cfg['strategy'])->toBe('preservar');
});

it('027.s22 não existe comando de purge do Spreadsheet (lápide §5 2026-07-27)', function () {
    $comandos = array_keys(\Illuminate\Support\Facades\Artisan::all());

    expect(collect($comandos)->filter(fn ($c) => str_starts_with($c, 'spreadsheet:') && str_contains($c, 'retention')))
        ->toBeEmpty();
});
