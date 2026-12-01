<?php

declare(strict_types=1);
// @covers-us US-FISIO-011
// Cobre UC-FPS-43, UC-FPS-44, UC-FPS-45 (Fisio/Pacientes/Show.casos.md), UC-FPP-65, UC-FPP-66,
// UC-FPP-67 (Fisio/Public/Portal.casos.md) e UC-FQC-01, UC-FQC-03 (Fisio/Questionarios/Index.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Modules\Fisio\Entities\Questionnaire;
use Modules\Fisio\Entities\QuestionnaireRequest;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Questionário pedido ao paciente pelo link (protótipo PacienteQuestionario.dc.html): a clínica
 * pede, o paciente responde no portal uma frase por vez, o servidor pontua e o número só aparece na
 * ficha. Só vai ao paciente instrumento com o texto da versão BR conferido (config
 * `fisio.questionarios_textos`); os textos abaixo são MARCADORES de teste, não enunciados.
 *
 * Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite: schema MySQL do UltimatePOS (LC-13).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['fisio_questionnaires', 'fisio_questionnaire_requests'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Carbon::setTestNow('2026-12-01 10:00:00');
    $itens = [];
    for ($n = 1; $n <= 24; $n++) {
        $itens[$n] = "[marcador de teste {$n}]";
    }
    config(['fisio.questionarios_textos' => ['rmdq' => ['conferido_por' => 'Responsável técnica (teste)', 'conferido_em' => '2026-12-01', 'instrucao' => '[instrução]', 'itens' => $itens]]]);

    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededSupportClientTenant());
    F::pacote([$this->b98, $this->b99]);
    $this->p = F::paciente($this->b98, $this->u98->id);
});

afterEach(fn () => Carbon::setTestNow());

function fqpPedir($t, int $pacienteId, string $instrumento = 'rmdq')
{
    return $t->postJson("/fisio/pacientes/{$pacienteId}/questionarios/pedidos", ['instrumento' => $instrumento]);
}

function fqpRespostas(array $sim): array
{
    $itens = [];
    for ($n = 1; $n <= 24; $n++) {
        $itens[(string) $n] = in_array($n, $sim, true) ? 1 : 0;
    }

    return ['respostas' => ['itens' => $itens]];
}

it('UC-FPS-43 · pede pelo link só o que tem texto conferido; pedir de novo devolve o mesmo pedido', function () {
    F::como($this, $this->u98);
    fqpPedir($this, $this->p->id, 'lefs')->assertStatus(422)->assertJsonValidationErrors('instrumento'); // texto não conferido
    fqpPedir($this, $this->p->id, 'odi')->assertStatus(422);

    $id = (int) fqpPedir($this, $this->p->id)->assertCreated()->json('id');
    expect((int) fqpPedir($this, $this->p->id)->assertOk()->json('id'))->toBe($id);

    $pedido = QuestionnaireRequest::query()->findOrFail($id);
    expect($pedido->business_id)->toBe($this->b98)
        ->and($pedido->requested_by)->toBe((int) $this->u98->id)
        ->and($pedido->pendente())->toBeTrue();
});

it('UC-FPS-43 · sem fisio.editar: 403; paciente de outra empresa: 404', function () {
    $leitor = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant());
    F::como($this, $leitor);
    fqpPedir($this, $this->p->id)->assertForbidden();

    F::como($this, $this->u99);
    fqpPedir($this, $this->p->id)->assertNotFound();
    expect(QuestionnaireRequest::query()->withoutGlobalScopes()->where('patient_id', $this->p->id)->count())->toBe(0); // SUPERADMIN: conferência.
});

