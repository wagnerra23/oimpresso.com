<?php

declare(strict_types=1);
// @covers-us US-LC-003

use Modules\Fisio\Services\Questionarios\PontuacaoQuestionario;
use Modules\LinhaCuidado\Services\Escalas\Fiqr;

/**
 * FIQR do LinhaCuidado — cálculo único da plataforma (ADR 0485 D3). Serviço PURO, roda sem banco.
 *
 * Dupla confirmação do cálculo (regra mestre de valor, proibicoes.md):
 *  (1) números esperados CONTADOS À MÃO pela regra publicada (Bennett et al. 2009, Arthritis Res
 *      Ther 11(4):R120): função = soma 1–9 ÷ 3 (0–30), impacto = soma 10–11 (0–20), sintomas =
 *      soma 12–21 ÷ 2 (0–50), total = soma (0–100);
 *  (2) equivalência com a conta que o Fisio fazia até 2026-12-03 (`PontuacaoQuestionario::fiqr`,
 *      copiada abaixo LITERALMENTE como referência) em 2.000 respostas sorteadas com semente fixa
 *      e nas 11 respostas constantes de 0 a 10 — e pelo caminho do Fisio, que agora chama este serviço.
 */
function lcFiqrItens(callable|int $valor): array
{
    $itens = [];
    for ($n = 1; $n <= 21; $n++) {
        $itens[$n] = is_callable($valor) ? $valor($n) : $valor;
    }

    return $itens;
}

/** A conta do Fisio ANTES da ADR 0485 D3, sem mudar uma vírgula (referência da equivalência). */
function lcFiqrContaAntiga(array $itens): array
{
    $funcao = array_sum(array_slice($itens, 0, 9, true)) / 3;
    $impacto = (float) array_sum(array_slice($itens, 9, 2, true));
    $sintomas = array_sum(array_slice($itens, 11, 10, true)) / 2;

    return [
        'escore' => round($funcao + $impacto + $sintomas, 2),
        'detalhe' => ['funcao' => round($funcao, 2), 'impacto' => round($impacto, 2), 'sintomas' => round($sintomas, 2)],
    ];
}

it('US-LC-003 · FIQR: limites publicados 0 e 100, com o máximo de cada domínio (30, 20, 50)', function () {
    expect((new Fiqr())->calcular(lcFiqrItens(0)))->toBe(['total' => 0.0, 'funcao' => 0.0, 'impacto' => 0.0, 'sintomas' => 0.0])
        ->and((new Fiqr())->calcular(lcFiqrItens(10)))->toBe(['total' => 100.0, 'funcao' => 30.0, 'impacto' => 20.0, 'sintomas' => 50.0]);
});

it('US-LC-003 · FIQR: pesos diferentes por domínio (÷3, ×1, ÷2), contados à mão', function () {
    // função 9×6 = 54 ÷ 3 = 18; impacto 5 + 5 = 10; sintomas 10×7 = 70 ÷ 2 = 35; total 63
    expect((new Fiqr())->calcular(lcFiqrItens(fn (int $n) => $n <= 9 ? 6 : ($n <= 11 ? 5 : 7))))
        ->toBe(['total' => 63.0, 'funcao' => 18.0, 'impacto' => 10.0, 'sintomas' => 35.0]);

    // função 1+2+…+9 = 45 ÷ 3 = 15; impacto 3 + 4 = 7; sintomas 10×1 = 10 ÷ 2 = 5; total 27
    expect((new Fiqr())->calcular(lcFiqrItens(fn (int $n) => $n <= 9 ? $n : ($n === 10 ? 3 : ($n === 11 ? 4 : 1))))['total'])
        ->toBe(27.0);

    // só o item 21 = 10 (sintomas): 10 ÷ 2 = 5; a troca de domínio muda o peso (item 1 = 10 daria 3,33)
    expect((new Fiqr())->calcular(lcFiqrItens(fn (int $n) => $n === 21 ? 10 : 0))['total'])->toBe(5.0);
});

it('US-LC-003 · FIQR: função com dízima arredonda em 2 casas (10 ÷ 3 = 3,33; 20 ÷ 3 + 0,5 = 7,17)', function () {
    expect((new Fiqr())->calcular(lcFiqrItens(fn (int $n) => $n === 1 ? 10 : 0)))
        ->toBe(['total' => 3.33, 'funcao' => 3.33, 'impacto' => 0.0, 'sintomas' => 0.0]);

    // função (10 + 10) ÷ 3 = 6,666…; sintomas 1 ÷ 2 = 0,5; total 7,1666… → 7,17
    expect((new Fiqr())->calcular(lcFiqrItens(fn (int $n) => in_array($n, [1, 2], true) ? 10 : ($n === 12 ? 1 : 0)))['total'])
        ->toBe(7.17);
});

it('US-LC-003 · FIQR: aceita a lista na ordem e a chave por número do item com o mesmo resultado', function () {
    $porChave = lcFiqrItens(fn (int $n) => $n % 11);
    expect((new Fiqr())->calcular(array_values($porChave)))->toBe((new Fiqr())->calcular($porChave));
});

it('US-LC-003 · FIQR: recusa item faltando, a mais, fora de 0–10 ou não inteiro', function (array $itens) {
    expect(fn () => (new Fiqr())->calcular($itens))->toThrow(InvalidArgumentException::class);
})->with([
    'vazio' => [[]],
    '20 itens' => [array_slice(lcFiqrItens(5), 0, 20, true)],
    'item 22' => [lcFiqrItens(5) + [22 => 5]],
    '22 na lista' => [array_merge(array_values(lcFiqrItens(5)), [5])],
    'acima de 10' => [array_replace(lcFiqrItens(5), [4 => 11])],
    'negativo' => [array_replace(lcFiqrItens(5), [4 => -1])],
    'decimal' => [array_replace(lcFiqrItens(5), [4 => 5.5])],
    'texto' => [array_replace(lcFiqrItens(5), [4 => '5'])],
]);

it('US-LC-003 · equivalência: mesmo resultado da conta antiga do Fisio em 2.011 respostas', function () {
    $fiqr = new Fiqr();
    $casos = [];
    for ($k = 0; $k <= 10; $k++) {
        $casos[] = lcFiqrItens($k);
    }
    mt_srand(20261203);
    for ($i = 0; $i < 2000; $i++) {
        $casos[] = lcFiqrItens(fn () => mt_rand(0, 10));
    }

    $divergentes = 0;
    foreach ($casos as $itens) {
        $antiga = lcFiqrContaAntiga($itens);
        $nova = $fiqr->calcular($itens);
        $igual = $nova['total'] === $antiga['escore']
            && ['funcao' => $nova['funcao'], 'impacto' => $nova['impacto'], 'sintomas' => $nova['sintomas']] === $antiga['detalhe'];
        $divergentes += $igual ? 0 : 1;
    }

    expect(count($casos))->toBe(2011)
        ->and($divergentes)->toBe(0);
});

it('US-LC-003 · equivalência pelo caminho do Fisio: PontuacaoQuestionario devolve a mesma conta de antes', function () {
    $pontuacao = new PontuacaoQuestionario();
    mt_srand(4852026);
    for ($i = 0; $i < 300; $i++) {
        $itens = lcFiqrItens(fn () => mt_rand(0, 10));
        $antiga = lcFiqrContaAntiga($itens);
        $r = $pontuacao->pontuar('fiqr', ['itens' => $itens]);

        expect($r['escore'])->toBe($antiga['escore'])
            ->and($r['detalhe'])->toBe($antiga['detalhe'])
            ->and($r['respostas'])->toBe(['itens' => $itens]);
    }
});
