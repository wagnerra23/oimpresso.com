<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-001
// @covers-us US-JURIDICO-002
// @covers-us US-JURIDICO-005
// @covers-us US-JURIDICO-007

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Cnis;
use Modules\Juridico\Entities\Documento;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato da CAMADA DE DADOS do Juridico (US-JURIDICO-001/002 · ADR 0461 D5 · ADR 0093 · LGPD art. 37):
 * toda tabela jr_* com business_id e FK, sem FK para tabela de outro módulo; escopo dos models entre os tenants
 * 98 e 99 (ADR 0358); autorização que só muda para ser revogada e nunca se apaga; CNIS, documentos, assinaturas
 * e registro de acesso só-inclusão (model e banco); prazo que só muda o cumprimento.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + trigger MySQL. A lane é verticais-pest (MySQL).
 */
const JR_TABELAS = ['jr_advogados', 'jr_autorizacoes', 'jr_casos', 'jr_cnis', 'jr_documentos', 'jr_assinaturas', 'jr_prazos', 'jr_acessos', 'jr_pedidos_aviso', 'jr_avisos_prazo'];

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS + trigger (ADR 0358).');
    }
    foreach (JR_TABELAS as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — migrations do Modules/Juridico não rodaram.");
        }
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes(['juridico.access'], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes(['juridico.access'], $this->seededSupportClientTenant());
});

/** Advogado, autorização, caso, leitura do CNIS, documento, prazo e acesso no business dado. */
function jrEsqSemear(int $biz, $user): array
{
    $advogado = J::advogado($user, '9'.$biz);
    // SUPERADMIN: fixture grava em duas empresas; o escopo é provado nos asserts.
    $autorizacao = Autorizacao::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => 800000 + $biz, 'paciente_id' => 900000 + $biz, 'advogado_id' => $advogado->id,
        'escopo' => ['cnis'], 'finalidade' => 'Fixture', 'meio' => 'termo_assinado', 'concedida_em' => now(), 'registrada_por' => $user->id,
    ]);
    // SUPERADMIN: idem.
    $caso = Caso::withoutGlobalScopes()->create([
        'business_id' => $biz, 'autorizacao_id' => $autorizacao->id, 'advogado_id' => $advogado->id,
        'plano_id' => 800000 + $biz, 'paciente_id' => 900000 + $biz, 'tipo' => 'bpc', 'situacao' => 'novo',
    ]);
    // SUPERADMIN: idem.
    $cnis = Cnis::withoutGlobalScopes()->create([
        'business_id' => $biz, 'caso_id' => $caso->id, 'texto_hash' => str_repeat('a', 64), 'vinculos' => [], 'resumo' => ['dias' => 0], 'importado_por' => $user->id,
    ]);
    // SUPERADMIN: idem.
    $documento = Documento::withoutGlobalScopes()->create([
        'business_id' => $biz, 'caso_id' => $caso->id, 'modelo' => 'procuracao', 'versao_modelo' => '1.0', 'campos' => [], 'texto' => 'Texto fixture', 'autor_id' => $user->id,
    ]);
    // SUPERADMIN: idem.
    $prazo = Prazo::withoutGlobalScopes()->create([
        'business_id' => $biz, 'caso_id' => $caso->id, 'tipo' => 'administrativo', 'descricao' => 'Recurso fixture', 'inicio' => '2026-12-02',
        'dias' => 30, 'contagem' => 'corridos', 'vence_em' => '2027-01-04', 'created_by' => $user->id,
    ]);
    // SUPERADMIN: idem.
    $acesso = Acesso::withoutGlobalScopes()->create([
        'business_id' => $biz, 'autorizacao_id' => $autorizacao->id, 'caso_id' => $caso->id, 'user_id' => $user->id, 'acao' => 'caso_visto',
    ]);

    return compact('advogado', 'autorizacao', 'caso', 'cnis', 'documento', 'prazo', 'acesso');
}

it('US-JURIDICO-001 · toda tabela jr_* tem business_id com FK; plano e paciente sem FK para outro módulo', function () {
    $fks = collect(DB::select(
        "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS r FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'jr\\_%' AND REFERENCED_TABLE_NAME IS NOT NULL"
    ));
    foreach (JR_TABELAS as $t) {
        expect(Schema::hasColumn($t, 'business_id'))->toBeTrue("{$t} sem business_id");
        expect($fks->contains(fn ($f) => $f->t === $t && $f->c === 'business_id' && $f->r === 'business'))->toBeTrue("{$t}.business_id sem FK");
        expect($fks->contains(fn ($f) => $f->t === $t && in_array($f->c, ['plano_id', 'paciente_id'], true)))->toBeFalse("{$t} com FK para outro módulo");
    }
});

