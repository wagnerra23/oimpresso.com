<?php

declare(strict_types=1);
// @covers-us US-EF-001
// @covers-us US-EF-002
// @covers-us US-EF-003

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\EducacaoFisica\Entities\AjusteDose;
use Modules\EducacaoFisica\Entities\Passagem;
use Modules\EducacaoFisica\Entities\PlanoIndividual;
use Modules\EducacaoFisica\Services\MotorDose;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato da CAMADA DE DADOS do EducacaoFisica (US-EF-001/002/003 · ADR 0461 D4/D5 · Res. CONFEF 542/2024):
 * passagem, plano assinado e ajuste de dose com business_id e FK, sem FK para tabela de outro módulo,
 * escopo dos models entre os tenants 98 e 99 (ADR 0358), só inclusão (model e banco), conselho × modalidade
 * e o motor de dose contra valores conhecidos.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + trigger MySQL. A lane é verticais-pest (MySQL). O motor é puro e roda sempre.
 */
const EF_TABELAS = ['ef_passagens', 'ef_planos_individuais', 'ef_ajustes_dose'];

function efEsqPrecisaMysql($t): void
{
    if (DB::connection()->getDriverName() === 'sqlite') {
        $t->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS + trigger (ADR 0358).');
    }
    foreach (EF_TABELAS as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $t->markTestSkipped("Tabela {$tabela} ausente — migrations do Modules/EducacaoFisica não rodaram.");
        }
    }
    $t->b98 = (int) $t->seededTenant()->id;
    $t->b99 = (int) $t->seededSupportClientTenant()->id;
    $t->u98 = $t->usuarioComPermissoes(['educacaofisica.access'], $t->seededTenant());
    $t->u99 = $t->usuarioComPermissoes(['educacaofisica.access'], $t->seededSupportClientTenant());
}

function efEsqComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Passagem, plano e ajuste no business dado. */
function efEsqSemear(int $biz, int $userId, string $modalidade = 'caminhada', string $conselho = 'CREF'): array
{
    // SUPERADMIN: fixture grava em duas empresas; o escopo é provado nos asserts.
    $passagem = Passagem::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => 800000 + $biz, 'paciente_id' => 900000 + $biz, 'resumo_alta' => 'Alta da fisio Fixture',
        'restricoes' => ['sem impacto'], 'encaminhamento_path' => 'x/enc.pdf', 'encaminhamento_nome' => 'enc.pdf',
        'encaminhamento_mime' => 'application/pdf', 'encaminhamento_sha256' => str_repeat('a', 64), 'recebido_por' => $userId,
    ]);
    // SUPERADMIN: idem.
    $plano = PlanoIndividual::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => 800000 + $biz, 'paciente_id' => 900000 + $biz, 'passagem_id' => $passagem->id,
        'modalidade' => $modalidade, 'objetivo' => 'Caminhar 30 minutos', 'frequencia_semanal' => 3, 'volume_min' => 20, 'nivel' => 1,
        'borg_alvo_min' => 3, 'borg_alvo_max' => 5, 'dor_base' => 4, 'a_distancia' => false, 'termo_versao' => 'v1', 'termo_canal' => 'presencial',
        'termo_aceito_em' => now(), 'assinado_por' => $userId, 'conselho' => $conselho, 'registro' => '012345-G', 'uf' => 'SC',
        'assinatura_sha256' => str_repeat('b', 64), 'assinado_em' => now(),
    ]);
    // SUPERADMIN: idem.
    $ajuste = AjusteDose::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => 800000 + $biz, 'paciente_id' => 900000 + $biz, 'plano_individual_id' => $plano->id,
        'dor_base' => 4, 'dor_24h' => 5, 'borg' => 4, 'regra' => 'subir_volume', 'versao' => MotorDose::VERSAO, 'volume_de' => 20,
        'volume_para' => 22, 'nivel_de' => 1, 'nivel_para' => 2, 'decisao' => 'aprovada', 'autor_id' => $userId,
        'conselho' => $conselho, 'registro' => '012345-G', 'uf' => 'SC',
    ]);

    return compact('passagem', 'plano', 'ajuste');
}

it('US-EF-001 · toda tabela ef_* tem business_id com FK; plano e paciente sem FK para outro módulo', function () {
    efEsqPrecisaMysql($this);
    $fks = collect(DB::select(
        "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS r FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'ef\\_%' AND REFERENCED_TABLE_NAME IS NOT NULL"
    ));
    foreach (EF_TABELAS as $t) {
        expect(Schema::hasColumn($t, 'business_id'))->toBeTrue("{$t} sem business_id");
        expect($fks->contains(fn ($f) => $f->t === $t && $f->c === 'business_id' && $f->r === 'business'))->toBeTrue("{$t}.business_id sem FK");
        // Plano (LinhaCuidado) e paciente (NucleoPaciente) lidos pelo Model do dono (ADR 0461 D5).
        expect($fks->contains(fn ($f) => $f->t === $t && in_array($f->c, ['plano_id', 'paciente_id'], true)))->toBeFalse("{$t} com FK para outro módulo");
    }
});

