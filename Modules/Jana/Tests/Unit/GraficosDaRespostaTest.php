<?php

declare(strict_types=1);

// @covers-uc UC-JUNICA-74 — o gráfico da resposta sai só do resultado da ferramenta, conferido no formato.

use Modules\Jana\Services\Ai\GraficosDaResposta;

$json = fn (array $r): string => json_encode($r, JSON_THROW_ON_ERROR);
$serie = fn (int $n): array => array_map(fn (int $i) => ['rotulo' => sprintf('%02d/12', $i + 1), 'valor' => $i * 10], range(0, $n - 1));

it('UC-JUNICA-74: lê o gráfico da chave `grafico` e arredonda os valores a centavos', function () use ($json) {
    $g = GraficosDaResposta::doResultado($json(['ok' => true, 'grafico' => ['titulo' => 'Saldo previsto, dia a dia',
        'serie' => [['rotulo' => '14/12', 'valor' => 130.004], ['rotulo' => '15/12', 'valor' => '10.5']]]]));

    expect($g)->toBe([['titulo' => 'Saldo previsto, dia a dia', 'serie' => [
        ['rotulo' => '14/12', 'valor' => 130.0], ['rotulo' => '15/12', 'valor' => 10.5],
    ]]]);
});

it('UC-JUNICA-74: sem gráfico, com formato errado ou com um ponto só, não há gráfico', function () use ($json) {
    expect(GraficosDaResposta::doResultado(null))->toBe([])
        ->and(GraficosDaResposta::doResultado('não é json'))->toBe([])
        ->and(GraficosDaResposta::doResultado($json(['ok' => true])))->toBe([])
        ->and(GraficosDaResposta::doResultado($json(['grafico' => ['titulo' => 'X', 'serie' => [['rotulo' => 'a', 'valor' => 1]]]])))->toBe([])
        ->and(GraficosDaResposta::doResultado($json(['grafico' => ['titulo' => 'X', 'serie' => [['rotulo' => 'a', 'valor' => 'muito'], ['rotulo' => 'b', 'valor' => 2]]]])))->toBe([])
        ->and(GraficosDaResposta::doResultado($json(['grafico' => ['serie' => [['rotulo' => 'a', 'valor' => 1], ['rotulo' => 'b', 'valor' => 2]]]])))->toBe([]);
});

it('UC-JUNICA-74: no máximo 31 pontos por gráfico e 2 gráficos por resposta, sem repetir', function () use ($json, $serie) {
    $um = GraficosDaResposta::doResultado($json(['grafico' => ['titulo' => 'A', 'serie' => $serie(40)]]));
    $dois = GraficosDaResposta::doResultado($json(['grafico' => ['titulo' => 'B', 'serie' => $serie(3)]]));
    $tres = GraficosDaResposta::doResultado($json(['grafico' => ['titulo' => 'C', 'serie' => $serie(3)]]));

    expect($um[0]['serie'])->toHaveCount(GraficosDaResposta::PONTOS)
        ->and(GraficosDaResposta::juntar(GraficosDaResposta::juntar($um, $um), $dois))->toBe([...$um, ...$dois])
        ->and(GraficosDaResposta::juntar([...$um, ...$dois], $tres))->toBe([...$um, ...$dois]);
});