it('US-JURIDICO-001 · os models só enxergam a empresa da sessão (98 × 99)', function () {
    $s98 = jrEsqSemear($this->b98, $this->u98);
    $s99 = jrEsqSemear($this->b99, $this->u99);

    J::como($this, $this->u98);
    foreach ([Advogado::class, Autorizacao::class, Caso::class, Cnis::class, Documento::class, Prazo::class, Acesso::class] as $model) {
        $ids = $model::query()->pluck('business_id')->map('intval')->unique()->values()->all();
        expect($ids)->toBe([$this->b98], "{$model} vazou outra empresa");
    }
    expect(Caso::query()->find($s99['caso']->id))->toBeNull()
        ->and(Autorizacao::query()->find($s99['autorizacao']->id))->toBeNull()
        ->and(Caso::query()->find($s98['caso']->id))->not->toBeNull();
});

it('US-JURIDICO-002 · a autorização só muda para ser revogada, uma vez, e nunca se apaga (model e banco)', function () {
    $s = jrEsqSemear($this->b98, $this->u98);
    J::como($this, $this->u98);
    $a = Autorizacao::query()->findOrFail($s['autorizacao']->id);

    expect(fn () => $a->update(['escopo' => ['cnis', 'dossie']]))->toThrow(LogicException::class);
    expect(fn () => $a->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('jr_autorizacoes')->where('id', $a->id)->update(['advogado_id' => $a->advogado_id + 1]))->toThrow(QueryException::class);
    expect(fn () => DB::table('jr_autorizacoes')->where('id', $a->id)->delete())->toThrow(QueryException::class);

    // O update recusado acima deixou o escopo sujo na instância: revoga-se a partir do registro do banco.
    $a = $a->fresh();
    $a->forceFill(['revogada_em' => now(), 'revogada_por' => $this->u98->id])->save();
    expect($a->fresh()->ativa())->toBeFalse();
    // Revogada, não muda mais nada (nem "desrevogar").
    expect(fn () => $a->fresh()->forceFill(['revogada_em' => null])->save())->toThrow(LogicException::class);
    expect(fn () => DB::table('jr_autorizacoes')->where('id', $a->id)->update(['revogada_em' => null]))->toThrow(QueryException::class);

    // Escopo fora da lista e meio desconhecido são recusados.
    expect(fn () => Autorizacao::query()->create([
        'business_id' => $this->b98, 'plano_id' => 1, 'paciente_id' => 1, 'advogado_id' => $s['advogado']->id, 'escopo' => ['prontuario_medico'],
        'finalidade' => 'x', 'meio' => 'termo_assinado', 'concedida_em' => now(), 'registrada_por' => $this->u98->id,
    ]))->toThrow(InvalidArgumentException::class);
    expect(fn () => Autorizacao::query()->create([
        'business_id' => $this->b98, 'plano_id' => 1, 'paciente_id' => 1, 'advogado_id' => $s['advogado']->id, 'escopo' => ['cnis'],
        'finalidade' => 'x', 'meio' => 'whatsapp', 'concedida_em' => now(), 'registrada_por' => $this->u98->id,
    ]))->toThrow(InvalidArgumentException::class);
});

it('US-JURIDICO-002 · CNIS, documento e registro de acesso não se alteram nem se apagam; o documento guarda o hash do texto', function () {
    $s = jrEsqSemear($this->b98, $this->u98);
    J::como($this, $this->u98);
    expect($s['documento']->texto_hash)->toBe(hash('sha256', 'Texto fixture'));
    foreach (['cnis' => ['jr_cnis', 'texto_hash', str_repeat('b', 64)], 'documento' => ['jr_documentos', 'texto', 'Outro texto'], 'acesso' => ['jr_acessos', 'acao', 'caso_alterado']] as $chave => [$tabela, $coluna, $valor]) {
        expect(fn () => $s[$chave]->delete())->toThrow(LogicException::class);
        expect(fn () => DB::table($tabela)->where('id', $s[$chave]->id)->update([$coluna => $valor]))->toThrow(QueryException::class);
        expect(fn () => $s[$chave]->update([$coluna => $valor]))->toThrow(LogicException::class);
        expect(fn () => DB::table($tabela)->where('id', $s[$chave]->id)->delete())->toThrow(QueryException::class);
    }
    expect(fn () => Acesso::query()->create(['business_id' => $this->b98, 'acao' => 'exportou_tudo']))->toThrow(InvalidArgumentException::class);
});

it('US-JURIDICO-005 · o prazo só muda para ser cumprido e não se apaga', function () {
    $s = jrEsqSemear($this->b98, $this->u98);
    J::como($this, $this->u98);
    $p = Prazo::query()->findOrFail($s['prazo']->id);
    expect(fn () => $p->update(['vence_em' => '2027-02-01']))->toThrow(LogicException::class);
    expect(fn () => $p->delete())->toThrow(LogicException::class);
    $p = $p->fresh();
    $p->forceFill(['cumprido_em' => now(), 'cumprido_por' => $this->u98->id])->save();
    expect($p->fresh()->cumprido_em)->not->toBeNull();
});
