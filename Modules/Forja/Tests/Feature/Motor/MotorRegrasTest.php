<?php

declare(strict_types=1);

use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\Regras;

/**
 * Regras puras do motor de decisão (ADR 0496 item 2): a mesma entrada dá sempre
 * a mesma nota. Sem banco, sem relógio, sem IA.
 */
function candidataTeste(string $chave, float $rs, float $urgencia = 1.0, bool $prazoCurto = false): Candidata
{
    $c = new Candidata('caixa', 'cobrar_cliente', 'cobrar_cliente:0-30', $chave, 'Cobrar '.$chave, $rs, $urgencia, 3, 0.1, $prazoCurto);
    $c->pontuacao = Regras::pontuacao($rs, 0.5, $urgencia, 3, 0.1);

    return $c;
}

it('chance começa neutra e aprende com o histórico (Laplace)', function () {
    expect(Regras::chance(0, 0))->toBe(0.5);
    expect(Regras::chance(8, 10))->toBe(0.75);
    expect(Regras::chance(0, 10))->toBe(1 / 12);
});

it('nota = R$ × chance × urgência ÷ minutos × (1 − risco)', function () {
    expect(Regras::pontuacao(3000.0, 0.5, 1.3, 3, 0.1))->toBe(round(3000 * 0.5 * 1.3 / 3 * 0.9, 4));
});

it('grupo de controle é estável e fica perto de 10%', function () {
    $controle = 0;
    for ($i = 1; $i <= 2000; $i++) {
        $g = Regras::grupo(1, 'cliente:'.$i, 10);
        expect(Regras::grupo(1, 'cliente:'.$i, 10))->toBe($g);
        $controle += $g === 'controle' ? 1 : 0;
    }
    expect($controle)->toBeGreaterThan(140)->toBeLessThan(260);
});

it('limiar de aviso é o maior entre o piso fixo e 3% do faturamento', function () {
    expect(Regras::limiar(10000.0, 2000.0, 0.03))->toBe(2000.0);
    expect(Regras::limiar(200000.0, 2000.0, 0.03))->toBe(6000.0);
    expect(Regras::limiar(200000.0, 2000.0, 0.03, 1500.0))->toBe(1500.0);
});

it('urgência e faixa seguem os dias de atraso', function () {
    expect(Regras::urgenciaPorAtraso(5))->toBe(1.0);
    expect(Regras::urgenciaPorAtraso(45))->toBe(1.6);
    expect(Regras::urgenciaPorAtraso(200))->toBe(0.8);
    expect(Regras::faixaAtraso(30))->toBe('0-30');
    expect(Regras::faixaAtraso(91))->toBe('90+');
});

it('ordena por nota e desempata pela chave, sempre igual', function () {
    $a = candidataTeste('b', 1000.0);
    $b = candidataTeste('a', 1000.0);
    $c = candidataTeste('c', 5000.0);
    $ordem = array_map(fn (Candidata $x) => $x->chave, Regras::ordenar([$a, $b, $c]));
    expect($ordem)->toBe(['c', 'a', 'b']);
});

it('aviso: no máximo 2 na hora, 3 no resumo, controle nunca avisa', function () {
    $lista = [];
    foreach (range(1, 8) as $i) {
        $lista[] = candidataTeste('k'.$i, 10000.0 - $i, 1.0, true);
    }
    $lista[1]->grupo = 'controle';
    Regras::classificarAvisos($lista, 2000.0, 0, 2, 3);
    $avisos = array_map(fn (Candidata $x) => $x->aviso, $lista);
    expect($avisos)->toBe(['imediato', null, 'imediato', 'resumo', 'resumo', 'resumo', 'lista', 'lista']);
});

it('desvio só acusa com base de 4 pontos ou mais', function () {
    expect(Regras::desvioHistorico(5000.0, [1000.0, 1100.0])['base'])->toBeFalse();
    $r = Regras::desvioHistorico(5000.0, [1000.0, 1100.0, 900.0, 1000.0]);
    expect($r['base'])->toBeTrue();
    expect($r['anormal'])->toBeTrue();
});

it('farol: até −5% verde, até −15% amarelo, pior vermelho', function () {
    expect(Regras::farol(97.0, 100.0))->toBe('verde');
    expect(Regras::farol(90.0, 100.0))->toBe('amarelo');
    expect(Regras::farol(80.0, 100.0))->toBe('vermelho');
    expect(Regras::farol(10.0, 0.0))->toBe('sem_meta');
});
