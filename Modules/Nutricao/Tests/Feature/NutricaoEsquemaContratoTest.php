<?php

declare(strict_types=1);
// @covers-us US-NUT-001
// @covers-us US-NUT-002

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Nutricao\Entities\Antropometria;
use Modules\Nutricao\Entities\Registro;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato da CAMADA DE DADOS do Nutricao (US-NUT-001/002 · ADR 0461 D4/D5 · Res. CFN 594/2017):
 * prontuário e antropometria com business_id e FK, sem FK para tabela de outro módulo, escopo dos
 * models entre os tenants 98 e 99 (ADR 0358), registro sem exclusão (model e banco) e IMC calculado.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + trigger MySQL. A lane é verticais-pest (MySQL).
 */
const NUT_TABELAS = ['nut_registros', 'nut_antropometrias'];

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS + trigger (ADR 0358).');
    }
    foreach (NUT_TABELAS as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — migrations do Modules/Nutricao não rodaram.");
        }
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes(['nutricao.access'], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes(['nutricao.access'], $this->seededSupportClientTenant());
});

function nutEsqComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Um registro e uma medida no business dado. */
function nutEsqSemear(int $biz, int $userId): array
{
    // SUPERADMIN: fixture grava em duas empresas; o escopo é provado nos asserts.
    $registro = Registro::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => 800000 + $biz, 'paciente_id' => 900000 + $biz, 'tipo' => 'anamnese',
        'texto' => 'Anamnese Fixture', 'autor_id' => $userId, 'crn_registro' => '12345', 'crn_uf' => 'SC',
    ]);
    // SUPERADMIN: idem.
    $medida = Antropometria::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => 800000 + $biz, 'paciente_id' => 900000 + $biz, 'medido_em' => now()->toDateString(),
        'peso_kg' => 70, 'altura_cm' => 175, 'cintura_cm' => 82, 'autor_id' => $userId,
    ]);

    return compact('registro', 'medida');
}

it('US-NUT-001 · toda tabela nut_* tem business_id com FK; plano e paciente sem FK para outro módulo', function () {
    $fks = collect(DB::select(
        "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS r FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'nut\\_%' AND REFERENCED_TABLE_NAME IS NOT NULL"
    ));
    foreach (NUT_TABELAS as $t) {
        expect(Schema::hasColumn($t, 'business_id'))->toBeTrue("{$t} sem business_id");
        expect($fks->contains(fn ($f) => $f->t === $t && $f->c === 'business_id' && $f->r === 'business'))->toBeTrue("{$t}.business_id sem FK");
        // Plano (LinhaCuidado) e paciente (NucleoPaciente) lidos pelo Model do dono (ADR 0461 D5).
        expect($fks->contains(fn ($f) => $f->t === $t && in_array($f->c, ['plano_id', 'paciente_id'], true)))->toBeFalse("{$t} com FK para outro módulo");
    }
});

it('US-NUT-001 · os models só enxergam a empresa da sessão (98 × 99)', function () {
    $s98 = nutEsqSemear($this->b98, (int) $this->u98->id);
    $s99 = nutEsqSemear($this->b99, (int) $this->u99->id);

    nutEsqComo($this, $this->u98);
    foreach ([Registro::class, Antropometria::class] as $model) {
        $ids = $model::query()->pluck('business_id')->map('intval')->unique()->values()->all();
        expect($ids)->toBe([$this->b98], "{$model} vazou outra empresa");
    }
    expect(Registro::query()->find($s99['registro']->id))->toBeNull()
        ->and(Registro::query()->find($s98['registro']->id))->not->toBeNull();
});

it('US-NUT-001 · o prontuário não se altera nem se apaga (model e banco)', function () {
    $s = nutEsqSemear($this->b98, (int) $this->u98->id);
    nutEsqComo($this, $this->u98);
    expect(fn () => $s['registro']->update(['texto' => 'outro']))->toThrow(LogicException::class);
    expect(fn () => $s['registro']->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('nut_registros')->where('id', $s['registro']->id)->update(['texto' => 'outro']))->toThrow(QueryException::class);
    expect(fn () => DB::table('nut_registros')->where('id', $s['registro']->id)->delete())->toThrow(QueryException::class);
    expect(fn () => Registro::query()->create([
        'business_id' => $this->b98, 'plano_id' => 1, 'paciente_id' => 1, 'tipo' => 'receita_pronta', 'texto' => 'x',
        'autor_id' => $this->u98->id, 'crn_registro' => '1', 'crn_uf' => 'SC',
    ]))->toThrow(InvalidArgumentException::class);
});

it('US-NUT-002 · a medida não se altera nem se apaga (model e banco)', function () {
    $s = nutEsqSemear($this->b98, (int) $this->u98->id);
    nutEsqComo($this, $this->u98);
    expect(fn () => $s['medida']->update(['peso_kg' => 71]))->toThrow(LogicException::class);
    expect(fn () => $s['medida']->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('nut_antropometrias')->where('id', $s['medida']->id)->update(['peso_kg' => 71]))->toThrow(QueryException::class);
    expect(fn () => DB::table('nut_antropometrias')->where('id', $s['medida']->id)->delete())->toThrow(QueryException::class);
});

it('US-NUT-002 · IMC calculado contra valores conhecidos e faixa da OMS', function () {
    expect(Antropometria::calcularImc(70, 175))->toBe(22.9)
        ->and(Antropometria::calcularImc(90, 170))->toBe(31.1)
        ->and(Antropometria::calcularImc(50, 170))->toBe(17.3)
        ->and(Antropometria::faixaImc(17.3))->toBe('baixo_peso')
        ->and(Antropometria::faixaImc(22.9))->toBe('eutrofia')
        ->and(Antropometria::faixaImc(27.0))->toBe('sobrepeso')
        ->and(Antropometria::faixaImc(31.1))->toBe('obesidade');
});