<?php

declare(strict_types=1);
// @covers-us US-FISIO-081
// Cobre, na regra pura, UC-FPS-51 (Fisio/Pacientes/Show.casos.md).

use Modules\Fisio\Services\Prontuario\CifDorGeneralizada;

/**
 * Qualificadores CIF da avaliação (US-FISIO-081): só categorias do Brief ICF Core Set de dor
 * generalizada; qualificador genérico 0–4, 8 e 9; facilitador (+1 a +4) só em fator ambiental.
 */
it('UC-FPS-51 · aceita categoria do core set com qualificador válido e normaliza', function () {
    [$cif, $erros] = CifDorGeneralizada::normalizar([
        ['codigo' => 'b280', 'qualificador' => '3'],
        ['codigo' => 'd450', 'qualificador' => 2],
        ['codigo' => 'e355', 'qualificador' => '+2'],
    ]);

    expect($erros)->toBe([])
        ->and($cif)->toBe([
            ['codigo' => 'b280', 'qualificador' => '3'],
            ['codigo' => 'd450', 'qualificador' => '2'],
            ['codigo' => 'e355', 'qualificador' => '+2'],
        ])
        ->and(CifDorGeneralizada::legivel($cif))->toBe('b280 Sensação de dor: 3 (grave); d450 Andar: 2 (moderada); e355 Profissionais da saúde: +2 (facilitador moderado)');
});

it('UC-FPS-51 · recusa código fora da lista, repetido, qualificador inválido e facilitador fora de "e"', function () {
    [, $erros] = CifDorGeneralizada::normalizar([
        ['codigo' => 'b999', 'qualificador' => '1'],
        ['codigo' => 'b280', 'qualificador' => '5'],
        ['codigo' => 'b134', 'qualificador' => '+1'],
        ['codigo' => 'd450', 'qualificador' => '1'],
        ['codigo' => 'd450', 'qualificador' => '2'],
    ]);

    expect(array_keys($erros))->toBe(['body.cif.0.codigo', 'body.cif.1.qualificador', 'body.cif.2.qualificador', 'body.cif.4.codigo']);
    expect(CifDorGeneralizada::normalizar(['b280' => '3'])[1])->toHaveKey('body.cif')
        ->and(CifDorGeneralizada::normalizar(null))->toBe([[], []]);
});

it('UC-FPS-51 · catálogo diz o componente e os qualificadores de cada categoria', function () {
    $cat = collect(CifDorGeneralizada::catalogo())->keyBy('codigo');

    expect($cat['b280']['componente'])->toBe('Funções do corpo')
        ->and($cat['d450']['componente'])->toBe('Atividades e participação')
        ->and($cat['e1101']['qualificadores'])->toContain('+4')
        ->and($cat['b280']['qualificadores'])->not->toContain('+1');
});