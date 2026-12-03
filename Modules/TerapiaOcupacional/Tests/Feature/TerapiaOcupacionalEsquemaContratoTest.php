<?php

declare(strict_types=1);
// @covers-us US-TO-001
// @covers-us US-TO-002
// @covers-us US-TO-004
// @covers-us US-TO-005

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\TerapiaOcupacional\Entities\Aplicacao;
use Modules\TerapiaOcupacional\Entities\Registro;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato da CAMADA DE DADOS do TerapiaOcupacional (US-TO-001/002 · ADR 0461 D4/D5 · Res. COFFITO 415/2012):
 * prontuário e aplicações com business_id e FK, sem FK para tabela de outro módulo, escopo dos models entre
 * os tenants 98 e 99 (ADR 0358), registro e aplicação sem exclusão (model e banco), registro assinado com o
 * CREFITO e guarda de 5 anos datada.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + trigger MySQL. A lane é verticais-pest (MySQL).
 */
const TO_TABELAS = ['to_registros', 'to_aplicacoes', 'to_termos', 'to_termo_eventos', 'to_pacing_cotas', 'to_pacing_registros', 'to_pacing_alertas'];

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS + trigger (ADR 0358).');
    }
    foreach (TO_TABELAS as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — migrations do Modules/TerapiaOcupacional não rodaram.");
        }
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes(['terapiaocupacional.access'], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes(['terapiaocupacional.access'], $this->seededSupportClientTenant());
});

function toEsqComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Um registro e uma aplicação no business dado. */
function toEsqSemear(int $biz, int $userId): array
{
    // SUPERADMIN: fixture grava em duas empresas; o escopo é provado nos asserts.
    $registro = Registro::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => 800000 + $biz, 'paciente_id' => 900000 + $biz, 'tipo' => 'perfil_ocupacional',
        'texto' => 'Perfil Fixture', 'autor_id' => $userId, 'crefito_registro' => '12345-TO', 'crefito_uf' => 'SC',
    ]);
    // SUPERADMIN: idem.
    $aplicacao = Aplicacao::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => 800000 + $biz, 'paciente_id' => 900000 + $biz, 'instrumento' => 'lawton',
        'aplicado_em' => now()->toDateString(), 'respostas' => ['telefone' => 1], 'escore' => 1, 'escore_minimo' => 0,
        'escore_maximo' => 8, 'percentual' => 12.5, 'detalhe' => [], 'autor_id' => $userId, 'crefito_registro' => '12345-TO', 'crefito_uf' => 'SC',
    ]);

    return compact('registro', 'aplicacao');
}

it('US-TO-001 · toda tabela to_* tem business_id com FK; plano e paciente sem FK para outro módulo', function () {
    $fks = collect(DB::select(
        "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS r FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'to\\_%' AND REFERENCED_TABLE_NAME IS NOT NULL"
    ));
    foreach (TO_TABELAS as $t) {
        expect(Schema::hasColumn($t, 'business_id'))->toBeTrue("{$t} sem business_id");
        expect($fks->contains(fn ($f) => $f->t === $t && $f->c === 'business_id' && $f->r === 'business'))->toBeTrue("{$t}.business_id sem FK");
        // Plano (LinhaCuidado) e paciente (NucleoPaciente) lidos pelo Model do dono (ADR 0461 D5).
        expect($fks->contains(fn ($f) => $f->t === $t && in_array($f->c, ['plano_id', 'paciente_id'], true)))->toBeFalse("{$t} com FK para outro módulo");
    }
});

it('US-TO-001 · os models só enxergam a empresa da sessão (98 × 99)', function () {
    $s98 = toEsqSemear($this->b98, (int) $this->u98->id);
    $s99 = toEsqSemear($this->b99, (int) $this->u99->id);

    toEsqComo($this, $this->u98);
    foreach ([Registro::class, Aplicacao::class] as $model) {
        $ids = $model::query()->pluck('business_id')->map('intval')->unique()->values()->all();
        expect($ids)->toBe([$this->b98], "{$model} vazou outra empresa");
    }
    expect(Registro::query()->find($s99['registro']->id))->toBeNull()
        ->and(Aplicacao::query()->find($s99['aplicacao']->id))->toBeNull()
        ->and(Registro::query()->find($s98['registro']->id))->not->toBeNull();
});

it('US-TO-001 · registro assinado com o CREFITO, guarda de 5 anos e assinatura que denuncia adulteração', function () {
    $s = toEsqSemear($this->b98, (int) $this->u98->id);
    toEsqComo($this, $this->u98);
    $r = Registro::query()->findOrFail($s['registro']->id);
    expect(strlen($r->assinatura_hash))->toBe(64)
        ->and($r->assinaturaConfere())->toBeTrue()
        ->and($r->guardar_ate->toDateString())->toBe($r->created_at->copy()->addYears(5)->toDateString());

    // O mesmo registro com o texto trocado na memória não confere mais com a assinatura gravada.
    $r->texto = 'Texto adulterado';
    expect($r->assinaturaConfere())->toBeFalse();

    // Sem CREFITO do autor não se assina.
    expect(fn () => Registro::query()->create([
        'business_id' => $this->b98, 'plano_id' => 1, 'paciente_id' => 1, 'tipo' => 'evolucao', 'texto' => 'x',
        'autor_id' => $this->u98->id, 'crefito_registro' => '', 'crefito_uf' => 'SC',
    ]))->toThrow(InvalidArgumentException::class);
});

it('US-TO-001 · o prontuário não se altera nem se apaga (model e banco)', function () {
    $s = toEsqSemear($this->b98, (int) $this->u98->id);
    toEsqComo($this, $this->u98);
    expect(fn () => $s['registro']->update(['texto' => 'outro']))->toThrow(LogicException::class);
    expect(fn () => $s['registro']->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('to_registros')->where('id', $s['registro']->id)->update(['texto' => 'outro']))->toThrow(QueryException::class);
    expect(fn () => DB::table('to_registros')->where('id', $s['registro']->id)->delete())->toThrow(QueryException::class);
    expect(fn () => Registro::query()->create([
        'business_id' => $this->b98, 'plano_id' => 1, 'paciente_id' => 1, 'tipo' => 'receita', 'texto' => 'x',
        'autor_id' => $this->u98->id, 'crefito_registro' => '1', 'crefito_uf' => 'SC',
    ]))->toThrow(InvalidArgumentException::class);
});

it('US-TO-002 · a aplicação não se altera nem se apaga (model e banco) e só aceita instrumento do catálogo', function () {
    $s = toEsqSemear($this->b98, (int) $this->u98->id);
    toEsqComo($this, $this->u98);
    expect(fn () => $s['aplicacao']->update(['escore' => 8]))->toThrow(LogicException::class);
    expect(fn () => $s['aplicacao']->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('to_aplicacoes')->where('id', $s['aplicacao']->id)->update(['escore' => 8]))->toThrow(QueryException::class);
    expect(fn () => DB::table('to_aplicacoes')->where('id', $s['aplicacao']->id)->delete())->toThrow(QueryException::class);
    expect(fn () => Aplicacao::query()->create([
        'business_id' => $this->b98, 'plano_id' => 1, 'paciente_id' => 1, 'instrumento' => 'mif', 'aplicado_em' => now()->toDateString(),
        'respostas' => [], 'escore' => 0, 'escore_minimo' => 0, 'escore_maximo' => 0, 'percentual' => 0, 'detalhe' => [],
        'autor_id' => $this->u98->id, 'crefito_registro' => '1', 'crefito_uf' => 'SC',
    ]))->toThrow(InvalidArgumentException::class);
});