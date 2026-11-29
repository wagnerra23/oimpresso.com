<?php

declare(strict_types=1);
// @covers-us US-NP-001

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Http\Controllers\DataController;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-001 (ADR 0459 D2/D9/D10 PR 1): np_auditoria por empresa, só inclusão; escopo 98×99
 * (ADR 0358). ⚠️ SKIP em SQLite (trigger e FK exigem MySQL — LC-13: leia as assertions).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('np_auditoria')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/NucleoPaciente (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->actingAs($this->usuarioComPermissoes([DataController::PERMISSAO], $this->seededTenant()));
    session(['user.business_id' => $this->b98]);
});

function npEvento(int $biz, string $evento = 'download'): Auditoria
{
    // SUPERADMIN: fixture grava nas duas empresas; o escopo é provado nos asserts.
    return Auditoria::withoutGlobalScopes()->create(['business_id' => $biz, 'evento' => $evento, 'ator' => 'paciente', 'paciente_id' => 1]);
}

it('US-NP-001 · evento da 98 não aparece na sessão da 99, e vice-versa', function () {
    $a98 = npEvento($this->b98);
    $a99 = npEvento($this->b99);

    // Âncora positiva: a 98 vê o próprio evento (o "não vê" da 99 não passa por vácuo).
    expect(Auditoria::query()->pluck('id')->all())->toContain($a98->id)->not->toContain($a99->id);

    $this->actingAs($this->usuarioComPermissoes([DataController::PERMISSAO], $this->seededSupportClientTenant()));
    session(['user.business_id' => $this->b99]);
    expect(Auditoria::query()->pluck('id')->all())->toContain($a99->id)->not->toContain($a98->id);
});

it('US-NP-001 · o model recusa alterar e apagar', function () {
    $a = npEvento($this->b98);

    expect(fn () => $a->update(['evento' => 'aceite']))->toThrow(LogicException::class, 'não se altera');
    expect(fn () => $a->delete())->toThrow(LogicException::class, 'não se apaga');
    expect(Auditoria::query()->find($a->id)?->evento)->toBe('download');
});

it('US-NP-001 · o banco recusa UPDATE e DELETE mesmo por fora do model (trigger)', function () {
    $a = npEvento($this->b98);

    expect(fn () => DB::table('np_auditoria')->where('id', $a->id)->update(['evento' => 'aceite']))->toThrow(QueryException::class, 'so aceita inclusao');
    expect(fn () => DB::table('np_auditoria')->where('id', $a->id)->delete())->toThrow(QueryException::class, 'so aceita inclusao');
    expect(DB::table('np_auditoria')->where('id', $a->id)->value('evento'))->toBe('download');
});

it('US-NP-001 · evento fora da lista da D2 é recusado; pacote e permissão nascem desligados', function () {
    expect(fn () => npEvento($this->b98, 'consulta_outra_empresa'))->toThrow(InvalidArgumentException::class, 'desconhecido');

    $dc = new DataController;
    expect($dc->superadmin_package()[0])->toMatchArray(['name' => 'nucleopaciente_module', 'default' => false])
        ->and($dc->user_permissions()[0])->toMatchArray(['value' => 'np.access', 'default' => false]);
});
