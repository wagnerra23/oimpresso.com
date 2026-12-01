<?php

declare(strict_types=1);

use App\Services\Sells\VendaPreenchida;

/**
 * @covers-us US-SELL-080
 *
 * Regras puras da venda pré-preenchida (sem banco): o que liga o pré-preenchimento, o que
 * vale como id, quantidade e origem. O lado com banco (Tier 0, preço, gravação da origem)
 * está em tests/Feature/Sells/VendaPreenchidaContratoTest.php.
 */
it('UC-SPRE-01 · sem nenhum parâmetro do pré-preenchimento a tela fica a de sempre', function () {
    expect(VendaPreenchida::temParametros([]))->toBeFalse();
    expect(VendaPreenchida::temParametros(['sale_type' => 'sales_order', 'sub_type' => 'repair']))->toBeFalse();
    expect(VendaPreenchida::temParametros(['contact_id' => '']))->toBeFalse();
    expect(VendaPreenchida::temParametros(['contact_id' => '5']))->toBeTrue();
    expect(VendaPreenchida::temParametros(['origem' => 'fisio_pacote:1']))->toBeTrue();
});

it('UC-SPRE-05 · só id inteiro positivo vale; o resto é ignorado', function () {
    expect(VendaPreenchida::idPositivo('42'))->toBe(42);
    expect(VendaPreenchida::idPositivo(7))->toBe(7);
    foreach (['', '0', '-1', 'abc', '1.5', '1 OR 1=1', '0042', null, [], 0, -3] as $bruto) {
        expect(VendaPreenchida::idPositivo($bruto))->toBeNull();
    }
});

it('UC-SPRE-02 · quantidade do link: vazia ou inválida vira 1, aceita vírgula, tem teto', function () {
    expect(VendaPreenchida::quantidade(null))->toBe(1.0);
    expect(VendaPreenchida::quantidade(''))->toBe(1.0);
    expect(VendaPreenchida::quantidade('abc'))->toBe(1.0);
    expect(VendaPreenchida::quantidade('0'))->toBe(1.0);
    expect(VendaPreenchida::quantidade('-2'))->toBe(1.0);
    expect(VendaPreenchida::quantidade('3'))->toBe(3.0);
    expect(VendaPreenchida::quantidade('2,5'))->toBe(2.5);
    expect(VendaPreenchida::quantidade('2.5'))->toBe(2.5);
    expect(VendaPreenchida::quantidade('1e9'))->toBe(1.0);
    expect(VendaPreenchida::quantidade('999999'))->toBe(VendaPreenchida::QTD_MAX);
});

it('UC-SPRE-06 · origem só no formato <modulo>:<id>', function () {
    expect(VendaPreenchida::origem('fisio_pacote:12'))->toBe('fisio_pacote:12');
    expect(VendaPreenchida::origem(' fisio_pacote:12 '))->toBe('fisio_pacote:12');
    foreach (['', 'fisio_pacote', 'fisio_pacote:', 'fisio_pacote:0', 'Fisio:1', ':1', '1x:2',
        "fisio_pacote:12'; drop table x", 'fisio_pacote:12:3', '<script>:1', null, 12] as $bruto) {
        expect(VendaPreenchida::origem($bruto))->toBeNull();
    }
});
