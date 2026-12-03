<?php

declare(strict_types=1);
// @covers-us US-SS-001
// @covers-us US-SS-003

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ServicoSocial\Entities\Assinatura;
use Modules\ServicoSocial\Entities\Auditoria;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Entities\Perfil;
use Modules\ServicoSocial\Entities\Sigiloso;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Camada de dados do ServicoSocial (ADR 0461 · US-SS-001/003): toda tabela com business_id (ADR 0093),
 * auditoria, assinaturas e transferências só-inclusão no banco e na aplicação, sigiloso sem DELETE
 * e escopo de empresa nos Models (98 × 99 · ADR 0358). ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('ss_laudos')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/ServicoSocial (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([], $this->seededTenant());
});

it('toda tabela ss_* tem business_id', function () {
    foreach (['ss_perfis', 'ss_sigilosos', 'ss_transferencias', 'ss_documentos', 'ss_laudos', 'ss_laudo_secoes', 'ss_assinaturas', 'ss_auditoria'] as $t) {
        expect(Schema::hasColumn($t, 'business_id'))->toBeTrue("{$t} sem business_id");
    }
});

it('a auditoria só aceita inclusão — na aplicação e no banco', function () {
    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);
    $a = Auditoria::query()->create(['business_id' => $this->b98, 'user_id' => $this->u98->id, 'acao' => 'laudo_visto']);
    expect(fn () => $a->fill(['acao' => 'laudo_criado'])->save())->toThrow(LogicException::class);
    expect(fn () => $a->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('ss_auditoria')->where('id', $a->id)->update(['acao' => 'x']))->toThrow(QueryException::class);
    expect(fn () => DB::table('ss_auditoria')->where('id', $a->id)->delete())->toThrow(QueryException::class);
    expect(fn () => Auditoria::query()->create(['business_id' => $this->b98, 'acao' => 'inventada']))->toThrow(InvalidArgumentException::class);
});

it('assinatura não se altera nem se apaga no banco; sigiloso não se apaga', function () {
    $id = DB::table('ss_assinaturas')->insertGetId([
        'business_id' => $this->b98, 'alvo' => 'secao', 'alvo_id' => 1, 'user_id' => $this->u98->id, 'conselho' => 'CRM',
        'documento_hash' => str_repeat('a', 64), 'certificado_titular' => 'X', 'certificado_emissor' => 'AC', 'certificado_serial' => '1',
        'certificado_sha256' => str_repeat('b', 64), 'certificado_validade' => now()->addYear(), 'assinatura_cms' => 'MA==',
    ]);
    expect(fn () => DB::table('ss_assinaturas')->where('id', $id)->update(['conselho' => 'CRP']))->toThrow(QueryException::class);
    expect(fn () => DB::table('ss_assinaturas')->where('id', $id)->delete())->toThrow(QueryException::class);
    // SUPERADMIN: confere a linha recém-gravada.
    expect(Assinatura::withoutGlobalScopes()->findOrFail($id)->conselho)->toBe('CRM');

    $s = DB::table('ss_sigilosos')->insertGetId([
        'business_id' => $this->b98, 'plano_id' => 1, 'paciente_id' => 1, 'tipo' => 'anotacao', 'texto' => 'cifrado', 'autor_user_id' => $this->u98->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(fn () => DB::table('ss_sigilosos')->where('id', $s)->delete())->toThrow(QueryException::class);
});

it('os Models aplicam o escopo de empresa (98 não vê a 99)', function () {
    $u99 = $this->usuarioComPermissoes([], $this->seededSupportClientTenant());
    // SUPERADMIN: fixtures nas duas empresas.
    Perfil::withoutGlobalScopes()->create(['business_id' => $this->b99, 'user_id' => $u99->id, 'cress_numero' => '1', 'cress_regiao' => 'X', 'uf' => 'SC']);
    // SUPERADMIN: idem.
    $l99 = Laudo::withoutGlobalScopes()->create(['business_id' => $this->b99, 'fhir_id' => (string) Illuminate\Support\Str::uuid(), 'plano_id' => 1, 'paciente_id' => 1]);
    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);
    expect(Laudo::query()->whereKey($l99->id)->exists())->toBeFalse()
        ->and(Perfil::query()->where('user_id', $u99->id)->exists())->toBeFalse()
        ->and(Sigiloso::query()->where('business_id', $this->b99)->exists())->toBeFalse();
});
