<?php

declare(strict_types=1);
// @covers-us US-FISIO-073
// Cobre UC-FPS-46, UC-FPS-47, UC-FPS-48 (Fisio/Pacientes/Show.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\Questionnaire;
use Modules\Fisio\Entities\Record;
use Modules\Fisio\Services\Pacotes\SaldoDoPacote;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Abas Evolução e Programa da ficha no padrão premium do protótipo (US-FISIO-073,
 * `Evolucao.dc.html` e `Prescricao.dc.html`). Os casos de banco provam que a coluna do paciente
 * (avaliação, dor em casa, pacote, diário, histórico) e a grade "Sessões em casa" saem do
 * SERVIDOR — a tela só escreve. Os casos estáticos leem a tela: contratos da ficha preservados,
 * "Enviar ao paciente" no cabeçalho e o aviso de contraindicação (UC-FPS-10) intacto.
 * Hoje = 2026-10-14. Tenant 98 contra o 99. ⚠️ Os de banco são SKIP em SQLite (LC-13).
 */
const FFP_SHOW = __DIR__.'/../../Resources/js/Pages/Fisio/Pacientes/Show.tsx';
const FFP_EDITOR = __DIR__.'/../../Resources/js/Pages/Fisio/_components/EditorPrograma.tsx';
const FFP_EVOLUCAO = __DIR__.'/../../Resources/js/Pages/Fisio/_components/EvolucaoPaciente.tsx';

function ffpPreparar($t): void
{
    if ($motivo = F::motivoDeSkip(['fisio_packages', 'fisio_questionnaires', 'fisio_appointments'])) {
        $t->markTestSkipped($motivo);
    }
    F::configurar();
    Carbon::setTestNow('2026-10-14 12:00:00');
    $t->b98 = (int) $t->seededTenant()->id;
    $t->b99 = (int) $t->seededSupportClientTenant()->id;
    $t->u98 = $t->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $t->seededTenant());
    $t->u99 = $t->usuarioComPermissoes([F::PERM_ACESSO], $t->seededSupportClientTenant());
    F::pacote([$t->b98, $t->b99]);
}

function ffpResposta(Patient $p, string $instrumento, string $escore, string $quando): void
{
    Questionnaire::withoutGlobalScopes()->create([
        'business_id' => $p->business_id, 'patient_id' => $p->id, 'instrument' => $instrumento,
        'answers' => [], 'score' => $escore, 'answered_at' => $quando,
    ]);
}

afterEach(fn () => Carbon::setTestNow());

it('UC-FPS-46 · coluna do paciente traz último escore por questionário, dor em casa, pacote, diário e histórico', function () {
    ffpPreparar($this);
    $ex = F::exercicio(null);
    $p = F::paciente($this->b98, $this->u98->id);
    $prog = F::programa($p, [$ex], $this->u98->id, ['starts_at' => '2026-10-01', 'phase' => 'Fase 2']);
    $itens = F::itens($prog);

    ffpResposta($p, 'rmdq', '12.00', '2026-10-03 09:00:00');
    ffpResposta($p, 'rmdq', '6.00', '2026-10-13 09:00:00');
    ffpResposta($p, 'acr2016', '1.00', '2026-10-12 09:00:00');

    F::checkin($p, $prog, '2026-10-02', $itens, 6);
    $c = F::checkin($p, $prog, '2026-10-12', $itens, 3);
    $c->note = 'Consegui ficar sentada a manhã toda.';
    $c->save();

    $saldo = app(SaldoDoPacote::class);
    $pacote = $saldo->abrir($p, '10 sessões', 10, null, 2, $this->u98->id);
    foreach (range(1, 4) as $n) {
        $saldo->consumir($pacote, $this->u98->id, "ffp:{$n}");
    }

    // SUPERADMIN: o teste semeia um registro assinado sem passar pela rota (o carimbo é do UC-FPS-03).
    Record::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'patient_id' => $p->id, 'kind' => 'avaliacao', 'body' => ['queixa_principal' => 'x'],
        'signed_by' => $this->u98->id, 'signed_crefito' => F::CREFITO, 'signed_at' => '2026-10-03 10:00:00',
    ]);

    $col = F::props($this, $this->u98, "/fisio/pacientes/{$p->id}/programa", 'Fisio/Pacientes/Show', 'coluna');

    expect($col['avaliacao'])->toHaveCount(1) // ACR 2016 não entra (ADR 0458 D7)
        ->and($col['avaliacao'][0]['instrumento'])->toBe('RMDQ')
        ->and($col['avaliacao'][0]['escore'])->toBe('6')
        ->and($col['avaliacao'][0]['maximo'])->toBe(24)
        ->and((float) $col['avaliacao'][0]['variacao'])->toBe(-6.0)
        ->and($col['dor_casa']['primeira'])->toBe(6)
        ->and($col['dor_casa']['ultima'])->toBe(3)
        ->and($col['dor_casa']['registros'])->toBe(2)
        ->and($col['pacote']['titulo'])->toBe('10 sessões')
        ->and($col['pacote']['usadas'])->toBe(4)
        ->and($col['pacote']['total'])->toBe(10)
        ->and($col['diario'])->toBe([['data' => '2026-10-12', 'dor' => 3, 'nota' => 'Consegui ficar sentada a manhã toda.']])
        ->and(array_column($col['historico'], 'texto'))->toContain('Avaliação assinada', 'Programa iniciado · Fase 2', 'RMDQ respondido')
        ->and($col['historico'][0]['data'] >= $col['historico'][count($col['historico']) - 1]['data'])->toBeTrue();

    // A aba Evolução recebe a mesma coluna.
    $ev = F::props($this, $this->u98, "/fisio/pacientes/{$p->id}", 'Fisio/Pacientes/Show', 'coluna');
    expect($ev['diario'])->toHaveCount(1);
});

