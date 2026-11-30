<?php

declare(strict_types=1);
// @covers-us US-DFIB-007

use Modules\DiagnosticoFibro\Core\CalculoAcr2016;
use Modules\DiagnosticoFibro\Core\EntradaInvalida;

/**
 * Suíte de casos de referência congelada do núcleo (ADR 0458 D5). Saída idêntica em todos = sem
 * mudança clínica. Os casos e a regra de onde saem os esperados estão em casos-referencia-acr2016.php.
 * Puro (sem DB nem TestCase): o veredito é a lane verticais-pest.
 *
 * A comparação caso a caso com o cálculo legado do Fisio saiu com a US-DFIB-014, que removeu o cálculo
 * de lá; os casos que o Fisio cobria (UC-FPS-41) seguem aqui, marcados "FPS-41".
 */
function dfibCasos(): array
{
    return require __DIR__.'/casos-referencia-acr2016.php';
}

/** [áreas, fadiga, sono, cognição, [cefaleia, abdome, depressão], ≥3 meses] → itens 1–26 */
function dfibItens(array $areas, int $fadiga, int $sono, int $cognicao, array $sim6m, int $tresMeses): array
{
    $itens = [];
    for ($n = 1; $n <= 19; $n++) {
        $itens[$n] = in_array($n, $areas, true) ? 1 : 0;
    }
    [$itens[20], $itens[21], $itens[22]] = [$fadiga, $sono, $cognicao];
    foreach ([23, 24, 25] as $i => $n) {
        $itens[$n] = $sim6m[$i] ?? 0;
    }
    $itens[26] = $tresMeses;

    return $itens;
}

it('US-DFIB-007 · o arquivo de casos não mudou sem atualizar o hash registrado no núcleo', function () {
    $atual = hash('sha256', str_replace("\r\n", "\n", (string) file_get_contents(__DIR__.'/casos-referencia-acr2016.php')));
    $registrado = trim((string) file_get_contents(__DIR__.'/../../Core/CASOS-REFERENCIA.sha256'));
    expect($atual)->toBe($registrado);
});

it('US-DFIB-007 · caso de referência dá a saída esperada', function (array $entrada, array $esperado) {
    $r = (new CalculoAcr2016)->calcular(dfibItens(...$entrada));
    [$wpi, $sss, $regioes, $limiar, $generalizada, $duracao, $atende] = $esperado;
    expect($r->wpi)->toBe($wpi)
        ->and($r->sss)->toBe($sss)
        ->and($r->regioes)->toBe($regioes)
        ->and($r->criterioWpiSss)->toBe($limiar)
        ->and($r->dorGeneralizada)->toBe($generalizada)
        ->and($r->sintomas3Meses)->toBe($duracao)
        ->and($r->criteriosAtendidos)->toBe($atende);
})->with(fn () => dfibCasos()['validos']);

it('US-DFIB-007 · entrada inválida é recusada apontando o item', function (array $troca, string $campo) {
    $itens = dfibItens([], 0, 0, 0, [], 1);
    foreach ($troca as $n => $v) {
        if ($v === null) {
            unset($itens[$n]);
        } else {
            $itens[$n] = $v;
        }
    }
    try {
        (new CalculoAcr2016)->calcular($itens);
        $this->fail('esperava EntradaInvalida');
    } catch (EntradaInvalida $e) {
        expect($e->campo)->toBe($campo);
    }
})->with(fn () => dfibCasos()['invalidos']);
