<?php

declare(strict_types=1);

use App\Services\Sells\ValoresAParteDaVenda;
use App\Transaction;

/** UC-VSHOW-32 · o que soma no total da venda sem ser produto. */
function vendaCom(array $atributos): Transaction
{
    return (new Transaction())->forceFill($atributos);
}

it('UC-VSHOW-32 · lista a mão de obra e o serviço de terceiro na ordem em que foram gravados', function () {
    $lista = ValoresAParteDaVenda::de(vendaCom([
        'additional_expense_key_1' => 'Mão de obra da OS', 'additional_expense_value_1' => '100.0000',
        'additional_expense_key_2' => 'Peças sem cadastro da OS', 'additional_expense_value_2' => '270.0000',
        'additional_expense_key_3' => null, 'additional_expense_value_3' => '0.0000',
    ]));
    expect($lista)->toBe([['nome' => 'Mão de obra da OS', 'valor' => 100.0], ['nome' => 'Peças sem cadastro da OS', 'valor' => 270.0]]);
});

it('UC-VSHOW-32 · venda comum não ganha linha, e valor sem nome não some', function () {
    expect(ValoresAParteDaVenda::de(vendaCom([])))->toBe([])
        ->and(ValoresAParteDaVenda::de(vendaCom(['additional_expense_key_4' => ' ', 'additional_expense_value_4' => 5])))->toBe([['nome' => 'Outro valor', 'valor' => 5.0]]);
});
