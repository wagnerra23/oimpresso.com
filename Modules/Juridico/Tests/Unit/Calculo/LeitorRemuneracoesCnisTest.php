<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-009

use Modules\Juridico\Services\Cnis\LeitorRemuneracoesCnis;
use Modules\Juridico\Tests\Support\CalculoFixture;

/**
 * Leitura das remunerações mês a mês do extrato do CNIS FICTÍCIO (US-JURIDICO-009): empregado (várias por linha),
 * contribuinte individual (vale o salário de contribuição, não a contribuição) e soma de vínculos concomitantes.
 */
it('CALC-R1 · lê as remunerações do vínculo empregado, três por linha', function () {
    $r = (new LeitorRemuneracoesCnis())->ler(CalculoFixture::texto());
    expect($r['competencias'])->toHaveCount(260)
        ->and($r['competencias']['2005-03'])->toBe(1500.0)
        ->and($r['competencias']['2026-10'])->toBe(4650.0)
        ->and(array_key_first($r['competencias']))->toBe('2005-03');
});

it('CALC-R2 · contribuinte individual usa o salário de contribuição; vínculos concomitantes somam', function () {
    $t = implode("\n", [
        '1 100.00000.00-1 - RECOLHIMENTO Contribuinte Individual 01/01/1996 31/12/1998 PREC-MENOR-MIN',
        'Competência Data Pgto. Contribuição Salário Contribuição Indicadores',
        '01/1996 15/02/1996 20,00 100,00 PREC-MENOR-MIN',
        '2 100.00000.00-1 00.000.002/0001-00 EMPRESA FICTICIA Empregado 01/06/1995 30/06/2000 06/2000', // pii-allowlist (CNPJ sintético da fixture)
        '01/1996 1.234,56 02/1996 980,10',
    ]);
    $r = (new LeitorRemuneracoesCnis())->ler($t);
    expect($r['competencias'])->toBe(['1996-01' => 1334.56, '1996-02' => 980.1])
        ->and($r['por_vinculo'][1])->toBe(['1996-01' => 100.0])
        ->and($r['indicadores']['1996-01'])->toBe(['PREC-MENOR-MIN']);
});
