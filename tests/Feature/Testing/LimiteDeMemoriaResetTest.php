<?php

declare(strict_types=1);

/**
 * Regressão da lane Financeiro (24/12/2026): `pos:generateRecurringExpense` e
 * `pos:generateSubscriptionInvoices` baixam o limite de memória para 512 MB. Com a ordem sorteada,
 * o processo dos testes já passava disso, o `ini_set` virava exceção e o `exit` da rotina
 * derrubava a lane inteira, sem nenhum teste reprovado.
 */
it('pedir limite abaixo do que já está em uso vira exceção, e com @ não', function () {
    $antes = ini_get('memory_limit');

    expect(fn () => ini_set('memory_limit', '1M'))->toThrow(ErrorException::class, 'Failed to set memory limit');
    expect(@ini_set('memory_limit', '1M'))->toBeFalse()
        ->and(ini_get('memory_limit'))->toBe($antes);
});

it('o limite que uma rotina baixou volta no teste seguinte', function () {
    $antes = ini_get('memory_limit');

    ini_set('memory_limit', '3000M');
    $this->restauraLimiteDeMemoria();

    expect(ini_get('memory_limit'))->toBe($antes);
});