it('UC-FPS-44 · cancelar tira o pedido da ficha e do portal; outra empresa não cancela', function () {
    F::como($this, $this->u98);
    $id = (int) fqpPedir($this, $this->p->id)->assertCreated()->json('id');

    F::como($this, $this->u99);
    $this->deleteJson("/fisio/pacientes/{$this->p->id}/questionarios/pedidos/{$id}")->assertNotFound();

    F::como($this, $this->u98);
    $this->deleteJson("/fisio/pacientes/{$this->p->id}/questionarios/pedidos/{$id}")->assertOk();
    $this->deleteJson("/fisio/pacientes/{$this->p->id}/questionarios/pedidos/{$id}")->assertNotFound(); // já cancelado
    expect(F::props($this, $this->u98, "/fisio/pacientes/{$this->p->id}?aba=avaliacao", 'Fisio/Pacientes/Show', 'pedidos_questionario'))->toBe([])
        ->and(QuestionnaireRequest::query()->findOrFail($id)->cancelled_at)->not->toBeNull(); // guardado, não apagado
});

it('UC-FPP-65 · o portal mostra o pedido com o texto conferido e sem pontuação', function () {
    F::como($this, $this->u98);
    $id = (int) fqpPedir($this, $this->p->id)->assertCreated()->json('id');

    $token = F::portalPronto($this, $this->p);
    $q = F::portalProps($this, $token)['questionarios'];
    expect($q)->toHaveCount(1)
        ->and($q[0]['pedido_id'])->toBe($id)
        ->and($q[0]['tipo'])->toBe('sim_nao')
        ->and($q[0]['itens'])->toHaveCount(24)
        ->and($q[0]['itens'][0]['texto'])->toBe('[marcador de teste 1]')
        ->and($q[0])->not->toHaveKeys(['pontuacao', 'faixa_escore', 'direcao']);
});

it('UC-FPP-66 · o paciente responde, o servidor pontua, o número não volta e aparece na ficha como "pelo paciente"', function () {
    F::como($this, $this->u98);
    $id = (int) fqpPedir($this, $this->p->id)->assertCreated()->json('id');
    $token = F::portalPronto($this, $this->p);

    $r = $this->postJson("/fisio/p/{$token}/questionarios/{$id}", fqpRespostas([1, 2, 3, 4, 5, 6, 7]) + ['score' => 0])->assertCreated();
    expect($r->json())->toBe(['ok' => true]); // sem score para o paciente

    $q = Questionnaire::query()->withoutGlobalScopes()->where('patient_id', $this->p->id)->sole(); // SUPERADMIN: conferência.
    expect((float) $q->score)->toBe(7.0)
        ->and($q->business_id)->toBe($this->b98)
        ->and($q->origin)->toBe('portal')
        ->and((int) $q->answers['pedido_id'])->toBe($id)
        ->and(QuestionnaireRequest::query()->withoutGlobalScopes()->findOrFail($id)->questionnaire_id)->toBe($q->id); // SUPERADMIN: conferência.

    // Responder de novo: 409 e nada grava.
    $this->postJson("/fisio/p/{$token}/questionarios/{$id}", fqpRespostas([1]))->assertStatus(409);
    expect(Questionnaire::query()->withoutGlobalScopes()->where('patient_id', $this->p->id)->count())->toBe(1); // SUPERADMIN: conferência.

    $hist = F::props($this, $this->u98, "/fisio/pacientes/{$this->p->id}?aba=avaliacao", 'Fisio/Pacientes/Show', 'questionarios');
    expect($hist[0]['origem'])->toBe('portal')->and((float) $hist[0]['score'])->toBe(7.0);
});

it('UC-FPP-66 · resposta incompleta: 422 apontando a frase, o pedido continua aberto', function () {
    F::como($this, $this->u98);
    $id = (int) fqpPedir($this, $this->p->id)->assertCreated()->json('id');
    $token = F::portalPronto($this, $this->p);

    $corpo = fqpRespostas([1]);
    unset($corpo['respostas']['itens']['24']);
    $this->postJson("/fisio/p/{$token}/questionarios/{$id}", $corpo)->assertStatus(422)->assertJsonValidationErrors('respostas.itens.24');
    expect(QuestionnaireRequest::query()->withoutGlobalScopes()->findOrFail($id)->pendente())->toBeTrue(); // SUPERADMIN: conferência.
});

