<?php

declare(strict_types=1);
// @covers-us US-DIREITOS-005

use Modules\Direitos\Services\SimuladorLc142;

uses(Tests\TestCase::class);

/**
 * Simulador da LC 142 — serviço PURO (US-DIREITOS-005). Sem banco: roda em qualquer driver.
 * Conta só TEMPO pelos 3 graus e pelo caminho por idade; nunca valor. Casos de borda: exatamente no
 * requisito, um mês a menos, conversão do período sem deficiência arredondada para baixo, idade sem
 * contribuição suficiente, entradas inválidas.
 */
function drSim(string $sexo, array $periodos, ?int $idade = null): array
{
    return app(SimuladorLc142::class)->simular($sexo, $periodos, $idade);
}

function drGrau(array $r, string $grau): array
{
    return collect($r['graus'])->firstWhere('grau', $grau);
}

it('US-DIREITOS-005 · requisitos da LC 142 nos 3 graus: homem 25/29/33 e mulher 20/24/28 anos', function () {
    $h = drSim('M', []);
    $m = drSim('F', []);
    expect(array_column($h['graus'], 'requisito_meses', 'grau'))->toBe(['grave' => 300, 'moderada' => 348, 'leve' => 396])
        ->and(array_column($m['graus'], 'requisito_meses', 'grau'))->toBe(['grave' => 240, 'moderada' => 288, 'leve' => 336])
        ->and($h['idade']['idade_minima'])->toBe(60)
        ->and($m['idade']['idade_minima'])->toBe(55)
        ->and($h['idade']['requisito_meses'])->toBe(180);
});

it('US-DIREITOS-005 · borda: exatamente no requisito atinge; um mês a menos falta 1', function () {
    $exato = drSim('F', [['meses' => 240, 'deficiencia' => true]]);
    expect(drGrau($exato, 'grave'))->toMatchArray(['apurado_meses' => 240, 'falta_meses' => 0, 'atingido' => true])
        ->and(drGrau($exato, 'moderada'))->toMatchArray(['falta_meses' => 48, 'atingido' => false]);

    $menos = drSim('F', [['meses' => 239, 'deficiencia' => true]]);
    expect(drGrau($menos, 'grave'))->toMatchArray(['falta_meses' => 1, 'atingido' => false]);

    $varios = drSim('M', [['meses' => 200, 'deficiencia' => true], ['meses' => '100', 'deficiencia' => '1']]);
    expect(drGrau($varios, 'grave'))->toMatchArray(['apurado_meses' => 300, 'atingido' => true])
        ->and($varios['meses_com_deficiencia'])->toBe(300);
});

it('US-DIREITOS-005 · período sem deficiência entra convertido pelo fator do grau, arredondado para baixo', function () {
    // Mulher, 10 anos sem deficiência: grave 120×0,67 = 80,4 → 80; moderada ×0,80 = 96; leve ×0,93 = 111,6 → 111.
    $r = drSim('F', [['meses' => 120, 'deficiencia' => false]]);
    expect(array_column($r['graus'], 'convertido_meses', 'grau'))->toBe(['grave' => 80, 'moderada' => 96, 'leve' => 111])
        ->and($r['meses_com_deficiencia'])->toBe(0)
        ->and($r['meses_sem_deficiencia'])->toBe(120);

    // Homem, 13 meses sem deficiência: 9,23 → 9; 10,79 → 10; 12,22 → 12.
    $h = drSim('M', [['meses' => 13, 'deficiencia' => false], ['meses' => 0, 'deficiencia' => true]]);
    expect(array_column($h['graus'], 'convertido_meses', 'grau'))->toBe(['grave' => 9, 'moderada' => 10, 'leve' => 12]);

    // Misto: 200 com deficiência + 60 sem (×0,67 = 40,2 → 40) = 240 → mulher grave atinge.
    expect(drGrau(drSim('F', [['meses' => 200, 'deficiencia' => true], ['meses' => 60, 'deficiencia' => false]]), 'grave'))
        ->toMatchArray(['apurado_meses' => 240, 'atingido' => true]);
});

it('US-DIREITOS-005 · por idade: idade mínima e 15 anos COM deficiência; tempo sem deficiência não conta', function () {
    $ok = drSim('F', [['meses' => 180, 'deficiencia' => true]], 55);
    expect($ok['idade'])->toMatchArray(['atingido' => true, 'falta_meses' => 0, 'falta_anos_idade' => 0]);

    $jovem = drSim('F', [['meses' => 180, 'deficiencia' => true]], 54);
    expect($jovem['idade'])->toMatchArray(['atingido' => false, 'falta_anos_idade' => 1]);

    // 400 meses sem deficiência e 179 com: falta 1 mês de contribuição como PcD, mesmo com idade.
    $semDef = drSim('M', [['meses' => 400, 'deficiencia' => false], ['meses' => 179, 'deficiencia' => true]], 61);
    expect($semDef['idade'])->toMatchArray(['atingido' => false, 'falta_meses' => 1, 'meses_com_deficiencia' => 179]);

    // Sem idade informada, o caminho por idade fica em aberto (null), não em "não".
    expect(drSim('M', [])['idade']['atingido'])->toBeNull();
});

it('US-DIREITOS-005 · nunca calcula valor de benefício e sempre traz o aviso', function () {
    $r = drSim('M', [['meses' => 300, 'deficiencia' => true]], 60);
    $chaves = json_encode(array_keys($r)).json_encode(array_keys($r['graus'][0])).json_encode(array_keys($r['idade']));
    foreach (['valor', 'renda', 'salario', 'beneficio', 'reais', 'rmi'] as $proibido) {
        expect(mb_strtolower($chaves))->not->toContain($proibido);
    }
    expect($r['aviso'])->toContain('não parecer')->toContain('Não é parecer jurídico')
        ->and(json_encode($r))->not->toMatch('/R\$\s?\d/');
});

it('US-DIREITOS-005 · recusa entrada inválida: sexo, meses negativos, fracionados ou acima do teto, deficiência sem resposta, idade fora', function () {
    expect(fn () => drSim('X', []))->toThrow(InvalidArgumentException::class);
    expect(fn () => drSim('F', [['meses' => -1, 'deficiencia' => true]]))->toThrow(InvalidArgumentException::class);
    expect(fn () => drSim('F', [['meses' => 1.5, 'deficiencia' => true]]))->toThrow(InvalidArgumentException::class);
    expect(fn () => drSim('F', [['meses' => 601, 'deficiencia' => true]]))->toThrow(InvalidArgumentException::class);
    expect(fn () => drSim('F', [['meses' => 10, 'deficiencia' => 'talvez']]))->toThrow(InvalidArgumentException::class);
    expect(fn () => drSim('F', [['meses' => 10]]))->toThrow(InvalidArgumentException::class);
    expect(fn () => drSim('F', [], 121))->toThrow(InvalidArgumentException::class);
    // Minúscula é aceita (normaliza).
    expect(drSim('f', [])['graus'][0]['requisito_meses'])->toBe(240);
});
