<?php

declare(strict_types=1);
// @covers-us US-FISIO-080
// Cobre, na regra pura, UC-FPS-49 e UC-FPS-50 (Fisio/Pacientes/Show.casos.md).

use Modules\Fisio\Services\Fibromialgia\KitAvaliacao;
use Modules\Fisio\Services\Questionarios\CatalogoQuestionarios;
use Modules\Fisio\Services\Questionarios\PontuacaoQuestionario;
use Modules\Fisio\Services\Questionarios\RespostaInvalidaException;

/**
 * Kit de avaliação de fibromialgia (US-FISIO-080; ADR 0461) — regra pura, sem DB.
 *
 * TSK-17 (Kori, Miller e Todd 1990; Siqueira et al. 2007): 17 itens de 1 a 4, itens 4, 8, 12 e 16
 * invertidos (5 − resposta), total 17 a 68. TC6 = metros; TUG = segundos com uma casa. Os números
 * esperados abaixo saem dessas regras, contados à mão.
 */
function ukfTsk(callable|int $valor): array
{
    $itens = [];
    for ($n = 1; $n <= 17; $n++) {
        $itens[$n] = is_callable($valor) ? $valor($n) : $valor;
    }

    return ['itens' => $itens];
}

it('UC-FPS-49 · TSK soma com os itens 4, 8, 12 e 16 invertidos', function () {
    $p = new PontuacaoQuestionario;

    // Tudo 1: 13 itens × 1 + 4 invertidos × (5 − 1) = 13 + 16 = 29.
    expect($p->pontuar('tsk', ukfTsk(1))['escore'])->toBe(29.0)
        // Tudo 4: 13 × 4 + 4 × 1 = 56.
        ->and($p->pontuar('tsk', ukfTsk(4))['escore'])->toBe(56.0)
        // Mínimo teórico 17: diretos em 1 e invertidos em 4.
        ->and($p->pontuar('tsk', ukfTsk(fn (int $n) => in_array($n, [4, 8, 12, 16], true) ? 4 : 1))['escore'])->toBe(17.0)
        // Máximo teórico 68: diretos em 4 e invertidos em 1.
        ->and($p->pontuar('tsk', ukfTsk(fn (int $n) => in_array($n, [4, 8, 12, 16], true) ? 1 : 4))['escore'])->toBe(68.0);
});

it('UC-FPS-49 · TSK incompleta ou fora de 1 a 4 é recusada', function () {
    $p = new PontuacaoQuestionario;
    $sem17 = ukfTsk(2);
    unset($sem17['itens'][17]);

    expect(fn () => $p->pontuar('tsk', $sem17))->toThrow(RespostaInvalidaException::class)
        ->and(fn () => $p->pontuar('tsk', ukfTsk(0)))->toThrow(RespostaInvalidaException::class)
        ->and(fn () => $p->pontuar('tsk', ukfTsk(5)))->toThrow(RespostaInvalidaException::class);
});

it('UC-FPS-49 · TC6 em metros inteiros; TUG em segundos com uma casa', function () {
    $p = new PontuacaoQuestionario;

    expect($p->pontuar('tc6', ['valor' => 412])['escore'])->toBe(412.0)
        ->and($p->pontuar('tug', ['valor' => '9.84'])['escore'])->toBe(9.8)
        ->and(fn () => $p->pontuar('tc6', ['valor' => 412.5]))->toThrow(RespostaInvalidaException::class)
        ->and(fn () => $p->pontuar('tc6', ['valor' => 1500]))->toThrow(RespostaInvalidaException::class)
        ->and(fn () => $p->pontuar('tug', ['valor' => -1]))->toThrow(RespostaInvalidaException::class);
});

it('UC-FPS-49 · TSK fica atrás da licença; TC6 e TUG são testes de desempenho sem texto', function () {
    // Sem app (teste puro) nada está liberado: a TSK some; TC6 e TUG ficam.
    expect(CatalogoQuestionarios::disponivel('tsk'))->toBeFalse()
        ->and(CatalogoQuestionarios::disponivel('tc6'))->toBeTrue()
        ->and(CatalogoQuestionarios::disponivel('tug'))->toBeTrue();

    $tsk = CatalogoQuestionarios::definicao('tsk');
    expect($tsk['texto_pendente'])->toBeTrue()
        ->and(collect($tsk['itens'])->pluck('texto')->filter()->all())->toBe([])   // nenhum enunciado inventado
        ->and($tsk['licenca'])->toContain('a conferir')
        ->and(CatalogoQuestionarios::definicao('tc6')['origem'])->toBe('profissional')
        ->and(CatalogoQuestionarios::definicao('tug')['origem'])->toBe('profissional');

    // O FIQR do kit é o comum da linha: um só, sem duplicata.
    expect(array_count_values(CatalogoQuestionarios::KIT_FIBROMIALGIA)['fiqr'])->toBe(1);
});

it('UC-FPS-50 · marcos: T0 = primeira; T4 = mais perto de 28 dias (21 a 35); T12 = de 84 dias (70 a 98)', function () {
    $m = KitAvaliacao::marcos([
        ['data' => '2026-09-01', 'escore' => 60.0],  // T0
        ['data' => '2026-09-20', 'escore' => 58.0],  // 19 dias: fora do T4
        ['data' => '2026-09-27', 'escore' => 55.0],  // 26 dias: 2 do alvo
        ['data' => '2026-10-01', 'escore' => 50.0],  // 30 dias: também 2 do alvo, mais recente → fica
        ['data' => '2026-11-26', 'escore' => 41.0],  // 86 dias: T12
        ['data' => '2026-12-20', 'escore' => 30.0],  // 110 dias: fora
    ]);

    expect($m['t0'])->toBe(['data' => '2026-09-01', 'escore' => 60.0, 'dias' => 0])
        ->and($m['t4'])->toBe(['data' => '2026-10-01', 'escore' => 50.0, 'dias' => 30])
        ->and($m['t12'])->toBe(['data' => '2026-11-26', 'escore' => 41.0, 'dias' => 86]);
});

it('UC-FPS-50 · sem resposta na janela o marco fica vazio; sem resposta nenhuma, tudo vazio', function () {
    expect(KitAvaliacao::marcos([]))->toBe(['t0' => null, 't4' => null, 't12' => null]);

    $m = KitAvaliacao::marcos([['data' => '2026-09-01', 'escore' => 3.0], ['data' => '2026-09-10', 'escore' => 2.0]]);
    expect($m['t0']['escore'])->toBe(3.0)
        ->and($m['t4'])->toBeNull()
        ->and($m['t12'])->toBeNull();
});