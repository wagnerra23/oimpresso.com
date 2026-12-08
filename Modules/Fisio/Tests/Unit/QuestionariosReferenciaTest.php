<?php

declare(strict_types=1);
// @covers-us US-FISIO-011
// Cobre, na regra pura, UC-FQC-02 e UC-FQC-05 (Fisio/Questionarios/Index.casos.md) e UC-FPS-13 (Fisio/Pacientes/Show.casos.md).

use Modules\Fisio\Services\Questionarios\CatalogoQuestionarios;
use Modules\Fisio\Services\Questionarios\PontuacaoQuestionario;

/**
 * Pontuação conferida contra a regra PUBLICADA de cada instrumento (fonte citada em cada caso) e o
 * "plugue" do texto da versão brasileira no catálogo. Serviço puro: roda em qualquer lane.
 *
 * Fontes (regra de pontuação, faixa e direção):
 *  - RMDQ: Roland M, Morris R. A study of the natural history of back pain. Part I. Spine.
 *    1983;8(2):141-4 — 24 frases; escore = nº de frases marcadas; 0 (sem incapacidade) a 24.
 *    Versão BR: Nusbaum L et al. Braz J Med Biol Res. 2001;34(2):203-10 (mesma regra, 0 a 24).
 *  - PSFS: Stratford P et al. Physiother Can. 1995;47:258-63 — 3 a 5 atividades de 0 (incapaz) a
 *    10 (como antes); escore = média das atividades.
 *  - LEFS: Binkley JM et al. Phys Ther. 1999;79(4):371-83 — 20 itens de 0 a 4; escore = soma,
 *    0 a 80, maior = melhor. LEFS-BRAZIL: Pereira LM et al. Braz J Phys Ther. 2013;17(3):272-80.
 *  - SPADI: Roach KE et al. Arthritis Care Res. 1991;4(4):143-9 — dor 5 itens (máx. 50),
 *    incapacidade 8 itens (máx. 80), cada subescala em % do máximo e total = soma ÷ 130 × 100.
 *    SPADI-Br: Martins J et al. Rev Bras Fisioter. 2010;14(6):527-36.
 *  - FIQR: Bennett RM et al. Arthritis Res Ther. 2009;11(4):R120 — função soma ÷ 3 (0–30),
 *    impacto soma (0–20), sintomas soma ÷ 2 (0–50), total 0–100.
 * Os números esperados abaixo foram contados à mão a partir dessas regras, não tirados do código.
 */
function uqrItens(int $quantos, callable $valor): array
{
    $itens = [];
    for ($n = 1; $n <= $quantos; $n++) {
        $itens[$n] = $valor($n);
    }

    return ['itens' => $itens];
}

function uqr(string $instrumento, array $respostas): array
{
    return (new PontuacaoQuestionario())->pontuar($instrumento, $respostas);
}

it('UC-FPS-13 · RMDQ (Roland & Morris 1983; Nusbaum 2001): faixa publicada 0 a 24 e um caso do meio', function () {
    expect(uqr('rmdq', uqrItens(24, fn () => 0))['escore'])->toBe(0.0)
        ->and(uqr('rmdq', uqrItens(24, fn () => 1))['escore'])->toBe(24.0)
        // frases pares marcadas = 12 de 24
        ->and(uqr('rmdq', uqrItens(24, fn (int $n) => $n % 2 === 0 ? 1 : 0))['escore'])->toBe(12.0);
});

it('UC-FPS-13 · PSFS (Stratford 1995): média das atividades, 0 a 10', function () {
    $tres = ['atividades' => [['descricao' => 'a', 'nota' => 3], ['descricao' => 'b', 'nota' => 5], ['descricao' => 'c', 'nota' => 5]]];
    $cinco = ['atividades' => array_map(fn (int $n) => ['descricao' => "atividade {$n}", 'nota' => 10], range(1, 5))];
    expect(uqr('psfs', $tres)['escore'])->toBe(4.33)   // 13 ÷ 3
        ->and(uqr('psfs', $cinco)['escore'])->toBe(10.0)
        ->and(uqr('psfs', ['atividades' => [['descricao' => 'a', 'nota' => 0]]])['escore'])->toBe(0.0);
});

