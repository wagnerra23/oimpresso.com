<?php

declare(strict_types=1);
// @covers-us US-MED-001
// @covers-us US-MED-005
// Cobre UC-MEDP-02 e UC-MEDP-05 no banco (resources/js/Pages/Medicina/Prontuario.casos.md).

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Medicina\Entities\Acesso;
use Modules\Medicina\Entities\Alergia;
use Modules\Medicina\Entities\Escore;
use Modules\Medicina\Entities\Medicamento;
use Modules\Medicina\Entities\Medico;
use Modules\Medicina\Entities\Registro;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato da CAMADA DE DADOS do Medicina (US-MED-001/005 · ADR 0461 D4/D5): toda tabela med_*
 * com business_id e FK, plano e paciente SEM FK para tabela de outro módulo, escopo dos models
 * entre os tenants 98 e 99 (ADR 0358), prontuário, escores e log só-inclusão e alergia/medicamento
 * que não se apagam (CFM 1.821/2007).
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + trigger MySQL (LC-13). A lane é verticais-pest (MySQL).
 */
const MED_TABELAS = ['med_medicos', 'med_registros', 'med_alergias', 'med_medicamentos', 'med_escores', 'med_acessos', 'med_documentos'];

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS + trigger (ADR 0358).');
    }
    foreach (MED_TABELAS as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — migrations do Modules/Medicina não rodaram.");
        }
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes(['medicina.access'], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes(['medicina.access'], $this->seededSupportClientTenant());
});

function medEsqComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Médico + consulta + adendo + alergia + medicamento + escore + log, no business dado. */
function medEsqSemear(int $biz, int $userId): array
{
    $pac = 900000 + $biz;
    // SUPERADMIN: fixture grava em duas empresas; o escopo é provado nos asserts.
    $medico = Medico::withoutGlobalScopes()->create([
        'business_id' => $biz, 'user_id' => $userId, 'crm_numero' => (string) random_int(10000, 99999), 'crm_uf' => 'SC', 'especialidade' => 'reumatologia',
    ]);
    $base = ['business_id' => $biz, 'plano_id' => 800000 + $biz, 'paciente_id' => $pac, 'medico_id' => $medico->id, 'user_id' => $userId, 'guardar_ate' => now()->addYears(20)->toDateString()];
    // SUPERADMIN: idem.
    $consulta = Registro::withoutGlobalScopes()->create($base + ['tipo' => 'consulta', 'avaliacao' => 'Avaliação Fixture', 'cid_principal' => 'M79.7']);
    // SUPERADMIN: idem.
    $adendo = Registro::withoutGlobalScopes()->create($base + ['tipo' => 'adendo', 'registro_pai_id' => $consulta->id, 'adendo' => 'Adendo Fixture']);
    // SUPERADMIN: idem.
    $alergia = Alergia::withoutGlobalScopes()->create(['business_id' => $biz, 'paciente_id' => $pac, 'substancia' => 'Dipirona', 'gravidade' => 'moderada', 'medico_id' => $medico->id]);
    // SUPERADMIN: idem.
    $medicamento = Medicamento::withoutGlobalScopes()->create(['business_id' => $biz, 'paciente_id' => $pac, 'nome' => 'Medicamento Fixture', 'medico_id' => $medico->id]);
    // SUPERADMIN: idem.
    $escore = Escore::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => 800000 + $biz, 'paciente_id' => $pac, 'instrumento' => 'gad7', 'respostas' => [0, 0, 0, 0, 0, 0, 0],
        'escore' => 0, 'maximo' => 21, 'aplicado_em' => now()->toDateString(), 'medico_id' => $medico->id, 'user_id' => $userId,
    ]);
    // SUPERADMIN: idem.
    $log = Acesso::withoutGlobalScopes()->create(['business_id' => $biz, 'paciente_id' => $pac, 'user_id' => $userId, 'acao' => 'prontuario_visto']);

    return compact('medico', 'consulta', 'adendo', 'alergia', 'medicamento', 'escore', 'log');
}