it('UC-FPP-67 · sem PIN: 403; pedido de outro paciente ou cancelado: 409 e nada grava', function () {
    F::como($this, $this->u98);
    $outro = F::paciente($this->b98, $this->u98->id);
    $doOutro = (int) fqpPedir($this, $outro->id)->assertCreated()->json('id');
    $meu = (int) fqpPedir($this, $this->p->id)->assertCreated()->json('id');
    $this->deleteJson("/fisio/pacientes/{$this->p->id}/questionarios/pedidos/{$meu}")->assertOk();

    $semPin = F::emitirPortal($this->p)['token'];
    $this->postJson("/fisio/p/{$semPin}/questionarios/{$meu}", fqpRespostas([1]))->assertForbidden();

    $token = F::portalPronto($this, $this->p);
    $this->postJson("/fisio/p/{$token}/questionarios/{$doOutro}", fqpRespostas([1]))->assertStatus(409);
    $this->postJson("/fisio/p/{$token}/questionarios/{$meu}", fqpRespostas([1]))->assertStatus(409);
    expect(Questionnaire::query()->withoutGlobalScopes()->whereIn('patient_id', [$this->p->id, $outro->id])->count())->toBe(0); // SUPERADMIN: conferência.
});

it('UC-FPS-45 · o histórico da ficha diz quem preencheu, do mais novo para o mais velho (base do resumo)', function () {
    F::como($this, $this->u98);
    $this->postJson("/fisio/pacientes/{$this->p->id}/questionarios", ['instrumento' => 'eva', 'respostas' => ['valor' => 6]])->assertCreated();
    Carbon::setTestNow('2026-12-02 09:00:00');
    $id = (int) fqpPedir($this, $this->p->id)->assertCreated()->json('id');
    $token = F::portalPronto($this, $this->p);
    $this->postJson("/fisio/p/{$token}/questionarios/{$id}", fqpRespostas(range(1, 12)))->assertCreated();

    $hist = F::props($this, $this->u98, "/fisio/pacientes/{$this->p->id}?aba=avaliacao", 'Fisio/Pacientes/Show', 'questionarios');
    expect(array_column($hist, 'instrumento'))->toBe(['rmdq', 'eva'])
        ->and(array_column($hist, 'origem'))->toBe(['portal', 'clinica'])
        ->and((float) $hist[0]['score'])->toBe(12.0);
});

it('UC-FQC-01 · catálogo lista liberados, de teste e bloqueados com a referência e a situação do texto', function () {
    F::como($this, $this->u98);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $this->get('/fisio/questionarios', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao])->assertOk();
    expect($r->json('component'))->toBe('Fisio/Questionarios/Index');

    $porCodigo = collect($r->json('props.instrumentos'))->keyBy('codigo');
    expect($porCodigo->keys()->take(5)->all())->toBe(['eva', 'rmdq', 'psfs', 'lefs', 'spadi'])
        ->and($porCodigo['rmdq']['pronto_para_paciente'])->toBeTrue()          // texto conferido no teste
        ->and($porCodigo['lefs']['texto_pendente'])->toBeTrue()
        ->and($porCodigo['spadi']['referencias'])->not->toBeEmpty()
        ->and($r->json('props.bloqueados'))->toContain('odi', 'womac');
});

it('UC-FQC-03 · catálogo é só leitura com fisio.access; sem acesso ao módulo, 403', function () {
    $leitor = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant());
    F::como($this, $leitor);
    $this->get('/fisio/questionarios')->assertOk();

    $semAcesso = $this->usuarioComPermissoes([], $this->seededTenant());
    F::como($this, $semAcesso);
    $this->get('/fisio/questionarios')->assertForbidden();
});