it('UC-FPS-13 · LEFS (Binkley 1999): soma de 20 itens, faixa publicada 0 a 80', function () {
    expect(uqr('lefs', uqrItens(20, fn () => 0))['escore'])->toBe(0.0)
        ->and(uqr('lefs', uqrItens(20, fn () => 4))['escore'])->toBe(80.0)
        // 1 + 2 + 3 + 4 repetidos 5 vezes = 50
        ->and(uqr('lefs', uqrItens(20, fn (int $n) => (($n - 1) % 4) + 1))['escore'])->toBe(50.0);
});

it('UC-FPS-13 · SPADI (Roach 1991): subescalas em % do máximo e total ÷ 130', function () {
    // dor 5×10 = 50 → 100%; incapacidade 8×5 = 40 → 50%; total 90 ÷ 130 = 69,23%
    $r = uqr('spadi', uqrItens(13, fn (int $n) => $n <= 5 ? 10 : 5));
    expect($r['detalhe'])->toBe(['dor' => 100.0, 'incapacidade' => 50.0])
        ->and($r['escore'])->toBe(69.23);

    // O total ÷130 é a média PONDERADA das subescalas (50/130 e 80/130), não a média simples:
    // aqui a média simples daria 75%. A divergência entre fontes segue para a responsável técnica.
    expect(round(100 * 50 / 130 + 50 * 80 / 130, 2))->toBe($r['escore'])
        ->and(uqr('spadi', uqrItens(13, fn () => 0))['escore'])->toBe(0.0)
        ->and(uqr('spadi', uqrItens(13, fn () => 10))['escore'])->toBe(100.0);
});

it('UC-FPS-13 · FIQR (Bennett 2009): máximo publicado de cada domínio (30, 20, 50) e total 100', function () {
    $r = uqr('fiqr', uqrItens(21, fn () => 10));
    expect($r['detalhe'])->toBe(['funcao' => 30.0, 'impacto' => 20.0, 'sintomas' => 50.0])
        ->and($r['escore'])->toBe(100.0);
});

/*
 * Texto da versão brasileira (UC-FQC-02): cada clínica cola e confirma o seu (QuestionariosDaClinica);
 * o catálogo só usa texto CONFIRMADO e COMPLETO. Os textos abaixo são marcadores de teste.
 */
function uqrTexto(int $quantos, array $extra = []): array
{
    $itens = [];
    for ($n = 1; $n <= $quantos; $n++) {
        $itens[$n] = "[marcador de teste {$n}]";
    }

    return ['conferido_por' => 'Profissional Teste', 'conferido_em' => '2026-12-01', 'instrucao' => '[instrução de teste]', 'itens' => $itens] + $extra;
}

it('UC-FQC-02 · sem texto da clínica nada vai ao paciente', function () {
    foreach (CatalogoQuestionarios::LIVRES as $codigo) {
        expect(CatalogoQuestionarios::prontoParaPaciente($codigo))->toBeFalse("{$codigo} pronto sem texto");
        $def = CatalogoQuestionarios::definicao($codigo);
        // TC6 e TUG (US-FISIO-080) entraram em LIVRES como testes de desempenho: medidos pelo
        // profissional, sem texto de questionário a transcrever, logo nunca ficam "pendentes" — e
        // também nunca vão ao paciente (origem profissional). Os questionários seguem pendentes.
        if (($def['origem'] ?? 'paciente') === 'profissional') {
            expect($def['texto_pendente'])->toBeFalse("{$codigo} é teste de desempenho, sem texto");
        } else {
            expect($def['texto_pendente'])->toBeTrue("{$codigo} sem texto da clínica deveria estar pendente");
        }
    }
    // a divisão acima não esvazia o caso: os questionários do paciente continuam cobertos
    expect(array_values(array_intersect(CatalogoQuestionarios::LIVRES, ['eva', 'rmdq', 'psfs', 'lefs', 'spadi'])))->toBe(['eva', 'rmdq', 'psfs', 'lefs', 'spadi']);
});

