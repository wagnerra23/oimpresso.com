<?php

declare(strict_types=1);
// @covers-us US-FISIO-072
// Cobre UC-FPN-12, UC-FPN-13, UC-FPN-14 (Fisio/Painel.casos.md) e UC-FBI-13, UC-FBI-14
// (Fisio/Biblioteca/Index.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\Questionnaire;
use Modules\Fisio\Services\Pacotes\SaldoDoPacote;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Padrão premium do protótipo (US-FISIO-072). Os casos de banco provam que as colunas, os filtros
 * e as variações do Painel saem do SERVIDOR (a tela só escreve o texto) e que a busca "do seu jeito"
 * da biblioteca devolve o "Entendi assim" e o "Apareceu porque". Os casos estáticos leem a tela.
 * Tenant 98. ⚠️ Os de banco são SKIP em SQLite (LC-13): leia assertions.
 */
const FPV_PAINEL = __DIR__.'/../../Resources/js/Pages/Fisio/Painel.tsx';
const FPV_BIBLIOTECA = __DIR__.'/../../Resources/js/Pages/Fisio/Biblioteca/Index.tsx';

function fpvPreparar($t): void
{
    if ($motivo = F::motivoDeSkip(['fisio_appointments', 'fisio_packages', 'fisio_questionnaires'])) {
        $t->markTestSkipped($motivo);
    }
    F::configurar();
    $t->b98 = (int) $t->seededTenant()->id;
    $t->u98 = $t->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $t->seededTenant());
    F::pacote([$t->b98]);
}

function fpvResposta(Patient $p, string $instrumento, string $escore, string $quando): void
{
    Questionnaire::withoutGlobalScopes()->create([
        'business_id' => $p->business_id, 'patient_id' => $p->id, 'instrument' => $instrumento,
        'answers' => [], 'score' => $escore, 'answered_at' => $quando,
    ]);
}

afterEach(fn () => Carbon::setTestNow());

it('UC-FPN-12 · tabela traz questionário com diferença, pacote, próxima sessão, em risco e alta próxima', function () {
    fpvPreparar($this);
    $ex = F::exercicio(null);
    $com = F::paciente($this->b98, $this->u98->id);
    F::programa($com, [$ex], $this->u98->id, ['starts_at' => now()->subDays(10)->toDateString()]);
    $sem = F::paciente($this->b98, $this->u98->id);

    fpvResposta($com, 'rmdq', '14.00', now()->subDays(20)->toDateTimeString());
    fpvResposta($com, 'rmdq', '8.00', now()->subDays(2)->toDateTimeString());
    $saldo = app(SaldoDoPacote::class);
    $pacote = $saldo->abrir($com, '10 sessões', 10, null, 2, $this->u98->id);
    foreach (range(1, 8) as $n) {
        $saldo->consumir($pacote, $this->u98->id, "teste:{$n}");
    }

    F::como($this, $this->u98);
    $tipo = (int) collect(F::props($this, $this->u98, '/fisio/agenda', 'Fisio/Agenda/Index', 'tipos'))->firstWhere('nome', 'Sessão')['id'];
    $inicio = now()->addDays(2)->startOfWeek()->addWeek()->setTime(9, 0);
    $this->post('/fisio/agenda/atendimentos', ['patient_id' => $com->id, 'type_id' => $tipo,
        'professional_id' => $this->u98->id, 'starts_at' => $inicio->format('Y-m-d H:i')])->assertSessionHasNoErrors();
    // SUPERADMIN: leitura do teste.
    $sessao = Appointment::withoutGlobalScopes()->where('business_id', $this->b98)->latest('id')->firstOrFail();

    $linhas = collect(F::props($this, $this->u98, '/fisio', 'Fisio/Painel', 'pacientes'))->keyBy('id');
    $l = $linhas[$com->id];

    expect($l['questionario']['instrumento'])->toBe('RMDQ')
        ->and($l['questionario']['escore'])->toBe('8')
        ->and((float) $l['questionario']['variacao'])->toBe(-6.0)
        ->and($l['pacote']['usadas'])->toBe(8)
        ->and($l['pacote']['total'])->toBe(10)
        ->and($l['pacote']['restantes'])->toBe(2)
        ->and($l['pacote']['situacao'])->toBe('ativo')
        ->and($l['alta_proxima'])->toBeTrue()
        ->and($l['em_risco'])->toBeTrue() // programa há 10 dias sem nenhum registro → sem_registro
        ->and($l['proxima'])->toBe($sessao->starts_at->toIso8601String());

    $vazio = $linhas[$sem->id];
    expect($vazio['questionario'])->toBeNull()
        ->and($vazio['pacote'])->toBeNull()
        ->and($vazio['proxima'])->toBeNull()
        ->and($vazio['alta_proxima'])->toBeFalse()
        ->and($vazio['em_risco'])->toBeFalse();
});