it('UC-FPS-46 · coluna de paciente de outra clínica não abre e não vaza nada', function () {
    ffpPreparar($this);
    $p98 = F::paciente($this->b98, $this->u98->id);
    ffpResposta($p98, 'rmdq', '9.00', '2026-10-10 09:00:00');

    F::como($this, $this->u99);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $this->get("/fisio/pacientes/{$p98->id}/programa", ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) $versao, 'X-Inertia-Partial-Data' => 'coluna', 'X-Inertia-Partial-Component' => 'Fisio/Pacientes/Show'])
        ->assertNotFound();
});

it('UC-FPS-47 · evolução diz o último dia da janela e quantos exercícios o programa tem (grade completo × parcial)', function () {
    ffpPreparar($this);
    $a = F::exercicio(null, 'Ponte FFP');
    $b = F::exercicio(null, 'Prancha FFP');
    $p = F::paciente($this->b98, $this->u98->id);
    $prog = F::programa($p, [$a, $b], $this->u98->id, ['starts_at' => '2026-10-01']);
    $itens = F::itens($prog);
    F::checkin($p, $prog, '2026-10-13', [$itens[0]], 4);

    $ev = F::props($this, $this->u98, "/fisio/pacientes/{$p->id}", 'Fisio/Pacientes/Show', 'evolucao');

    expect($ev['ate'])->toBe('2026-10-14')
        ->and($ev['itens_programa'])->toBe(2)
        ->and($ev['pontos'][0]['feitos'])->toBe(1); // 1 de 2 = parcial na tela

    $sem = F::paciente($this->b98, $this->u98->id);
    expect(F::props($this, $this->u98, "/fisio/pacientes/{$sem->id}", 'Fisio/Pacientes/Show', 'evolucao')['itens_programa'])->toBeNull();
});

it('UC-FPS-48 · abas no padrão do protótipo sem perder contratos: coluna, envio no cabeçalho e aviso de contraindicação', function () {
    $show = file_get_contents(FFP_SHOW);
    $editor = file_get_contents(FFP_EDITOR);
    $evolucao = file_get_contents(FFP_EVOLUCAO);

    expect($show)
        ->toContain('data-contract="fisio-ficha-coluna"')
        ->toContain('data-contract={`fisio-ficha-aba-${ativa}`}')
        ->toContain('data-contract="fisio-prontuario"')
        ->toContain('<EnviarPrograma programaId={programa.id} layout="cabecalho" />')
        ->toContain('<Deferred data="coluna"')
        ->toContain('FisioPacienteHeader');

    // UC-FPS-10: o aviso segue avisando e pedindo justificativa; nada some do editor.
    expect($editor)
        ->toContain('data-contract="fisio-aviso-contraindicacao"')
        ->toContain('confirmar_contraindicacao: true')
        ->toContain('data-contract="fisio-editor-programa"')
        ->toContain('data-contract="fisio-programa-item"')
        ->toContain('data-contract="fisio-programa-adicionar"')
        ->toContain('data-contract="fisio-protocolos"')
        ->toContain('data-contract="fisio-programa-novo"')
        ->toContain('/folha.pdf');

    // A tela não lê escore como "melhorou": a diferença sai em chip neutro, sem cor de juízo.
    expect($evolucao)
        ->toContain('data-contract="fisio-evolucao"')
        ->toContain('data-contract="fisio-evolucao-sessoes"')
        ->not->toContain('melhor');
});