it('US-MED-001 · toda tabela med_* tem business_id com FK; plano e paciente sem FK para outro módulo', function () {
    $fks = collect(DB::select(
        "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS r FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'med\\_%' AND REFERENCED_TABLE_NAME IS NOT NULL"
    ));
    foreach (MED_TABELAS as $t) {
        expect(Schema::hasColumn($t, 'business_id'))->toBeTrue("{$t} sem business_id");
        expect($fks->contains(fn ($f) => $f->t === $t && $f->c === 'business_id' && $f->r === 'business'))->toBeTrue("{$t}.business_id sem FK");
    }
    // Plano (LinhaCuidado) e paciente comum: lidos só pelo Model do dono (ADR 0461 D5).
    expect($fks->contains(fn ($f) => in_array($f->c, ['plano_id', 'paciente_id'], true)))->toBeFalse();
});

it('US-MED-001 · os models só enxergam a empresa da sessão (98 × 99)', function () {
    $s98 = medEsqSemear($this->b98, (int) $this->u98->id);
    $s99 = medEsqSemear($this->b99, (int) $this->u99->id);

    medEsqComo($this, $this->u98);
    foreach ([Medico::class, Registro::class, Alergia::class, Medicamento::class, Escore::class, Acesso::class] as $model) {
        $ids = $model::query()->pluck('business_id')->map('intval')->unique()->values()->all();
        expect($ids)->toBe([$this->b98], "{$model} vazou outra empresa");
    }
    expect(Registro::query()->find($s99['consulta']->id))->toBeNull()
        ->and(Registro::query()->find($s98['consulta']->id))->not->toBeNull();
});

it('UC-MEDP-02 · registro, escore e log só aceitam inclusão (model e banco); a correção é o adendo', function () {
    $s = medEsqSemear($this->b98, (int) $this->u98->id);
    medEsqComo($this, $this->u98);
    // Campo fillable de cada model: update com campo fora do $fillable nem chega ao evento `updating`.
    $campos = ['consulta' => ['med_registros', ['avaliacao' => 'Alterada']], 'escore' => ['med_escores', ['escore' => 21]], 'log' => ['med_acessos', ['acao' => 'registro_criado']]];
    foreach ($campos as $chave => [$tabela, $mudanca]) {
        expect(fn () => $s[$chave]->update($mudanca))->toThrow(LogicException::class);
        expect(fn () => $s[$chave]->delete())->toThrow(LogicException::class);
        expect(fn () => DB::table($tabela)->where('id', $s[$chave]->id)->update(['created_at' => now()->subDay()]))->toThrow(QueryException::class);
        expect(fn () => DB::table($tabela)->where('id', $s[$chave]->id)->delete())->toThrow(QueryException::class);
    }
    expect($s['adendo']->pai->id)->toBe($s['consulta']->id)
        ->and($s['consulta']->guardar_ate->year)->toBe(now()->addYears(20)->year);
    expect(fn () => Acesso::query()->create(['business_id' => $this->b98, 'acao' => 'apagar_prontuario']))->toThrow(InvalidArgumentException::class);
});

it('UC-MEDP-05 · alergia e medicamento não se apagam (model e banco); mudam de situação', function () {
    $s = medEsqSemear($this->b98, (int) $this->u98->id);
    medEsqComo($this, $this->u98);
    expect(fn () => $s['alergia']->delete())->toThrow(LogicException::class);
    expect(fn () => $s['medicamento']->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('med_alergias')->where('id', $s['alergia']->id)->delete())->toThrow(QueryException::class);
    expect(fn () => DB::table('med_medicamentos')->where('id', $s['medicamento']->id)->delete())->toThrow(QueryException::class);
    $s['alergia']->update(['situacao' => 'inativa', 'inativada_em' => now()->toDateString()]);
    expect($s['alergia']->fresh()->situacao)->toBe('inativa');
});
