<?php

declare(strict_types=1);
// @covers-us US-FISIO-082
// Cobre UC-FPS-53, UC-FPS-54 (Fisio/Pacientes/Show.casos.md).

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Fisio\Entities\ProgressionDecision;
use Modules\Fisio\Exceptions\DadoClinicoImutavelException;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Progressão pela regra de dor (US-FISIO-082; ADR 0461): a aba Programa recebe a sugestão
 * calculada no servidor; o fisio aprova ou recusa, e a decisão grava regra, evidência recalculada,
 * quem e quando. Nada muda no programa sozinho. Decisão é prontuário: sem UPDATE nem DELETE.
 *
 * Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite: schema MySQL do UltimatePOS (LC-13).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['fisio_progression_decisions'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Carbon::setTestNow('2026-12-01 15:00:00');
    $this->b98 = (int) $this->seededTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    F::pacote([$this->b98]);
    F::como($this, $this->u98);
    $this->p = F::paciente($this->b98, $this->u98->id);
    $this->prog = F::programa($this->p, [F::exercicio(null)], $this->u98->id);
    // Dor 3 nos dias anteriores e 6 hoje: subiu 2,8 pontos sobre a média → reduzir a carga.
    foreach (['2026-11-26' => 3, '2026-11-27' => 3, '2026-11-28' => 4, '2026-11-29' => 3, '2026-11-30' => 3, '2026-12-01' => 6] as $dia => $dor) {
        F::checkin($this->p, $this->prog, $dia, [], $dor);
    }
    $this->url = "/fisio/pacientes/{$this->p->id}/progressao";
});

afterEach(fn () => Carbon::setTestNow());

it('UC-FPS-53 · a aba Programa recebe a sugestão de reduzir a carga, calculada no servidor', function () {
    $prog = F::props($this, $this->u98, "/fisio/pacientes/{$this->p->id}/programa", 'Fisio/Pacientes/Show', 'progressao');

    expect($prog['sugestao']['regra'])->toBe('reduzir_carga')
        ->and($prog['sugestao']['evidencia']['ate'])->toBe('2026-12-01')
        ->and($prog['decisoes'])->toBe([]);
});

it('UC-FPS-54 · aprovar registra regra, evidência do servidor, quem e quando; a mesma evidência não volta', function () {
    $id = $this->postJson($this->url, [
        'regra' => 'reduzir_carga', 'decisao' => 'aprovada', 'nota' => 'Reduzi as séries.',
        'evidence' => ['forjada' => true], 'decided_by' => 999, 'business_id' => 99999,
    ])->assertCreated()->json('id');

    $d = ProgressionDecision::query()->findOrFail($id);
    expect($d->rule)->toBe('reduzir_carga')
        ->and($d->decision)->toBe('aprovada')
        ->and((int) $d->business_id)->toBe($this->b98)
        ->and((int) $d->decided_by)->toBe((int) $this->u98->id)
        ->and((int) $d->program_id)->toBe((int) $this->prog->id)
        ->and($d->decided_at->toDateTimeString())->toBe('2026-12-01 15:00:00')
        ->and($d->evidence_until->toDateString())->toBe('2026-12-01')
        ->and($d->evidence['ultima']['dor'])->toBe(6)
        ->and($d->evidence)->not->toHaveKey('forjada')
        ->and($d->note)->toBe('Reduzi as séries.');

    $prog = F::props($this, $this->u98, "/fisio/pacientes/{$this->p->id}/programa", 'Fisio/Pacientes/Show', 'progressao');
    expect($prog['sugestao'])->toBeNull()
        ->and($prog['decisoes'][0]['decisao'])->toBe('aprovada');
});

it('UC-FPS-54 · recusar também fica registrado; regra diferente da sugestão de agora é 422', function () {
    $this->postJson($this->url, ['regra' => 'aumentar_duracao', 'decisao' => 'aprovada'])
        ->assertStatus(422)->assertJsonValidationErrors('regra');
    $this->postJson($this->url, ['regra' => 'reduzir_carga', 'decisao' => 'talvez'])
        ->assertStatus(422)->assertJsonValidationErrors('decisao');

    $this->postJson($this->url, ['regra' => 'reduzir_carga', 'decisao' => 'recusada'])->assertCreated();
    expect(ProgressionDecision::query()->where('patient_id', $this->p->id)->pluck('decision')->all())->toBe(['recusada']);
});

it('UC-FPS-54 · sem fisio.editar: 403; paciente de outra empresa: 404; nada grava', function () {
    $leitor = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant());
    F::como($this, $leitor);
    $this->postJson($this->url, ['regra' => 'reduzir_carga', 'decisao' => 'aprovada'])->assertForbidden();

    $u99 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededSupportClientTenant());
    F::trocarPacote((int) $u99->business_id, true);
    $p99 = F::paciente((int) $u99->business_id, $u99->id);
    F::como($this, $this->u98);
    $this->postJson("/fisio/pacientes/{$p99->id}/progressao", ['regra' => 'reduzir_carga', 'decisao' => 'aprovada'])->assertNotFound();

    // SUPERADMIN: conferência cross-tenant — o escopo da sessão esconderia linhas da 99.
    expect(ProgressionDecision::withoutGlobalScopes()->whereIn('patient_id', [$this->p->id, $p99->id])->count())->toBe(0);
});

it('UC-FPS-54 · decisão registrada não se altera nem se apaga (model e banco)', function () {
    $id = $this->postJson($this->url, ['regra' => 'reduzir_carga', 'decisao' => 'aprovada'])->assertCreated()->json('id');
    $d = ProgressionDecision::query()->findOrFail($id);

    expect(fn () => $d->update(['decision' => 'recusada']))->toThrow(DadoClinicoImutavelException::class)
        ->and(fn () => $d->delete())->toThrow(DadoClinicoImutavelException::class)
        ->and(fn () => DB::table('fisio_progression_decisions')->where('id', $id)->update(['decision' => 'recusada']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('fisio_progression_decisions')->where('id', $id)->delete())->toThrow(QueryException::class);
});