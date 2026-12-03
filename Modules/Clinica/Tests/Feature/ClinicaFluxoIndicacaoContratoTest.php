<?php

declare(strict_types=1);
// @covers-us US-CLIN-003
// @covers-us US-ASSOC-029

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Services\PedidoDeCarteirinha;
use Modules\Clinica\Tests\Support\ClinicaFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * PR C4 · C4-08 pelo servidor (o E2E de navegador é e2e/c4-clinica-indicada.spec.ts). Mesmas rotas
 * que o celular chama: o paciente convida, o profissional aceita e registra o 1º atendimento, e o
 * paciente vê a etapa nova na área dele — sem o texto clínico.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + triggers. A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('np_contribuicoes')) {
        $this->markTestSkipped('Exige MySQL com as migrations do C4 (ADR 0358).');
    }
    $this->withoutVite();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->b98 = (int) $this->seededTenant()->id;
    F::ambiente();
    F::conselhoFalso();
});

it('C4-08 · UC-CLINPAC-06 · UC-AMPROF-05 · UC-AMPROF-06 · paciente convida, profissional aceita, registra o primeiro atendimento e o paciente vê a etapa atualizada', function () {
    $portal = F::associadoNoPortal($this->b98, (int) DB::table('business')->where('id', $this->b98)->value('owner_id'));
    app(PedidoDeCarteirinha::class)->registrar($this->b98, (int) $portal['associada']->id, 3, null);
    $versao = fn () => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $props = fn (string $url) => $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $versao()])->assertOk()->json('props');

    $c = F::clinicaIndicada($this, $portal['token']);
    expect($props("/associacoes/m/{$portal['token']}/profissionais")['profissionais'][0]['etapa'])->toBe('aceitou');

    F::como($this, $c['user'], $c['biz']);
    expect($props('/clinica')['pacientes'][0]['compartilha_comigo'])->toBeTrue();
    expect($props("/clinica/pacientes/{$c['contato']}")['compartilhado']['secoes']['etapas'])->toHaveCount(6);
    $this->postJson("/clinica/pacientes/{$c['contato']}/atendimentos", ['evolucao' => 'PRIMEIRA CONSULTA FIXTURE'])->assertCreated()->assertJsonPath('situacao', 'valido');

    F::sair($this);
    $area = $props("/associacoes/m/{$portal['token']}/profissionais");
    expect($area['profissionais'][0]['etapa'])->toBe('em_atendimento')
        ->and($area['profissionais'][0]['ultimo_atendimento'])->toBe(now()->toDateString())
        ->and($area['linha_do_tempo'][0]['titulo'])->toBe('Primeiro atendimento de medicina')
        ->and($area['linha_do_tempo'][0]['nome'])->toBe('Dra. Fixture')
        ->and(collect($area['profissionais'][0]['acessos'])->pluck('evento')->all())->toContain('leitura_compartilhada', 'contribuicao')
        ->and(json_encode($area))->not->toContain('PRIMEIRA CONSULTA FIXTURE');
});