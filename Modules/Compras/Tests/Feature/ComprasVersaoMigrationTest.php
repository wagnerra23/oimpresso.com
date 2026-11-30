<?php

declare(strict_types=1);

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A migration `2026_11_30_120000_grava_compras_version_no_system` grava `system.compras_version`
 * quando a chave falta — o caso de produção medido em 2026-11-30 (Compras instalado antes do #9732,
 * sem versão, e por isso sem menu). Sem a chave, `ModuleUtil::isModuleInstalled('Compras')` é falso
 * e o menu do módulo não é montado.
 *
 * Roda o `up()` do arquivo de verdade, dentro de transação (DatabaseTransactions desfaz).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('system')) {
        $this->markTestSkipped('Tabela system ausente (schema UltimatePOS não carregado).');
    }
    $this->migration = require base_path('Modules/Compras/Database/Migrations/2026_11_30_120000_grava_compras_version_no_system.php');
});

it('sem a chave, grava compras_version e o Compras passa a contar como instalado', function () {
    DB::table('system')->where('key', 'compras_version')->delete();
    expect((new ModuleUtil)->isModuleInstalled('Compras'))->toBeFalse();

    $this->migration->up();

    expect(DB::table('system')->where('key', 'compras_version')->value('value'))->toBe((string) config('compras.module_version', '1.0'));
    expect((new ModuleUtil)->isModuleInstalled('Compras'))->toBeTrue();
});

it('rodar de novo não duplica a chave', function () {
    DB::table('system')->where('key', 'compras_version')->delete();

    $this->migration->up();
    $this->migration->up();

    expect(DB::table('system')->where('key', 'compras_version')->count())->toBe(1);
});

it('não sobrescreve uma versão já gravada pelo instalador', function () {
    DB::table('system')->where('key', 'compras_version')->delete();
    DB::table('system')->insert(['key' => 'compras_version', 'value' => '9.9']);

    $this->migration->up();

    expect(DB::table('system')->where('key', 'compras_version')->pluck('value')->all())->toBe(['9.9']);
});
