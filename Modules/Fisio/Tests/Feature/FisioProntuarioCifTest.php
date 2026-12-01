<?php

declare(strict_types=1);
// @covers-us US-FISIO-081
// Cobre UC-FPS-51, UC-FPS-52 (Fisio/Pacientes/Show.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Modules\Fisio\Entities\Record;
use Modules\Fisio\Services\Prontuario\CifDorGeneralizada;
use Modules\Fisio\Services\ProntuarioExportacao;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Prontuário da Res. COFFITO 414/2012 com diagnóstico e prognóstico cinesiológico-funcionais e
 * qualificadores CIF do Brief ICF Core Set de dor generalizada (US-FISIO-081; ADR 0461). Os
 * qualificadores alimentam a seção do fisio no laudo conjunto do ServicoSocial, que lê pelo Model
 * do dono (`Record::secaoDoLaudo`). Evolução datada e sem exclusão continua (UC-FPS-03..05).
 *
 * Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite: append-only é trigger MySQL (LC-13).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip()) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Carbon::setTestNow('2026-12-01 09:00:00');
    $this->b98 = (int) $this->seededTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    F::pacote([$this->b98]);
    F::como($this, $this->u98);
    $this->p = F::paciente($this->b98, $this->u98->id);
});

afterEach(fn () => Carbon::setTestNow());

function fpcAvaliacao(array $body = []): array
{
    return [
        'kind' => 'avaliacao',
        'body' => $body + [
            'queixa_principal' => 'Dor no corpo todo há 2 anos',
            'historia_doenca' => 'Diagnóstico de fibromialgia pelo reumatologista',
            'exame_fisico' => 'TC6: 380 m; sentar e levantar 30 s: 9',
            'diagnostico_cinesiologico' => 'Baixa tolerância ao exercício e fadiga muscular',
            'prognostico_cinesiologico' => 'Favorável com progressão lenta da carga',
            'objetivos' => 'Caminhar 30 minutos sem piora da dor',
            'plano_tratamento' => 'Aeróbico de baixa intensidade 3×/semana',
        ],
    ];
}

it('UC-FPS-51 · avaliação grava prognóstico e qualificadores CIF normalizados, com a versão da lista', function () {
    $id = $this->postJson("/fisio/pacientes/{$this->p->id}/registros", fpcAvaliacao([
        'cif' => [['codigo' => 'b280', 'qualificador' => 3], ['codigo' => 'd450', 'qualificador' => '2'], ['codigo' => 'e355', 'qualificador' => '+2']],
    ]))->assertCreated()->json('id');

    $reg = Record::query()->findOrFail($id);
    expect($reg->body['prognostico_cinesiologico'])->toBe('Favorável com progressão lenta da carga')
        ->and($reg->body['cif'])->toBe([
            ['codigo' => 'b280', 'qualificador' => '3'],
            ['codigo' => 'd450', 'qualificador' => '2'],
            ['codigo' => 'e355', 'qualificador' => '+2'],
        ])
        ->and($reg->body['cif_versao'])->toBe(CifDorGeneralizada::VERSAO)
        ->and($reg->signed_at->toDateTimeString())->toBe('2026-12-01 09:00:00');

    // O PDF do prontuário mostra o CIF legível, sem "Array".
    $pdf = app(ProntuarioExportacao::class)->montar($this->p, $this->b98);
    $campos = collect($pdf['registros'][0]['campos'])->pluck('valor', 'rotulo');
    expect($campos['Qualificadores CIF (Brief ICF Core Set de dor generalizada)'])->toContain('b280 Sensação de dor: 3 (grave)')
        ->and($campos['Prognóstico cinesiológico-funcional'])->toBe('Favorável com progressão lenta da carga');
});

it('UC-FPS-51 · categoria fora do core set ou qualificador inválido: 422 e nada grava', function () {
    $url = "/fisio/pacientes/{$this->p->id}/registros";
    $this->postJson($url, fpcAvaliacao(['cif' => [['codigo' => 'b999', 'qualificador' => '1']]]))
        ->assertStatus(422)->assertJsonValidationErrors('body.cif.0.codigo');
    $this->postJson($url, fpcAvaliacao(['cif' => [['codigo' => 'b280', 'qualificador' => '+1']]]))
        ->assertStatus(422)->assertJsonValidationErrors('body.cif.0.qualificador');

    expect(Record::query()->where('patient_id', $this->p->id)->count())->toBe(0);
});

it('UC-FPS-51 · a ficha recebe o catálogo do core set para o formulário da avaliação', function () {
    $cat = F::props($this, $this->u98, "/fisio/pacientes/{$this->p->id}", 'Fisio/Pacientes/Show', 'cif_catalogo');

    expect(collect($cat)->pluck('codigo')->all())->toContain('b280', 'd450', 'e1101');
});

it('UC-FPS-52 · seção do fisio no laudo conjunto: última avaliação assinada, pelo Model do dono', function () {
    $url = "/fisio/pacientes/{$this->p->id}/registros";
    $this->postJson($url, fpcAvaliacao(['diagnostico_cinesiologico' => 'Antiga', 'cif' => [['codigo' => 'b280', 'qualificador' => '4']]]))->assertCreated();
    Carbon::setTestNow('2026-12-15 09:00:00');
    $this->postJson($url, fpcAvaliacao(['cif' => [['codigo' => 'b280', 'qualificador' => '2']]]))->assertCreated();

    $secao = Record::secaoDoLaudo((int) $this->p->id);
    expect($secao['diagnostico'])->toBe('Baixa tolerância ao exercício e fadiga muscular')
        ->and($secao['prognostico'])->toBe('Favorável com progressão lenta da carga')
        ->and($secao['cif'])->toBe([['codigo' => 'b280', 'qualificador' => '2']])
        ->and($secao['crefito'])->toBe(F::CREFITO);

    // Outra empresa: o escopo da sessão esconde o paciente.
    $u99 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededSupportClientTenant());
    F::trocarPacote((int) $u99->business_id, true);
    F::como($this, $u99);
    expect(Record::secaoDoLaudo((int) $this->p->id))->toBeNull();
});