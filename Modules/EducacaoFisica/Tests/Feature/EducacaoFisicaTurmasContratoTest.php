<?php

declare(strict_types=1);
// @covers-us US-EF-005
// Cobre UC-EFA-08 (resources/js/Pages/EducacaoFisica/Acompanhamento.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\EducacaoFisica\Entities\Matricula;
use Modules\EducacaoFisica\Entities\Presenca;
use Modules\EducacaoFisica\Entities\Turma;
use Modules\EducacaoFisica\Services\EducacaoFisicaAcesso as EF;
use Modules\EducacaoFisica\Tests\Support\EducacaoFisicaFixtures as X;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Turmas com vagas, lista de espera em ordem de chegada e check-in por QR Code assinado na janela da
 * aula, confirmado pelo token + PIN do portal do Fisio (US-EF-005). Faltas seguidas marcam "retomar".
 * Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('ef_turmas') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do EducacaoFisica, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    Carbon::setTestNow('2026-12-01 08:50:00'); // terça-feira, 5 min antes da aula das 9h
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    // O check-in confirma pelo token + PIN do app do paciente, e o app só abre para empresa com um
    // dos pacotes de `nucleopaciente.portal.pacotes` (o do Fisio; AcessoDoPortal::appLiberado, ADR 0485 D4).
    // Sem ele no ModuleUtil falso, o POST /fisio/p/{token}/pin do F::portalPronto dava 404 (link inválido).
    X::pacotes([EF::PACOTE, LC::PACOTE, F::PACOTE], [$this->b98, $this->b99]);
    $this->edf = $this->usuarioComPermissoes([EF::PERMISSAO], $this->seededTenant());
    $this->edf99 = $this->usuarioComPermissoes([EF::PERMISSAO], $this->seededSupportClientTenant());
    $this->pacA = F::paciente($this->b98, (int) $this->edf->id);
    $this->pacB = F::paciente($this->b98, (int) $this->edf->id);
    $this->planoA = X::plano($this->b98, (int) $this->pacA->id);
    $this->planoB = X::plano($this->b98, (int) $this->pacB->id);
    X::membro($this->planoA, $this->edf, 'educador_fisico', 'CREF', '012345-G', 'SC');
    X::membro($this->planoB, $this->edf, 'educador_fisico', 'CREF', '012345-G', 'SC');
});

afterEach(fn () => Carbon::setTestNow());

it('UC-EFA-08 · vagas e espera por chegada, QR assinado só na janela, check-in pelo portal e faltas seguidas', function () {
    X::como($this, $this->edf);
    $this->post('/educacao-fisica/turmas', ['nome' => 'Funcional terça', 'modalidade' => 'treino_funcional', 'dia_semana' => 2, 'horario' => '09:00', 'duracao_min' => 50, 'vagas' => 1])->assertSessionHasNoErrors();
    $this->post('/educacao-fisica/turmas', ['nome' => 'X', 'modalidade' => 'boxe', 'dia_semana' => 9, 'horario' => '25:00', 'duracao_min' => 5, 'vagas' => 0])
        ->assertSessionHasErrors(['modalidade', 'dia_semana', 'horario', 'duracao_min', 'vagas']);
    $turma = Turma::query()->where('nome', 'Funcional terça')->firstOrFail();

    // Uma vaga: A entra, B vai para a espera; A sai, B entra.
    $this->post("/educacao-fisica/planos/{$this->planoA->id}/matriculas", ['turma_id' => $turma->id])->assertSessionHasNoErrors();
    $this->post("/educacao-fisica/planos/{$this->planoB->id}/matriculas", ['turma_id' => $turma->id])->assertSessionHasNoErrors();
    $this->get("/educacao-fisica/planos/{$this->planoB->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('matriculas.0.situacao', 'espera')->where('matriculas.0.posicao', 1)->where('turmas.0.ocupadas', 1));
    $a = Matricula::query()->where('paciente_id', $this->pacA->id)->firstOrFail();
    $this->post("/educacao-fisica/planos/{$this->planoA->id}/matriculas/{$a->id}/sair")->assertSessionHasNoErrors();
    $b = Matricula::query()->where('paciente_id', $this->pacB->id)->firstOrFail();
    expect($b->situacao)->toBe(Matricula::ATIVA)->and($a->fresh()->situacao)->toBe(Matricula::SAIU);

    // QR só na janela da aula; a 99 não gera QR da turma da 98.
    $url = $this->getJson("/educacao-fisica/turmas/{$turma->id}/qr")->assertOk()->json('url');
    X::como($this, $this->edf99);
    $this->getJson("/educacao-fisica/turmas/{$turma->id}/qr")->assertNotFound();

    // Check-in pelo portal do paciente B: URL sem assinatura → 403; com assinatura → 201, repetido → 200.
    $portal = F::portalPronto($this, $this->pacB);
    $this->postJson(strtok($url, '?'), ['portal' => $portal])->assertForbidden();
    $this->postJson($url, ['portal' => 'token-invalido'])->assertForbidden();
    $this->postJson($url, ['portal' => $portal])->assertCreated();
    $this->postJson($url, ['portal' => $portal])->assertOk();
    // A saiu da turma: o portal dele não marca presença.
    $this->postJson($url, ['portal' => F::portalPronto($this, $this->pacA)])->assertNotFound();
    expect(Presenca::withoutGlobalScopes()->where('matricula_id', $b->id)->count())->toBe(1); // SUPERADMIN: conferência do teste

    // Fora da janela não há QR; duas aulas sem presença depois → retomar.
    Carbon::setTestNow('2026-12-15 12:00:00');
    X::como($this, $this->edf);
    $this->getJson("/educacao-fisica/turmas/{$turma->id}/qr")->assertStatus(422);
    $this->get("/educacao-fisica/planos/{$this->planoB->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('matriculas.0.situacao', 'ativa')->where('matriculas.0.faltas_seguidas', 2)->where('matriculas.0.retomar', true));
    expect(fn () => Presenca::withoutGlobalScopes()->where('matricula_id', $b->id)->firstOrFail()->delete())->toThrow(LogicException::class); // SUPERADMIN: idem
});