it('UC-FQC-02 · texto completo e confirmado pela clínica entra no catálogo dela e libera o pedido pelo link', function () {
    $clinica = ['textos' => ['rmdq' => uqrTexto(24)], 'ativos' => null];
    $def = CatalogoQuestionarios::definicao('rmdq', $clinica);
    expect($def['texto_pendente'])->toBeFalse()
        ->and($def['itens'][0])->toBe(['texto' => '[marcador de teste 1]', 'numero' => 1])
        ->and($def['conferido'])->toBe(['por' => 'Profissional Teste', 'em' => '2026-12-01'])
        ->and(CatalogoQuestionarios::prontoParaPaciente('rmdq', $clinica))->toBeTrue()
        // os outros seguem pendentes, e outra clínica (sem o texto) não ganha nada
        ->and(CatalogoQuestionarios::prontoParaPaciente('lefs', $clinica))->toBeFalse()
        ->and(CatalogoQuestionarios::prontoParaPaciente('rmdq'))->toBeFalse();
});

it('UC-FQC-02 · texto sem confirmação, incompleto ou LEFS sem os rótulos não entra pela metade', function (string $codigo, array $texto) {
    $clinica = ['textos' => [$codigo => $texto], 'ativos' => null];
    $def = CatalogoQuestionarios::definicao($codigo, $clinica);
    expect($def['texto_pendente'])->toBeTrue()
        ->and(collect($def['itens'])->pluck('texto')->filter()->all())->toBe([])
        ->and(CatalogoQuestionarios::prontoParaPaciente($codigo, $clinica))->toBeFalse();
})->with([
    'RMDQ sem quem confirmou' => ['rmdq', ['conferido_por' => ''] + uqrTexto(24)],
    'RMDQ com 23 frases' => ['rmdq', (function () { $t = uqrTexto(24); unset($t['itens'][24]); return $t; })()],
    'LEFS sem os rótulos de 0 a 4' => ['lefs', uqrTexto(20)],
    'LEFS com rótulo faltando' => ['lefs', uqrTexto(20, ['opcoes' => [0 => 'a', 1 => 'b', 2 => 'c', 3 => 'd']])],
    'PSFS sem enunciado' => ['psfs', ['instrucao' => ''] + uqrTexto(0)],
]);

it('UC-FQC-02 · faltaNoTexto diz o que falta, para a tela mostrar', function () {
    $t = uqrTexto(24);
    unset($t['itens'][3], $t['itens'][9]);
    expect(CatalogoQuestionarios::faltaNoTexto('rmdq', $t))->toBe('Faltam 2 de 24 frases (3, 9).')
        ->and(CatalogoQuestionarios::faltaNoTexto('rmdq', uqrTexto(24)))->toBeNull()
        ->and(CatalogoQuestionarios::faltaNoTexto('lefs', uqrTexto(20)))->toBe('Falta o rótulo das respostas de 0 a 4.')
        ->and(CatalogoQuestionarios::faltaNoTexto('psfs', ['instrucao' => '']))->toBe('Falta o enunciado.');
});

it('UC-FQC-05 · questionário que a clínica não usa sai da ficha e não vai pelo link', function () {
    $clinica = ['textos' => ['rmdq' => uqrTexto(24)], 'ativos' => ['eva', 'psfs']];
    expect(array_keys(CatalogoQuestionarios::disponiveis($clinica)))->not->toContain('rmdq')->toContain('eva', 'psfs')
        ->and(CatalogoQuestionarios::disponivel('rmdq', $clinica))->toBeFalse()
        ->and(CatalogoQuestionarios::prontoParaPaciente('rmdq', $clinica))->toBeFalse()
        // sem escolha gravada (null) vale tudo do produto
        ->and(CatalogoQuestionarios::disponivel('rmdq', ['ativos' => null]))->toBeTrue();
});

it('UC-FQC-02 · LEFS com as 20 frases e os 5 rótulos entra; sentar e levantar nunca vai ao paciente', function () {
    $clinica = ['textos' => ['lefs' => uqrTexto(20, ['opcoes' => [0 => 'r0', 1 => 'r1', 2 => 'r2', 3 => 'r3', 4 => 'r4']])], 'ativos' => null];
    expect(CatalogoQuestionarios::prontoParaPaciente('lefs', $clinica))->toBeTrue()
        ->and(CatalogoQuestionarios::definicao('lefs', $clinica)['opcoes'])->toBe([0 => 'r0', 1 => 'r1', 2 => 'r2', 3 => 'r3', 4 => 'r4']);
    // Teste de desempenho contado pelo profissional: sem texto pendente, mas não é do paciente.
    expect(CatalogoQuestionarios::prontoParaPaciente('sentar_levantar_30s'))->toBeFalse();
});
