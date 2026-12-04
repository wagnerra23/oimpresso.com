<?php

declare(strict_types=1);
// @covers-us US-NP-013

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Services\PacientesDaLinha;
use Modules\NucleoPaciente\Entities\Paciente;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-013 · Lote N2 (ADR 0466 · ADR 0485 D6): o paciente comum é do NucleoPaciente.
 *
 * Contrato: a ficha do Fisio nasce com o id do paciente do núcleo; bloquear na ficha bloqueia o
 * paciente; a cópia dos pacientes antigos é idempotente e não perde nenhum por empresa; uma clínica
 * sem ficha de fisioterapia tem paciente; e a empresa 98 não vê paciente da 99 (Tier 0 · ADR 0093)
 * nem pelo núcleo nem pela porta do LinhaCuidado. Tenants 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite (LC-13: leia as assertions).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['np_pacientes'])) {
        $this->markTestSkipped($motivo);
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([], $this->seededSupportClientTenant());
});

it('UC-NP2-01: a ficha do Fisio nasce com o id do paciente do núcleo, e um contato tem um só paciente por empresa', function () {
    $ficha = F::paciente($this->b98, (int) $this->u98->id);

    $paciente = Paciente::withoutGlobalScopes()->find($ficha->id);
    expect($paciente)->not->toBeNull()
        ->and((int) $paciente->business_id)->toBe($this->b98)
        ->and((int) $paciente->contact_id)->toBe((int) $ficha->contact_id)
        ->and((int) $ficha->paciente_id)->toBe((int) $ficha->id);

    $denovo = Paciente::garantir($this->b98, (int) $ficha->contact_id);
    expect((int) $denovo->id)->toBe((int) $ficha->id)
        ->and(Paciente::withoutGlobalScopes()->where('contact_id', $ficha->contact_id)->count())->toBe(1);
});

it('UC-NP2-02: bloquear a ficha bloqueia o paciente; a porta do LinhaCuidado deixa de achá-lo', function () {
    $ficha = F::paciente($this->b98, (int) $this->u98->id);
    $this->actingAs($this->u98); // o escopo de empresa só filtra com sessão autenticada (ScopeByBusiness)
    session(['user.business_id' => $this->b98]);
    expect(app(PacientesDaLinha::class)->existe((int) $ficha->id))->toBeTrue();

    $ficha->blocked_at = now();
    $ficha->save();

    expect(Paciente::withoutGlobalScopes()->find($ficha->id)->blocked_at)->not->toBeNull()
        ->and(app(PacientesDaLinha::class)->existe((int) $ficha->id))->toBeFalse();
});

it('UC-NP2-03: a cópia dos pacientes antigos é idempotente, com o mesmo id e a mesma contagem por empresa', function () {
    $contato = F::contato($this->b98, (int) $this->u98->id);
    // Ficha antiga, gravada antes do N2: sem paciente no núcleo e sem paciente_id.
    $id = (int) DB::table('fisio_patients')->insertGetId([
        'business_id' => $this->b98, 'contact_id' => $contato, 'status' => 'ativo', 'sessions_per_week' => 3,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(Paciente::withoutGlobalScopes()->find($id))->toBeNull();

    $migracao = require base_path('Modules/Fisio/Database/Migrations/2026_12_04_000002_copia_pacientes_para_o_nucleo.php');
    $migracao->up();

    $contar = fn (string $t) => DB::table($t)->where('business_id', $this->b98)->count();
    $fisio = $contar('fisio_patients');
    $nucleo = $contar('np_pacientes');
    expect(Paciente::withoutGlobalScopes()->find($id))->not->toBeNull()
        ->and((int) Paciente::withoutGlobalScopes()->find($id)->contact_id)->toBe($contato)
        ->and((int) DB::table('fisio_patients')->where('id', $id)->value('paciente_id'))->toBe($id)
        ->and($nucleo)->toBeGreaterThanOrEqual($fisio)
        ->and(DB::table('fisio_patients')->where('business_id', $this->b98)->whereNotIn('id', DB::table('np_pacientes')->select('id'))->count())->toBe(0);

    $migracao->up();
    expect($contar('np_pacientes'))->toBe($nucleo)->and($contar('fisio_patients'))->toBe($fisio);
});

it('UC-NP2-04: clínica sem ficha de fisioterapia tem paciente pelo núcleo', function () {
    $contato = F::contato($this->b98, (int) $this->u98->id, 'Paciente Sem Fisio');
    $paciente = Paciente::garantir($this->b98, $contato);
    $this->actingAs($this->u98); // o escopo de empresa só filtra com sessão autenticada (ScopeByBusiness)
    session(['user.business_id' => $this->b98]);

    $linha = app(PacientesDaLinha::class);
    expect(Patient::withoutGlobalScopes()->find($paciente->id))->toBeNull()
        ->and($linha->existe((int) $paciente->id))->toBeTrue()
        ->and($linha->contato((int) $paciente->id))->toBe($contato)
        ->and($linha->nome((int) $paciente->id))->toStartWith('Paciente Sem Fisio')
        ->and($linha->ficha((int) $paciente->id)['alertas'])->toBe([]);
});

it('UC-NP2-05: Tier 0 — a empresa 98 não vê paciente da 99, nem pelo núcleo nem pela porta do LinhaCuidado', function () {
    $p98 = F::paciente($this->b98, (int) $this->u98->id);
    $p99 = F::paciente($this->b99, (int) $this->u99->id);
    $this->actingAs($this->u98); // o escopo de empresa só filtra com sessão autenticada (ScopeByBusiness)
    session(['user.business_id' => $this->b98]);
    $linha = app(PacientesDaLinha::class);

    expect(Paciente::query()->find($p99->id))->toBeNull()
        ->and(Paciente::query()->find($p98->id))->not->toBeNull()
        ->and($linha->existe((int) $p99->id))->toBeFalse()
        ->and($linha->contato((int) $p99->id))->toBeNull()
        ->and($linha->nomes([(int) $p99->id]))->toBe([])
        ->and($linha->ficha((int) $p99->id))->toBeNull()
        ->and(collect($linha->buscar(''))->pluck('id')->all())->not->toContain((int) $p99->id);
});
