<?php

declare(strict_types=1);
// @covers-us US-DIREITOS-004
// @covers-us US-DIREITOS-006

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Direitos\Entities\Documento;
use Modules\Direitos\Entities\Evento;
use Modules\Direitos\Entities\Pedido;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato da CAMADA DE DADOS do Direitos (US-DIREITOS-004/006 · ADR 0461 D5 · ADR 0093): business_id com FK
 * em toda tabela, nenhuma FK para tabela de outro módulo, escopo dos models entre 98 e 99 (ADR 0358),
 * histórico e documento só-inclusão (model e banco), pedido que não se apaga.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + trigger MySQL. A lane é verticais-pest (MySQL).
 */
const DR_TABELAS = ['dr_pedidos', 'dr_eventos', 'dr_documentos'];

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS + trigger (ADR 0358).');
    }
    foreach (DR_TABELAS as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — migrations do Modules/Direitos não rodaram.");
        }
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes(['direitos.access'], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes(['direitos.access'], $this->seededSupportClientTenant());
});

function drEsqComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function drEsqSemear(int $biz, int $userId): array
{
    // SUPERADMIN: fixture grava em duas empresas; o escopo é provado nos asserts.
    $pedido = Pedido::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => 800000 + $biz, 'paciente_id' => 900000 + $biz, 'tipo' => 'bpc', 'orgao' => 'INSS',
        'situacao' => 'preparando', 'created_by' => $userId,
    ]);
    // SUPERADMIN: idem.
    $evento = Evento::withoutGlobalScopes()->create([
        'business_id' => $biz, 'pedido_id' => $pedido->id, 'tipo' => 'situacao', 'situacao' => 'preparando', 'detalhe' => [], 'autor_id' => $userId,
    ]);
    // SUPERADMIN: idem.
    $documento = Documento::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => 800000 + $biz, 'paciente_id' => 900000 + $biz, 'modelo' => 'roteiro_pericia', 'versao_modelo' => '1',
        'campos' => ['nome' => 'Fixture'], 'texto' => 'Texto Fixture', 'autor_id' => $userId,
    ]);

    return compact('pedido', 'evento', 'documento');
}

it('US-DIREITOS-006 · toda tabela dr_* tem business_id com FK; plano e paciente sem FK para outro módulo', function () {
    $fks = collect(DB::select(
        "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS r FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'dr\\_%' AND REFERENCED_TABLE_NAME IS NOT NULL"
    ));
    foreach (DR_TABELAS as $t) {
        expect(Schema::hasColumn($t, 'business_id'))->toBeTrue("{$t} sem business_id");
        expect($fks->contains(fn ($f) => $f->t === $t && $f->c === 'business_id' && $f->r === 'business'))->toBeTrue("{$t}.business_id sem FK");
        expect($fks->contains(fn ($f) => $f->t === $t && in_array($f->c, ['plano_id', 'paciente_id'], true)))->toBeFalse("{$t} com FK para outro módulo");
        expect($fks->contains(fn ($f) => $f->t === $t && ! str_starts_with((string) $f->r, 'dr_') && ! in_array($f->r, ['business', 'users'], true)))
            ->toBeFalse("{$t} com FK para tabela de outro módulo");
    }
});

it('US-DIREITOS-006 · os models só enxergam a empresa da sessão (98 × 99)', function () {
    $s98 = drEsqSemear($this->b98, (int) $this->u98->id);
    $s99 = drEsqSemear($this->b99, (int) $this->u99->id);

    drEsqComo($this, $this->u98);
    foreach ([Pedido::class, Evento::class, Documento::class] as $model) {
        expect($model::query()->pluck('business_id')->map('intval')->unique()->values()->all())->toBe([$this->b98], "{$model} vazou outra empresa");
    }
    expect(Pedido::query()->find($s99['pedido']->id))->toBeNull()
        ->and(Documento::query()->find($s99['documento']->id))->toBeNull()
        ->and(Pedido::query()->find($s98['pedido']->id))->not->toBeNull();
});

it('US-DIREITOS-004 · documento gerado e histórico do pedido não se alteram nem se apagam (model e banco)', function () {
    $s = drEsqSemear($this->b98, (int) $this->u98->id);
    drEsqComo($this, $this->u98);
    foreach ([[$s['documento'], 'dr_documentos', ['texto' => 'outro']], [$s['evento'], 'dr_eventos', ['situacao' => 'decidido']]] as [$model, $tabela, $mudanca]) {
        expect(fn () => $model->update($mudanca))->toThrow(LogicException::class);
        expect(fn () => $model->delete())->toThrow(LogicException::class);
        expect(fn () => DB::table($tabela)->where('id', $model->id)->update($mudanca))->toThrow(QueryException::class);
        expect(fn () => DB::table($tabela)->where('id', $model->id)->delete())->toThrow(QueryException::class);
    }
    // O pedido muda de situação, mas não se apaga; tipo e situação só do catálogo.
    expect(fn () => $s['pedido']->delete())->toThrow(LogicException::class);
    expect(fn () => Pedido::query()->create(['business_id' => $this->b98, 'plano_id' => 1, 'paciente_id' => 1, 'tipo' => 'peticao', 'created_by' => $this->u98->id]))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => $s['pedido']->update(['situacao' => 'arquivado']))->toThrow(InvalidArgumentException::class);
});
