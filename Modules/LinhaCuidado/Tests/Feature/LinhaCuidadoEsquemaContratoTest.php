<?php

declare(strict_types=1);
// @covers-us US-LC-001
// @covers-us US-LC-002

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\LinhaCuidado\Entities\Acesso;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Meta;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhasDeCuidado;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato da CAMADA DE DADOS do LinhaCuidado (US-LC-001 · ADR 0461 D2/D3): linha, plano (CarePlan),
 * equipe (CareTeam) e meta (Goal) com business_id e FK, escopo dos models entre os tenants 98 e 99
 * (ADR 0358), fibromialgia como 1ª linha, paciente e cuidador na equipe, log só-inclusão e nenhuma
 * tabela de prontuário de profissão no módulo.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + trigger MySQL (LC-13). A lane é verticais-pest (MySQL).
 */
const LC_TABELAS = ['lc_linhas', 'lc_planos', 'lc_membros', 'lc_metas', 'lc_acessos', 'lc_vinculos_profissionais', 'lc_registros_conselho', 'lc_assinaturas', 'lc_respostas', 'lc_consentimentos', 'lc_evolucoes', 'lc_mural', 'lc_trilha'];

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS + trigger (ADR 0358).');
    }
    foreach (LC_TABELAS as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — migrations do Modules/LinhaCuidado não rodaram.");
        }
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes(['linhacuidado.access'], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes(['linhacuidado.access'], $this->seededSupportClientTenant());
});

function lcEsqComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Linha + plano + paciente, cuidador e profissional na equipe + meta + log, no business dado. */
function lcEsqSemear(int $biz, int $userId): array
{
    // SUPERADMIN: fixture grava em duas empresas; o escopo é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $biz, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $biz, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => 900000 + $biz,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->toDateString(),
    ]);
    $base = ['business_id' => $biz, 'plano_id' => $plano->id, 'entrou_em' => now()->toDateString()];
    // SUPERADMIN: idem.
    $paciente = Membro::withoutGlobalScopes()->create($base + ['tipo' => 'paciente', 'papel' => 'paciente']);
    // SUPERADMIN: idem.
    $cuidador = Membro::withoutGlobalScopes()->create($base + ['tipo' => 'cuidador', 'papel' => 'cuidador', 'nome' => 'Cuidador Fixture']);
    // SUPERADMIN: idem.
    $prof = Membro::withoutGlobalScopes()->create($base + [
        'tipo' => 'profissional', 'papel' => 'medico', 'user_id' => $userId, 'conselho' => 'CRM', 'registro' => '12345', 'uf' => 'SC', 'coordenador' => true,
    ]);
    // SUPERADMIN: idem.
    $meta = Meta::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => $plano->id, 'responsavel_id' => $prof->id, 'descricao' => 'Meta Fixture', 'prazo' => now()->addWeeks(12)->toDateString(),
    ]);
    // SUPERADMIN: idem.
    $log = Acesso::withoutGlobalScopes()->create(['business_id' => $biz, 'plano_id' => $plano->id, 'user_id' => $userId, 'acao' => 'plano_criado']);

    return compact('linha', 'plano', 'paciente', 'cuidador', 'prof', 'meta', 'log');
}

it('US-LC-001 · toda tabela lc_* tem business_id com FK para business', function () {
    $fks = collect(DB::select(
        "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS r FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'lc\\_%' AND REFERENCED_TABLE_NAME IS NOT NULL"
    ));
    foreach (LC_TABELAS as $t) {
        expect(Schema::hasColumn($t, 'business_id'))->toBeTrue("{$t} sem business_id");
        expect($fks->contains(fn ($f) => $f->t === $t && $f->c === 'business_id' && $f->r === 'business'))->toBeTrue("{$t}.business_id sem FK");
    }
    // Paciente comum sem FK para tabela de outro módulo (ADR 0461 D5).
    expect($fks->contains(fn ($f) => $f->t === 'lc_planos' && $f->c === 'paciente_id'))->toBeFalse();
});

it('US-LC-001 · o módulo não tem tabela de prontuário de profissão', function () {
    $tabelas = collect(DB::select("SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'lc\\_%'"))
        ->pluck('t')->sort()->values()->all();
    expect($tabelas)->toBe(collect(LC_TABELAS)->sort()->values()->all());
});

it('US-LC-001 · os models só enxergam a empresa da sessão (98 × 99)', function () {
    $s98 = lcEsqSemear($this->b98, (int) $this->u98->id);
    $s99 = lcEsqSemear($this->b99, (int) $this->u99->id);

    lcEsqComo($this, $this->u98);
    foreach ([Linha::class, Plano::class, Membro::class, Meta::class, Acesso::class] as $model) {
        $ids = $model::query()->pluck('business_id')->map('intval')->unique()->values()->all();
        expect($ids)->toBe([$this->b98], "{$model} vazou outra empresa");
    }
    expect(Plano::query()->find($s99['plano']->id))->toBeNull()
        ->and(Plano::query()->find($s98['plano']->id))->not->toBeNull();
});

it('US-LC-001 · paciente e cuidador fazem parte da equipe do plano', function () {
    $s = lcEsqSemear($this->b98, (int) $this->u98->id);
    lcEsqComo($this, $this->u98);
    $tipos = Membro::query()->where('plano_id', $s['plano']->id)->pluck('tipo')->sort()->values()->all();
    expect($tipos)->toBe(['cuidador', 'paciente', 'profissional']);
});

it('US-LC-001 · fibromialgia nasce como a 1ª linha de cada empresa, uma vez só', function () {
    lcEsqComo($this, $this->u98);
    $a = app(LinhasDeCuidado::class)->garantir($this->b98);
    $b = app(LinhasDeCuidado::class)->garantir($this->b98);
    expect($a->id)->toBe($b->id)->and($a->codigo)->toBe('fibromialgia')->and($a->nome)->toBe('Fibromialgia');
});

it('US-LC-001 · o log de acesso só aceita inclusão (model e banco)', function () {
    $s = lcEsqSemear($this->b98, (int) $this->u98->id);
    lcEsqComo($this, $this->u98);
    expect(fn () => $s['log']->update(['acao' => 'plano_visto']))->toThrow(LogicException::class);
    expect(fn () => $s['log']->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('lc_acessos')->where('id', $s['log']->id)->update(['acao' => 'plano_visto']))->toThrow(QueryException::class);
    expect(fn () => DB::table('lc_acessos')->where('id', $s['log']->id)->delete())->toThrow(QueryException::class);
    expect(fn () => Acesso::query()->create(['business_id' => $this->b98, 'plano_id' => $s['plano']->id, 'acao' => 'ler_prontuario']))
        ->toThrow(InvalidArgumentException::class);
});
