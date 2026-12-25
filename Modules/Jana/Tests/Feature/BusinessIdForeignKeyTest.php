<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tier 0 (ADR 0093): tabela de negócio tem `business_id` indexado E com FK para `business`.
 * Migration `2026_12_22_120000_jana_business_id_fk_business` (auditoria Jana 2026-12-22, L3 · P1.1/P1.2).
 *
 * Só MySQL: a migration não faz nada no sqlite. Roda na lane `jana-pest`, que migra o schema real.
 * TENANT: nenhum dado é gravado com empresa real; o insert recusado usa uma empresa que não existe.
 */

const JANA_FK_BUSINESS = [
    'jana_assuntos' => 'fk_jana_assuntos_business',
    'jana_memoria_facts' => 'fk_jana_memoria_facts_business',
    'jana_memoria_gabarito' => 'fk_jana_memoria_gabarito_business',
    'jana_cache_semantico' => 'fk_jana_cache_semantico_business',
    'jana_negative_cache' => 'fk_jana_negative_cache_business',
    'jana_business_profile' => 'fk_jana_business_profile_business',
];

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('FK de business_id só existe no MySQL (a migration pula o sqlite).');
    }
});

it('cada tabela da Jana com business_id tem FK para business.id', function (string $tabela, string $fk) {
    $ref = DB::table('information_schema.KEY_COLUMN_USAGE')
        ->where('TABLE_SCHEMA', DB::getDatabaseName())
        ->where('TABLE_NAME', $tabela)
        ->where('CONSTRAINT_NAME', $fk)
        ->first(['COLUMN_NAME', 'REFERENCED_TABLE_NAME', 'REFERENCED_COLUMN_NAME']);

    expect($ref)->not->toBeNull("{$tabela} sem a FK {$fk}");
    expect($ref->COLUMN_NAME)->toBe('business_id');
    expect($ref->REFERENCED_TABLE_NAME)->toBe('business');
    expect($ref->REFERENCED_COLUMN_NAME)->toBe('id');
})->with(fn () => collect(JANA_FK_BUSINESS)->map(fn ($fk, $t) => [$t, $fk])->values()->all());

it('jana_memoria_facts.business_id tem o mesmo tipo de business.id', function () {
    $tipo = fn (string $t, string $c) => DB::table('information_schema.COLUMNS')
        ->where('TABLE_SCHEMA', DB::getDatabaseName())
        ->where('TABLE_NAME', $t)
        ->where('COLUMN_NAME', $c)
        ->value('COLUMN_TYPE');

    expect($tipo('jana_memoria_facts', 'business_id'))->toBe($tipo('business', 'id'));
});

it('o banco recusa um fato de memória de empresa que não existe', function () {
    $inexistente = (int) DB::table('business')->max('id') + 1000;

    expect(fn () => DB::table('jana_memoria_facts')->insert([
        'business_id' => $inexistente,
        'user_id' => 1,
        'fato' => 'fato de teste sem empresa',
        'valid_from' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('o mesmo fato com a empresa fictícia 98 entra (controle: a recusa acima é da FK)', function () {
    if (! DB::table('business')->where('id', 98)->exists()) {
        $this->markTestSkipped('tenant 98 não semeado neste banco');
    }

    DB::table('jana_memoria_facts')->insert([
        'business_id' => 98,
        'user_id' => 1,
        'fato' => 'fato de teste do tenant 98',
        'valid_from' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(DB::table('jana_memoria_facts')->where('business_id', 98)->where('fato', 'fato de teste do tenant 98')->count())->toBe(1);
});
