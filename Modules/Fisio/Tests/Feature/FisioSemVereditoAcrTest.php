<?php

declare(strict_types=1);
// @covers-us US-DFIB-014
// Cobre UC-FPS-41 (Fisio/Pacientes/Show.casos.md) depois da ADR 0458 D7.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Modules\Fisio\Entities\Questionnaire;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * O Fisio sem veredito do ACR 2016 (ADR 0458 D7 · US-DFIB-014): verificar o critério a partir das
 * respostas é SaMD classe II e mora só no núcleo do Modules/DiagnosticoFibro. A ficha do Fisio não
 * mostra "Critérios ACR 2016" nem WPI/SSS somados, e o payload não traz esses campos — nem em
 * resposta gravada antes de o Fisio parar de somar.
 *
 * Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite: schema MySQL do UltimatePOS (LC-13).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['fisio_questionnaires'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Carbon::setTestNow('2026-11-29 10:00:00');
    $this->b98 = (int) $this->seededTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    F::pacote([$this->b98]);
    F::como($this, $this->u98);
    $this->p = F::paciente($this->b98, $this->u98->id);
});

afterEach(fn () => Carbon::setTestNow());

const FSVA_CAMPOS_VEREDITO = ['wpi', 'sss', 'regioes_com_dor', 'criterio_wpi_sss', 'dor_generalizada', 'sintomas_3_meses', 'criterios_acr2016_atendidos'];

it('US-DFIB-014 · em produção o ACR 2016 não está na ficha e não grava', function () {
    $env = config('app.env');
    config(['app.env' => 'production']);
    $liberados = (require module_path('Fisio', 'Config/config.php'))['instrumentos_liberados'];
    config(['app.env' => $env]);
    expect($liberados)->not->toContain('acr2016');

    config(['fisio.instrumentos_liberados' => $liberados]);
    $instrumentos = F::props($this, $this->u98, "/fisio/pacientes/{$this->p->id}/avaliacao", 'Fisio/Pacientes/Show', 'instrumentos');
    expect(collect($instrumentos)->pluck('codigo')->all())->not->toContain('acr2016')
        ->and(json_encode($instrumentos, JSON_UNESCAPED_UNICODE))->not->toContain('Critérios ACR 2016');

    $this->postJson("/fisio/pacientes/{$this->p->id}/questionarios", ['instrumento' => 'acr2016', 'respostas' => ['itens' => []]])
        ->assertStatus(422)->assertJsonValidationErrors('instrumento');
});

it('US-DFIB-014 · liberado fora de produção, o instrumento não promete soma nem critério', function () {
    config(['fisio.instrumentos_liberados' => ['acr2016']]);
    $acr = collect(F::props($this, $this->u98, "/fisio/pacientes/{$this->p->id}/avaliacao", 'Fisio/Pacientes/Show', 'instrumentos'))
        ->firstWhere('codigo', 'acr2016');
    expect($acr)->not->toBeNull()
        ->and($acr['faixa_escore'])->toBeNull()
        ->and($acr['direcao'])->toBeNull()
        ->and(json_encode($acr, JSON_UNESCAPED_UNICODE))->not->toContain('Critérios ACR 2016')
        ->and($acr['pontuacao'])->not->toContain('WPI')
        ->and($acr['pontuacao'])->not->toContain('SSS');
});

it('US-DFIB-014 · resposta antiga com WPI, SSS e critério sai da ficha sem esses campos', function () {
    // Gravada como o Fisio gravava antes da US-DFIB-014 (só existiu fora de produção).
    Questionnaire::query()->create([
        'business_id' => $this->b98,
        'patient_id' => $this->p->id,
        'instrument' => 'acr2016',
        'instrument_version' => 'acr2016-fsq-brasil-2020',
        'answers' => ['respostas' => ['itens' => array_fill(1, 26, 0)], 'detalhe' => array_fill_keys(FSVA_CAMPOS_VEREDITO, 1.0)],
        'score' => 12,
        'answered_at' => now(),
    ]);
    // Controle: instrumento com pontuação continua mostrando a dele.
    Questionnaire::query()->create([
        'business_id' => $this->b98,
        'patient_id' => $this->p->id,
        'instrument' => 'eva',
        'answers' => ['respostas' => ['valor' => 4], 'detalhe' => []],
        'score' => 4,
        'answered_at' => now()->subMinute(),
    ]);

    $hist = collect(F::props($this, $this->u98, "/fisio/pacientes/{$this->p->id}/avaliacao", 'Fisio/Pacientes/Show', 'questionarios'));
    $acr = $hist->firstWhere('instrumento', 'acr2016');
    expect($acr['score'])->toBeNull()
        ->and($acr['detalhe'])->toBe([])
        ->and($hist->firstWhere('instrumento', 'eva')['score'])->toEqual(4.0);
    foreach (FSVA_CAMPOS_VEREDITO as $campo) {
        expect(json_encode($hist->all()))->not->toContain('"'.$campo.'"');
    }
});
