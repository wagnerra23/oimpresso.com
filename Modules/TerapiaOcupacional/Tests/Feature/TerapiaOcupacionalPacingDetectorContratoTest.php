<?php

declare(strict_types=1);
// @covers-us US-TO-004

use Modules\TerapiaOcupacional\Services\Pacing\DetectorPicoQueda as D;
use Modules\TerapiaOcupacional\Services\Pacing\DiarioDePacing;

uses(Tests\TestCase::class);

/**
 * Pico de atividade seguido de queda (US-TO-004) — serviço PURO, roda em qualquer driver. Regra padrão:
 * pico = blocos acima da cota × 1,5; queda = no dia seguinte a energia cai 3 pontos ou a dor sobe 3.
 */
const TO_REGRA = ['pico_fator' => 1.5, 'queda_energia' => 3.0, 'subida_dor' => 3.0];

it('US-TO-004 · agrega o dia: soma os blocos e tira a média de energia e dor', function () {
    expect(D::agregado([]))->toBeNull()
        ->and(D::agregado([['energia' => 7, 'dor' => 3, 'blocos' => 3], ['energia' => 6, 'dor' => 4, 'blocos' => 2], ['energia' => 4, 'dor' => 4, 'blocos' => 2]]))
        ->toBe(['blocos' => 7, 'energia' => 5.7, 'dor' => 3.7]);
});

it('US-TO-004 · pico seguido de queda dispara; só pico, só queda ou sem cota não', function () {
    $pico = ['blocos' => 7, 'energia' => 7.0, 'dor' => 3.0];
    $queda = ['blocos' => 1, 'energia' => 4.0, 'dor' => 3.0];
    $dorSobe = ['blocos' => 1, 'energia' => 6.0, 'dor' => 6.0];
    $estavel = ['blocos' => 3, 'energia' => 6.0, 'dor' => 4.0];

    expect(D::houve($pico, $queda, 4, TO_REGRA))->toBeTrue()          // 7 > 6 e energia 7 → 4
        ->and(D::houve($pico, $dorSobe, 4, TO_REGRA))->toBeTrue()     // dor 3 → 6
        ->and(D::houve($pico, $estavel, 4, TO_REGRA))->toBeFalse()    // pico sem queda
        ->and(D::houve(['blocos' => 6, 'energia' => 7.0, 'dor' => 3.0], $queda, 4, TO_REGRA))->toBeFalse() // 6 não passa de 6
        ->and(D::houve($pico, $queda, null, TO_REGRA))->toBeFalse()   // sem cota combinada
        ->and(D::houve($pico, null, 4, TO_REGRA))->toBeFalse();       // dia seguinte sem lançamento
});

it('US-TO-004 · o aviso do WhatsApp lembra o combinado, sem diagnóstico nem conduta nova', function () {
    $texto = DiarioDePacing::mensagem('Ana', 'Clínica Fixture');
    expect($texto)->toContain('Ana')->toContain('cota combinada')->toContain('Clínica Fixture')
        ->and(mb_strtolower($texto))->not->toContain('diagnóstico')->not->toContain('remédio')->not->toContain('medicamento');
});