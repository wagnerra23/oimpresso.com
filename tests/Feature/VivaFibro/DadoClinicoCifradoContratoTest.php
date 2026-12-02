<?php

declare(strict_types=1);
// @covers-us US-ASSOC-028

use App\Casts\CifradoEmRepouso;
use App\Support\Clinico\CamposCifrados;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(DatabaseTransactions::class);

/**
 * PR C1 · C1-09 — campo clínico gravado não aparece em texto puro no banco (ADR 0473).
 * Tenant fictício 98 (ADR 0358); texto clínico é frase de fixture, nenhum paciente real.
 */
it('C1-09 todo campo do catálogo clínico é cifrado pelo Model dono da linha', function () {
    foreach (CamposCifrados::MAPA as $model => $mapa) {
        $casts = (new $model)->getCasts();
        expect((new $model)->getTable())->toBe($mapa['tabela']);
        foreach ($mapa['campos'] as $campo) {
            expect($casts[$campo] ?? null)->toBe(CifradoEmRepouso::class, "{$model}::{$campo} sem cifra");
        }
    }
});

it('C1-09 campo clínico gravado não aparece em texto puro no banco', function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Fisio (ADR 0358).');
    }
    $biz = (int) $this->seededTenant()->id;
    $dono = (int) DB::table('business')->where('id', $biz)->value('owner_id');
    $queixa = 'Queixa fixture C1-09 dor difusa ao acordar';
    $p = F::paciente($biz, $dono, ['main_complaint' => $queixa]);

    $cru = (string) DB::table('fisio_patients')->where('id', $p->id)->value('main_complaint');
    expect($cru)->not->toContain('Queixa fixture')
        ->and(CifradoEmRepouso::pareceCifrado($cru))->toBeTrue()
        ->and(Patient::withoutGlobalScopes()->find($p->id)->main_complaint)->toBe($queixa); // SUPERADMIN: teste lê a própria fixture

    // Legado em texto puro continua legível e o comando o cifra (sem mostrar conteúdo).
    DB::table('fisio_patients')->where('id', $p->id)->update(['main_complaint' => 'Legado fixture em texto puro']);
    expect(Patient::withoutGlobalScopes()->find($p->id)->main_complaint)->toBe('Legado fixture em texto puro'); // SUPERADMIN: idem

    Artisan::call('clinico:cifrar-legado');
    expect(Artisan::output())->not->toContain('Legado fixture')
        ->and(DB::table('fisio_patients')->where('id', $p->id)->value('main_complaint'))->toBe('Legado fixture em texto puro'); // simulação não grava

    Artisan::call('clinico:cifrar-legado', ['--aplicar' => true]);
    $depois = (string) DB::table('fisio_patients')->where('id', $p->id)->value('main_complaint');
    expect(CifradoEmRepouso::pareceCifrado($depois))->toBeTrue()
        ->and(Patient::withoutGlobalScopes()->find($p->id)->main_complaint)->toBe('Legado fixture em texto puro'); // SUPERADMIN: idem
});
