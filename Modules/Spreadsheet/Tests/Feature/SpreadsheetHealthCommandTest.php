<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

/**
 * `spreadsheet:health` mede as tabelas que as migrations do módulo criam.
 *
 * Até 2026-12-22 o comando procurava `spreadsheets` / `spreadsheet_shares` / `spreadsheet_id`,
 * nomes que nunca existiram (as migrations criam `sheet_spreadsheets` / `sheet_spreadsheet_shares`
 * com a coluna `sheet_spreadsheet_id`). Resultado: FAIL em qualquer ambiente com o módulo instalado.
 *
 * O teste roda o comando de verdade (`--json`) sobre o schema migrado e cobra OK nos dois checks
 * de tabela. Só lê — o comando é read-only e este teste não grava nada.
 *
 * Mutação que ele pega: voltar qualquer nome de tabela ao antigo → o check vira FAIL/WARN.
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS exige MySQL (ADR 0358).');
    }
    if (! Schema::hasTable('sheet_spreadsheets') || ! Schema::hasTable('sheet_spreadsheet_shares')) {
        $this->markTestSkipped('Tabelas do Modules/Spreadsheet ausentes — rode migrate primeiro.');
    }
});

function sheetHealthJson(): array
{
    Artisan::call('spreadsheet:health', ['--json' => true]);
    $out = Artisan::output();
    $json = json_decode(substr($out, (int) strpos($out, '{')), true);
    expect($json)->toBeArray();

    return collect($json['checks'])->keyBy('name')->all();
}

it('responde OK nas duas tabelas reais do módulo', function () {
    $checks = sheetHealthJson();

    expect($checks['spreadsheets_table_present']['status'])->toBe('OK');
    expect($checks['spreadsheets_table_present']['details'])->toContain('sheet_spreadsheets');
    expect($checks['shares_table_present']['status'])->toBe('OK');
    expect($checks['shares_table_present']['details'])->toContain('sheet_spreadsheet_shares');
});

it('os checks de uso e órfãos consultam o schema real em vez de cair em "schema parcial"', function () {
    $checks = sheetHealthJson();

    // Com as tabelas presentes, o detalhe é uma contagem — nunca o atalho de tabela ausente.
    expect($checks['spreadsheets_active_24h']['details'])->not->toBe('Tabela ausente');
    expect($checks['orphan_shares']['details'])->not->toBe('Schema parcial');
    expect($checks['orphan_shares']['details'])->toMatch('/^\d+ shares órfãos$/');
});

it('com --alert não devolve FAIL no schema migrado', function () {
    $code = Artisan::call('spreadsheet:health', ['--alert' => true]);

    // 0 = tudo OK; 1 = WARN (ex.: zero edições em 24h, esperado em base de teste). 2 seria FAIL.
    expect($code)->toBeLessThan(2);
});
