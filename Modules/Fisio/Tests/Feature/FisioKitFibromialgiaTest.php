<?php

declare(strict_types=1);
// @covers-us US-FISIO-080
// Cobre UC-FPS-49, UC-FPS-50 (Fisio/Pacientes/Show.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Modules\Fisio\Entities\Questionnaire;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Kit de avaliação de fibromialgia na ficha (US-FISIO-080; ADR 0461): TSK atrás da licença
 * (`fisio.instrumentos_liberados`), TC6 e TUG como testes de desempenho, escore do servidor e o
 * gráfico T0/T4/T12 como prop deferida `kit_fibromialgia` da aba Avaliação.
 *
 * Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite: schema MySQL do UltimatePOS (LC-13).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['fisio_questionnaires'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Carbon::setTestNow('2026-09-01 10:00:00');
    $this->b98 = (int) $this->seededTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    F::pacote([$this->b98]);
    F::como($this, $this->u98);
    $this->p = F::paciente($this->b98, $this->u98->id);
});

afterEach(fn () => Carbon::setTestNow());

function fkfTsk(int $valor): array
{
    return ['instrumento' => 'tsk', 'respostas' => ['itens' => array_fill_keys(array_map('strval', range(1, 17)), $valor)]];
}

it('UC-FPS-49 · TSK sem licença liberada: 422 e nada grava; liberada: grava o escore do servidor', function () {
    $url = "/fisio/pacientes/{$this->p->id}/questionarios";
    $this->postJson($url, fkfTsk(1))->assertStatus(422)->assertJsonValidationErrors('instrumento');
    expect(Questionnaire::query()->where('patient_id', $this->p->id)->count())->toBe(0);

    config(['fisio.instrumentos_liberados' => ['tsk']]);
    $id = $this->postJson($url, fkfTsk(1) + ['score' => 68])->assertCreated()->json('id');

    $q = Questionnaire::query()->findOrFail($id);
    expect($q->instrument)->toBe('tsk')
        ->and((float) $q->score)->toBe(29.0)                 // 13 × 1 + 4 invertidos × 4, não os 68 do corpo
        ->and($q->instrument_version)->toBe('tsk-17-br-siqueira-2007');
});

it('UC-FPS-49 · TC6 e TUG gravam sem licença, medidos pelo profissional', function () {
    $url = "/fisio/pacientes/{$this->p->id}/questionarios";
    $tc6 = $this->postJson($url, ['instrumento' => 'tc6', 'respostas' => ['valor' => 380]])->assertCreated()->json('id');
    $tug = $this->postJson($url, ['instrumento' => 'tug', 'respostas' => ['valor' => 11.4]])->assertCreated()->json('id');
    $this->postJson($url, ['instrumento' => 'tc6', 'respostas' => ['valor' => 5000]])->assertStatus(422)->assertJsonValidationErrors('respostas.valor');

    expect((float) Questionnaire::query()->findOrFail($tc6)->score)->toBe(380.0)
        ->and((float) Questionnaire::query()->findOrFail($tug)->score)->toBe(11.4);
});

it('UC-FPS-50 · a aba Avaliação recebe o kit com T0, T4 e T12 de cada instrumento', function () {
    $url = "/fisio/pacientes/{$this->p->id}/questionarios";
    foreach (['2026-09-01' => 7, '2026-09-30' => 5, '2026-11-25' => 3] as $dia => $dor) {
        Carbon::setTestNow("{$dia} 10:00:00");
        $this->postJson($url, ['instrumento' => 'eva', 'respostas' => ['valor' => $dor]])->assertCreated();
    }
    Carbon::setTestNow('2026-12-01 10:00:00');

    $kit = collect(F::props($this, $this->u98, "/fisio/pacientes/{$this->p->id}/avaliacao", 'Fisio/Pacientes/Show', 'kit_fibromialgia'))->keyBy('codigo');

    expect($kit->keys()->all())->toBe(['fiqr', 'tsk', 'psfs', 'eva', 'tc6', 'sentar_levantar_30s', 'tug'])
        ->and($kit['eva']['marcos']['t0'])->toMatchArray(['data' => '2026-09-01', 'escore' => 7, 'dias' => 0])
        ->and($kit['eva']['marcos']['t4'])->toMatchArray(['data' => '2026-09-30', 'escore' => 5, 'dias' => 29])
        ->and($kit['eva']['marcos']['t12'])->toMatchArray(['data' => '2026-11-25', 'escore' => 3, 'dias' => 85])
        ->and($kit['tc6']['marcos']['t0'])->toBeNull()
        ->and($kit['tsk']['liberado'])->toBeFalse();
});

it('UC-FPS-50 · o kit não mostra resposta de paciente de outra empresa', function () {
    $u99 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededSupportClientTenant());
    F::trocarPacote((int) $u99->business_id, true);
    $p99 = F::paciente((int) $u99->business_id, $u99->id);

    F::como($this, $this->u98);
    $this->get("/fisio/pacientes/{$p99->id}/avaliacao")->assertNotFound();
});