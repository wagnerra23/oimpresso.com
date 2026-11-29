<?php

declare(strict_types=1);
// @covers-us US-DFIB-006

use Modules\DiagnosticoFibro\Core\CalculoAcr2016;
use Modules\DiagnosticoFibro\Core\EntradaInvalida;
use Modules\DiagnosticoFibro\Core\VersaoNucleo;

/** Contrato de entrada e saída do núcleo (ADR 0458 D3, D5). Puro: sem DB nem TestCase. */
function dfibZeros(): array
{
    return array_fill_keys(range(1, 26), 0);
}

it('US-DFIB-006 · item faltando lança exceção de contrato', function () {
    $itens = dfibZeros();
    unset($itens[12]);
    expect(fn () => (new CalculoAcr2016)->calcular($itens))->toThrow(EntradaInvalida::class);
});

it('US-DFIB-006 · valor fora da faixa lança exceção de contrato', function (int $item, int $valor) {
    expect(fn () => (new CalculoAcr2016)->calcular(array_replace(dfibZeros(), [$item => $valor])))
        ->toThrow(EntradaInvalida::class);
})->with([[1, 2], [22, 4], [25, 2], [26, 2], [10, -1]]);

it('US-DFIB-006 · a saída traz a versão do núcleo e todos os campos do contrato', function () {
    $saida = (new CalculoAcr2016)->calcular(dfibZeros())->paraArray();
    expect(array_keys($saida))->toBe([
        'versao', 'wpi', 'sss', 'regioes_com_dor', 'regioes',
        'criterio_wpi_sss', 'dor_generalizada', 'sintomas_3_meses', 'criterios_acr2016_atendidos',
    ])->and($saida['versao'])->toBe(VersaoNucleo::VERSAO);
});

it('US-DFIB-006 · a versão é SemVer e o config do módulo lê a constante única', function () {
    expect(VersaoNucleo::VERSAO)->toMatch('/^\d+\.\d+\.\d+$/');
    $config = require __DIR__.'/../../Config/config.php';
    expect($config['versao_algoritmo'])->toBe(VersaoNucleo::VERSAO);
});
