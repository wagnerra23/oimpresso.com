<?php

declare(strict_types=1);

use Modules\Associacoes\Services\PedidoDeCarteirinha;

it('UC-ASSOCI-10 avançar a etapa grava a data de hoje e mantém as anteriores', function () {
    $d = PedidoDeCarteirinha::datas([1 => '2026-11-12', 2 => '2026-11-18'], 3, '2026-12-02');
    expect($d[1])->toBe('2026-11-12')->and($d[2])->toBe('2026-11-18')->and($d[3])->toBe('2026-12-02')
        ->and($d[4])->toBeNull()->and(count($d))->toBe(6);
});

it('UC-ASSOCI-10 voltar uma etapa limpa as datas seguintes', function () {
    $d = PedidoDeCarteirinha::datas([1 => '2026-11-12', 2 => '2026-11-18', 3 => '2026-11-25'], 2, '2026-12-02');
    expect($d[2])->toBe('2026-11-18')->and($d[3])->toBeNull();
});

it('UC-AMB-08 as seis etapas da carteirinha têm título e dica para a associada', function () {
    expect(PedidoDeCarteirinha::ETAPAS)->toHaveCount(6);
    foreach (PedidoDeCarteirinha::ETAPAS as $e) {
        expect($e['titulo'])->not->toBe('')->and($e['dica'])->not->toBe('');
    }
});
