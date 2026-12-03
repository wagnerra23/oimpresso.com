<?php

declare(strict_types=1);
// @covers-us US-MED-003
// Cobre, na regra pura, UC-MEDP-06 (resources/js/Pages/Medicina/Prontuario.casos.md).

use Modules\Medicina\Services\Questionarios;

/**
 * Escore calculado do PHQ-9, GAD-7 e ISI — serviço PURO (sem DB, sem sessão), roda em qualquer lane.
 *
 * Âncora do contrato: a ESTRUTURA publicada de cada instrumento — PHQ-9 = soma de 9 itens 0–3
 * (Kroenke 2001, 0 a 27); GAD-7 = soma de 7 itens 0–3 (Spitzer 2006, 0 a 21); ISI = soma de 7 itens
 * 0–4 (Morin 2001, 0 a 28). Os números esperados abaixo saem dessas regras, contados à mão — não do
 * código. Sem faixa nem conclusão: RDC 657/2022 · ADR 0461 D8.
 */
function medQ(): Questionarios
{
    $config = require __DIR__.'/../../Config/config.php';

    return new Questionarios($config['instrumentos']);
}

it('UC-MEDP-06 · os três instrumentos e o máximo de cada um saem da estrutura publicada', function () {
    $q = medQ();
    expect($q->codigos())->toBe(['phq9', 'gad7', 'isi'])
        ->and($q->maximo('phq9'))->toBe(27)
        ->and($q->maximo('gad7'))->toBe(21)
        ->and($q->maximo('isi'))->toBe(28);
});

it('UC-MEDP-06 · o escore é a soma das respostas (contas feitas à mão)', function () {
    $q = medQ();
    // PHQ-9: 1+2+0+3+1+0+2+1+0 = 10, item 9 = 0 → sem atenção.
    expect($q->calcular('phq9', [1, 2, 0, 3, 1, 0, 2, 1, 0]))->toBe(['escore' => 10, 'maximo' => 27, 'atencao' => false, 'respostas' => [1, 2, 0, 3, 1, 0, 2, 1, 0]]);
    // GAD-7: 3×7 = 21 (teto).
    expect($q->calcular('gad7', array_fill(0, 7, 3))['escore'])->toBe(21);
    // ISI: 4+3+2+1+0+4+4 = 18; aceita a resposta vinda do formulário como texto.
    expect($q->calcular('isi', ['4', '3', '2', '1', '0', '4', '4'])['escore'])->toBe(18);
});

it('UC-MEDP-06 · item 9 do PHQ-9 pontuado marca atenção; nos outros instrumentos nunca', function () {
    $q = medQ();
    expect($q->calcular('phq9', [0, 0, 0, 0, 0, 0, 0, 0, 1])['atencao'])->toBeTrue()
        ->and($q->calcular('phq9', [3, 3, 3, 3, 3, 3, 3, 3, 0])['atencao'])->toBeFalse()
        ->and($q->calcular('gad7', array_fill(0, 7, 3))['atencao'])->toBeFalse();
});

it('UC-MEDP-06 · item faltando, fora da escala, sem número ou instrumento desconhecido é recusado', function () {
    $q = medQ();
    expect(fn () => $q->calcular('phq9', [1, 1, 1]))->toThrow(InvalidArgumentException::class, '9 itens');
    expect(fn () => $q->calcular('gad7', [0, 0, 0, 0, 0, 0, 4]))->toThrow(InvalidArgumentException::class, 'fora da escala');
    expect(fn () => $q->calcular('isi', [0, 0, 0, 0, 0, 0, 5]))->toThrow(InvalidArgumentException::class, 'fora da escala');
    expect(fn () => $q->calcular('gad7', [0, 0, 0, 0, 0, 0, 'x']))->toThrow(InvalidArgumentException::class, 'sem resposta');
    expect(fn () => $q->calcular('fiqr', []))->toThrow(InvalidArgumentException::class, 'desconhecido');
});

it('UC-MEDP-06 · WPI e SSS não são calculados no Medicina (núcleo regulado do DiagnosticoFibro, ADR 0458 D7)', function () {
    expect(medQ()->codigos())->not->toContain('wpi')->not->toContain('sss')->not->toContain('acr2016');
});