it('UC-FPN-14 · variação e tendência dos KPIs saem do servidor (adesão e dor contra 30 dias atrás)', function () {
    fpvPreparar($this);
    Carbon::setTestNow('2026-10-14 12:00:00');
    $ex = F::exercicio(null);
    $p = F::paciente($this->b98, $this->u98->id, ['sessions_per_week' => 3]);
    // SUPERADMIN: o paciente já existia há 60 dias (a variação compara com 30 dias atrás).
    Patient::withoutGlobalScopes()->whereKey($p->id)->update(['created_at' => '2026-08-15 12:00:00']);
    $prog = F::programa($p, [$ex], $this->u98->id, ['starts_at' => '2026-08-15']);
    $itens = F::itens($prog);

    // 30 dias atrás (janela 08/09..14/09): 1 dia com exercício → 33%; dor 6.
    F::checkin($p, $prog, '2026-09-10', $itens, 6);
    // Hoje (janela 08/10..14/10): 3 dias → 100%; última dor 3.
    F::checkin($p, $prog, '2026-10-09', $itens, 5);
    F::checkin($p, $prog, '2026-10-11', $itens, 4);
    F::checkin($p, $prog, '2026-10-13', $itens, 3);

    $kpis = F::props($this, $this->u98, '/fisio', 'Fisio/Painel', 'kpis');

    expect($kpis['adesao_media_7d'])->toBe(100)
        ->and($kpis['variacao']['adesao_pontos_30d'])->toBe(67)
        ->and((float) $kpis['variacao']['dor_30d'])->toBe(-3.0)
        ->and($kpis['variacao']['novos_pacientes_30d'])->toBe(0)
        ->and($kpis['variacao']['checkins_vs_7d_antes'])->toBe(3)
        ->and($kpis['tendencia']['adesao'])->toHaveCount(5)
        ->and(end($kpis['tendencia']['adesao']))->toBe(100)
        ->and(end($kpis['tendencia']['checkins']))->toBe(3);
});

it('UC-FPN-13 · a fila anda pelo teclado: J desce, K sobe, E abre — nunca dentro de campo de texto', function () {
    $tela = file_get_contents(FPV_PAINEL);

    expect($tela)
        ->toContain("k === 'j' || k === 'k'")
        ->toContain("k === 'e'")
        ->toContain("['INPUT', 'TEXTAREA', 'SELECT']")
        ->toContain('ehCampoDeTexto(e.target)')
        ->toContain('data-contract="fisio-painel-fila-teclado"')
        // os contratos da fila única (UC-FPN-11) seguem
        ->toContain('data-contract="fisio-painel-fila-clinico"')
        ->toContain('data-contract="fisio-painel-fila-abandono"');
});

it('UC-FPN-12 · filtros Todos · Em risco · Alta próxima e colunas Questionário · Financeiro · Próxima na tela', function () {
    $tela = file_get_contents(FPV_PAINEL);

    expect($tela)
        ->toContain('data-contract="fisio-painel-filtros"')
        ->toContain("rotulo: 'Em risco'")
        ->toContain("rotulo: 'Alta próxima'")
        ->toContain('>Questionário</th>')
        ->toContain('>Financeiro</th>')
        ->toContain('>Próxima</th>')
        // a tela não calcula variação: só lê o que o servidor mandou
        ->toContain('kpis.variacao')
        ->not->toContain('tendencia.adesao[0]');
});

it('UC-FBI-13 · cartão do protótipo: capa, dose compacta em mono, etiquetas; busca mostra "Entendi assim"', function () {
    $tela = file_get_contents(FPV_BIBLIOTECA);

    expect($tela)
        ->toContain('data-contract="fisio-biblioteca-grade"')
        ->toContain('data-contract="fisio-biblioteca-entendi"')
        ->toContain('data-contract="fisio-biblioteca-busca-resultado"')
        ->toContain('Apareceu porque:')
        ->toContain('Ordem: quantos termos batem, depois nome.');
});

it('UC-FBI-14 · busca do seu jeito devolve o que entendeu e por que cada exercício apareceu', function () {
    fpvPreparar($this);
    $a = F::exercicio($this->b98, 'Ostra teste', ['region' => 'quadril', 'pose' => 'deitado_lado', 'equipment' => ['nenhum'], 'synonyms' => ['zzbuscateste']]);
    $b = F::exercicio($this->b98, 'Agachamento teste', ['region' => 'joelho', 'pose' => 'em_pe', 'equipment' => ['cadeira'], 'synonyms' => ['zzbuscateste']]);

    F::como($this, $this->u98);
    $url = '/fisio/biblioteca?q='.urlencode('zzbuscateste deitado de lado sem material');
    $busca = F::props($this, $this->u98, $url, 'Fisio/Biblioteca/Index', 'busca');
    $lista = collect(F::props($this, $this->u98, $url, 'Fisio/Biblioteca/Index', 'exercicios'));

    expect(array_column($busca['termos'], 'tipo'))->toBe(['texto', 'equipamento', 'posicao']);
    $ia = $lista->search(fn ($e) => $e['id'] === $a->id);
    $ib = $lista->search(fn ($e) => $e['id'] === $b->id);
    expect($ia)->not->toBeFalse()
        ->and($ib)->not->toBeFalse()
        ->and($ia)->toBeLessThan($ib)
        ->and($lista[$ia]['motivos'])->toBe(['zzbuscateste', 'Sem material', 'Deitado de lado'])
        ->and($lista[$ib]['motivos'])->toBe(['zzbuscateste']);

    // Só texto: a busca de sempre, sem "Entendi assim".
    // (F::props devolve [] quando a prop é nula.)
    expect(F::props($this, $this->u98, '/fisio/biblioteca?q=zzbuscateste', 'Fisio/Biblioteca/Index', 'busca'))->toBe([]);
});
