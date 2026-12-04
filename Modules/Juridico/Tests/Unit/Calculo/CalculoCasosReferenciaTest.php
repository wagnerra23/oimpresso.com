<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-009

use Modules\Direitos\Services\SimuladorLc142;
use Modules\Juridico\Services\Calculo\CalculadoraPrevidenciaria;
use Modules\Juridico\Services\Calculo\RendaMensalInicial;
use Modules\Juridico\Services\Calculo\Tabelas;

uses(Tests\TestCase::class);

/**
 * Casos de referência do cálculo previdenciário próprio (US-JURIDICO-009): resultado igual ao publicado pela fonte
 * externa de cada caso (casos-referencia.php). Fonte que erra é corrigida por dois caminhos e documentada no caso.
 * Puro: sem banco. O mesmo arquivo roda sem vendor em scripts/juridico/calculo-casos.php.
 */
function calcContexto(): array
{
    $t = new Tabelas();

    return ['tabelas' => $t, 'renda' => new RendaMensalInicial($t), 'calc' => new CalculadoraPrevidenciaria($t, new SimuladorLc142()), 'lc142' => new SimuladorLc142()];
}

dataset('calculo_casos', function () {
    foreach (require __DIR__.'/casos-referencia.php' as $caso) {
        yield $caso['id'].' · '.$caso['titulo'] => [$caso];
    }
});

it('CALC-NN · caso de referência dá o resultado da fonte', function (array $caso) {
    $obtido = ($caso['executar'])(calcContexto());
    foreach ($caso['esperado'] as $chave => $esperado) {
        expect($obtido)->toHaveKey($chave);
        if (is_float($esperado)) {
            expect(abs((float) $obtido[$chave] - $esperado))->toBeLessThanOrEqual(0.0051, "{$caso['id']} · {$chave}");
        } else {
            expect($obtido[$chave])->toBe($esperado, "{$caso['id']} · {$chave}");
        }
    }
})->with('calculo_casos');

it('CALC-00 · há pelo menos 15 casos, todos com fonte, e toda fonte corrigida explica a divergência', function () {
    $casos = require __DIR__.'/casos-referencia.php';
    expect(count($casos))->toBeGreaterThanOrEqual(15);
    foreach ($casos as $c) {
        expect($c['fonte'])->not->toBe('');
        if (isset($c['fonte_diz'])) {
            expect($c)->toHaveKey('divergencia');
        }
    }
});