it('US-EF-001 · os models só enxergam a empresa da sessão (98 × 99)', function () {
    efEsqPrecisaMysql($this);
    $s98 = efEsqSemear($this->b98, (int) $this->u98->id);
    $s99 = efEsqSemear($this->b99, (int) $this->u99->id);

    efEsqComo($this, $this->u98);
    foreach ([Passagem::class, PlanoIndividual::class, AjusteDose::class] as $model) {
        $ids = $model::query()->pluck('business_id')->map('intval')->unique()->values()->all();
        expect($ids)->toBe([$this->b98], "{$model} vazou outra empresa");
    }
    expect(PlanoIndividual::query()->find($s99['plano']->id))->toBeNull()
        ->and(PlanoIndividual::query()->find($s98['plano']->id))->not->toBeNull();
});

it('US-EF-002 · passagem, plano assinado e ajuste não se alteram nem se apagam (model e banco)', function () {
    efEsqPrecisaMysql($this);
    $s = efEsqSemear($this->b98, (int) $this->u98->id);
    efEsqComo($this, $this->u98);
    foreach (['passagem' => ['ef_passagens', 'resumo_alta'], 'plano' => ['ef_planos_individuais', 'objetivo'], 'ajuste' => ['ef_ajustes_dose', 'nota']] as $k => [$tabela, $col]) {
        expect(fn () => $s[$k]->update([$col => 'outro']))->toThrow(LogicException::class);
        expect(fn () => $s[$k]->delete())->toThrow(LogicException::class);
        expect(fn () => DB::table($tabela)->where('id', $s[$k]->id)->update([$col => 'outro']))->toThrow(QueryException::class);
        expect(fn () => DB::table($tabela)->where('id', $s[$k]->id)->delete())->toThrow(QueryException::class);
    }
});

it('US-EF-001 · conselho × modalidade: CREFITO só prescreve pilates; pilates aceita CREF e CREFITO', function () {
    efEsqPrecisaMysql($this);
    expect(PlanoIndividual::conselhosDa('pilates'))->toBe(['CREF', 'CREFITO'])
        ->and(PlanoIndividual::conselhosDa('caminhada'))->toBe(['CREF']);
    expect(fn () => efEsqSemear($this->b98, (int) $this->u98->id, 'caminhada', 'CREFITO'))->toThrow(InvalidArgumentException::class);
    expect(fn () => efEsqSemear($this->b98, (int) $this->u98->id, 'yoga_quente', 'CREF'))->toThrow(InvalidArgumentException::class);
    expect(efEsqSemear($this->b98, (int) $this->u98->id, 'pilates', 'CREFITO')['plano']->conselho)->toBe('CREFITO');
});

it('US-EF-003 · motor de dose contra valores conhecidos (regra explícita, sem IA)', function () {
    $m = new MotorDose();
    // dor 24 h ≤ base + 2 e Borg no alvo → +10% de volume e um nível acima.
    $s = $m->sugerir(dorBase: 4, dor24h: 6, borg: 4, borgMin: 3, borgMax: 5, volume: 20, nivel: 1);
    expect($s['regra'])->toBe('subir_volume')->and($s['volume_para'])->toBe(22)->and($s['nivel_para'])->toBe(2)->and($s['versao'])->toBe('dose-ef-v1');
    // Volume pequeno sobe pelo menos 1 minuto.
    expect($m->sugerir(4, 4, 4, 3, 5, 5, 1)['volume_para'])->toBe(6);
    // Teto da faixa.
    expect($m->sugerir(4, 4, 4, 3, 5, 175, 9)['volume_para'])->toBe(180);
    // Piorou (dor 24 h > base + 2) → volta um nível e os 10%, mesmo com Borg no alvo.
    $v = $m->sugerir(4, 7, 4, 3, 5, 22, 2);
    expect($v['regra'])->toBe('voltar_nivel')->and($v['volume_para'])->toBe(20)->and($v['nivel_para'])->toBe(1);
    // Já no nível 1, não desce abaixo de 1; volume não desce abaixo do mínimo.
    expect($m->sugerir(4, 9, 4, 3, 5, 5, 1))->toMatchArray(['regra' => 'voltar_nivel', 'nivel_para' => 1, 'volume_para' => 5]);
    // Dor aceitável e Borg fora do alvo (acima ou abaixo) → manter.
    expect($m->sugerir(4, 5, 7, 3, 5, 20, 3))->toMatchArray(['regra' => 'manter', 'volume_para' => 20, 'nivel_para' => 3]);
    expect($m->sugerir(4, 5, 1, 3, 5, 20, 3)['regra'])->toBe('manter');
    // Limite exato: dor = base + 2 ainda é aceitável; base + 3 já piorou.
    expect($m->sugerir(4, 6, 3, 3, 5, 20, 1)['regra'])->toBe('subir_volume')
        ->and($m->sugerir(4, 7, 3, 3, 5, 20, 1)['regra'])->toBe('voltar_nivel');
});
