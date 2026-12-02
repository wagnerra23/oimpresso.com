<?php

declare(strict_types=1);

use Modules\Associacoes\Services\CobrancaVivaFibro;

// A tabela de preços mora em config('vivafibro') (ADR 0471): precisa do app para ler a config.
uses(Tests\TestCase::class);

it('UC-DOSSIE-02 preço pela faixa de associados ativos, anual = 10 meses e acima de 500 sob consulta', function () {
    expect(CobrancaVivaFibro::valor('associacao', 0, 'mensal'))->toBe(79.0)
        ->and(CobrancaVivaFibro::valor('associacao', 50, 'mensal'))->toBe(79.0)
        ->and(CobrancaVivaFibro::valor('associacao', 51, 'mensal'))->toBe(139.0)
        ->and(CobrancaVivaFibro::valor('associacao', 500, 'mensal'))->toBe(219.0)
        ->and(CobrancaVivaFibro::valor('premium', 120, 'mensal'))->toBe(279.0)
        ->and(CobrancaVivaFibro::valor('premium', 40, 'anual'))->toBe(1990.0)
        ->and(CobrancaVivaFibro::valor('premium', 501, 'mensal'))->toBeNull()
        ->and(CobrancaVivaFibro::faixa(501))->toBeNull();
});
