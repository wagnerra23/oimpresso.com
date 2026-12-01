<?php

declare(strict_types=1);
// @covers-us US-FISIO-082
// Cobre, na regra pura, UC-FPS-53 (Fisio/Pacientes/Show.casos.md).

use Modules\Fisio\Services\Fibromialgia\RegraProgressao;

/**
 * Regra de progressão pela dor (US-FISIO-082; ADR 0461) — pura, sem DB. Subiu 2 pontos ou mais
 * sobre a média dos 7 dias anteriores → reduzir carga; estável (amplitude ≤ 1) por 2 semanas com
 * 3 check-ins ou mais em cada → aumentar ~10% a duração. Sem check-in nas últimas 24 h, nada.
 */
function urpSerie(string $ate, array $doresDoMaisAntigoAoMaisNovo): array
{
    $n = count($doresDoMaisAntigoAoMaisNovo);
    $saida = [];
    foreach ($doresDoMaisAntigoAoMaisNovo as $i => $dor) {
        if ($dor === null) {
            continue;
        }
        $saida[] = ['data' => date('Y-m-d', strtotime($ate.' -'.($n - 1 - $i).' days')), 'dor' => $dor];
    }

    return $saida;
}

it('UC-FPS-53 · dor das últimas 24 h subiu 2 pontos sobre a média dos 7 dias: sugere reduzir carga', function () {
    $r = (new RegraProgressao)->avaliar(urpSerie('2026-12-01', [3, 3, 4, 3, 3, 6]), '2026-12-01');

    expect($r['regra'])->toBe('reduzir_carga')
        ->and($r['versao'])->toBe(RegraProgressao::VERSAO)
        ->and($r['evidencia']['ate'])->toBe('2026-12-01')
        ->and($r['evidencia']['referencia']['media'])->toBe(3.2)   // (3+3+4+3+3)/5
        ->and($r['texto'])->toContain('Sugestão: reduzir a carga');
});

it('UC-FPS-53 · subida de menos de 2 pontos não sugere reduzir', function () {
    expect((new RegraProgressao)->avaliar(urpSerie('2026-12-01', [3, 3, 4, 3, 3, 5]), '2026-12-01'))->toBeNull();
});

it('UC-FPS-53 · check-in de ontem ainda vale como as últimas 24 h; de anteontem, não', function () {
    $serie = urpSerie('2026-11-30', [3, 3, 3, 6]);

    expect((new RegraProgressao)->avaliar($serie, '2026-12-01')['regra'] ?? null)->toBe('reduzir_carga')
        ->and((new RegraProgressao)->avaliar($serie, '2026-12-02'))->toBeNull();
});

it('UC-FPS-53 · estável por 2 semanas (amplitude 1, 3+ check-ins por semana): sugere +10% de duração', function () {
    $serie = urpSerie('2026-12-01', [4, null, 4, null, 5, null, 4, 4, null, 5, null, 4, null, 4]);
    $r = (new RegraProgressao)->avaliar($serie, '2026-12-01');

    expect($r['regra'])->toBe('aumentar_duracao')
        ->and($r['evidencia']['janela']['de'])->toBe('2026-11-18')
        ->and($r['evidencia']['aumento'])->toBe(0.10)
        ->and($r['texto'])->toContain('cerca de 10%');
});

it('UC-FPS-53 · amplitude maior que 1, ou semana com menos de 3 check-ins, não é estável', function () {
    $regra = new RegraProgressao;

    expect($regra->avaliar(urpSerie('2026-12-01', [3, null, 4, null, 5, null, 4, 4, null, 4, null, 4, null, 4]), '2026-12-01'))->toBeNull()
        ->and($regra->avaliar(urpSerie('2026-12-01', [4, null, null, null, 4, null, null, 4, null, 4, null, 4, null, 4]), '2026-12-01'))->toBeNull();
});

it('UC-FPS-53 · depois de um aumento aprovado, a estabilidade conta de novo do zero', function () {
    $serie = urpSerie('2026-12-01', [4, null, 4, null, 4, null, 4, 4, null, 4, null, 4, null, 4]);

    expect((new RegraProgressao)->avaliar($serie, '2026-12-01', '2026-11-25'))->toBeNull()
        ->and((new RegraProgressao)->avaliar($serie, '2026-12-01', '2026-11-10')['regra'])->toBe('aumentar_duracao');
});

it('UC-FPS-53 · sem check-in com dor, nada é sugerido', function () {
    expect((new RegraProgressao)->avaliar([], '2026-12-01'))->toBeNull();
});