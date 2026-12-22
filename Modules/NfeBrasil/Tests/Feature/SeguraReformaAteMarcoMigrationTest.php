<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Models\NfeBusinessConfig;

uses(Tests\TestCase::class);

/**
 * [W] 2026-12-22 "Segurar até março" — migration 2026_12_22_000000 desfaz o #12652.
 *
 *  - empresa que a 2026_12_17 ligou (sem mudança na tela) volta a `legacy`;
 *  - empresa que ligou pela tela (activity_log antes ≠ depois, último = full) fica `full`;
 *  - `hybrid_2026` não muda.
 *
 * Businesses isolados 999991..999993 (não toca biz=1/biz=4).
 * ⚠️ SKIP em SQLite / sem schema (ADR 0101): leia assertions, não "0 failed".
 */
const SEGURA_BIZ = [999991, 999992, 999993];

function seguraReformaMigration(): object
{
    return require base_path('Modules/NfeBrasil/Database/Migrations/2026_12_22_000000_segura_reforma_tributaria_ate_marco.php');
}

function seguraCriar(int $biz, string $modo): void
{
    NfeBusinessConfig::withoutGlobalScopes()->create([
        'business_id'             => $biz,
        'regime'                  => 'simples',
        'tributacao_default'      => ['cfop' => '5102', 'csosn' => '102'],
        'reforma_tributaria_modo' => $modo,
    ]);
}

function seguraLog(int $biz, string $antes, string $depois): void
{
    activity('nfe.tributacao')
        ->withProperties(['business_id' => $biz, 'reforma_tributaria_modo' => ['antes' => $antes, 'depois' => $depois]])
        ->log('config_default.upserted');
}

function seguraModo(int $biz): ?string
{
    return NfeBusinessConfig::withoutGlobalScopes()->where('business_id', $biz)->value('reforma_tributaria_modo');
}

function seguraLimpar(): void
{
    if (Schema::hasTable('nfe_business_configs')) {
        NfeBusinessConfig::withoutGlobalScopes()->whereIn('business_id', SEGURA_BIZ)->forceDelete();
    }
    if (Schema::hasTable('activity_log')) {
        DB::table('activity_log')->where('log_name', 'nfe.tributacao')
            ->where(function ($q) {
                foreach (SEGURA_BIZ as $biz) {
                    $q->orWhere('properties', 'like', '%"business_id":'.$biz.'%');
                }
            })->delete();
    }
}

beforeEach(function () {
    if (! Schema::hasTable('nfe_business_configs')
        || ! Schema::hasColumn('nfe_business_configs', 'reforma_tributaria_modo')
        || ! Schema::hasTable('activity_log')) {
        test()->markTestSkipped('nfe_business_configs/activity_log ausente (schema MySQL-only, ADR 0101)');
    }
    seguraLimpar();
});

afterEach(fn () => seguraLimpar());

it('volta a legacy quem a 2026_12_17 ligou, mantém quem ligou pela tela e não mexe em hybrid', function () {
    [$ligadaPelaMigration, $ligadaPelaTela, $hibrida] = SEGURA_BIZ;
    seguraCriar($ligadaPelaMigration, 'full');
    seguraCriar($ligadaPelaTela, 'full');
    seguraCriar($hibrida, 'hybrid_2026');
    seguraLog($ligadaPelaMigration, 'full', 'full');   // salvou o form depois, sem mudar a chave
    seguraLog($ligadaPelaTela, 'legacy', 'full');

    seguraReformaMigration()->up();

    expect(seguraModo($ligadaPelaMigration))->toBe('legacy')
        ->and(seguraModo($ligadaPelaTela))->toBe('full')
        ->and(seguraModo($hibrida))->toBe('hybrid_2026');
})->group('nfe');

it('quem ligou e depois desligou pela tela volta a legacy', function () {
    [$biz] = SEGURA_BIZ;
    seguraCriar($biz, 'full');
    seguraLog($biz, 'legacy', 'full');
    seguraLog($biz, 'full', 'legacy');

    seguraReformaMigration()->up();

    expect(seguraModo($biz))->toBe('legacy');
})->group('nfe');
