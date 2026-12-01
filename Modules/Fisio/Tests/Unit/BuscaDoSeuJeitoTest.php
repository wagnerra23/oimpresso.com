<?php

declare(strict_types=1);
// @covers-us US-FISIO-072
// Cobre, na regra pura, UC-FBI-14 (Fisio/Biblioteca/Index.casos.md).

use Modules\Fisio\Services\BuscaDoSeuJeito;

/**
 * "Buscar do seu jeito" — regra PURA (sem banco, sem TestCase). A frase vira termos do vocabulário
 * fechado da biblioteca; o que sobra é texto. Âncora: protótipo `BuscaBiblioteca.dc.html` e o DoD
 * da US-FISIO-072 ("Entendi assim", "Apareceu porque", ordem = termos que batem, depois nome).
 */
const BSJ_POSICOES = ['deitado_costas' => 'Deitado de costas', 'deitado_lado' => 'Deitado de lado', 'em_pe' => 'Em pé'];
const BSJ_EQUIP = ['nenhum' => 'Nenhum', 'cadeira' => 'Cadeira', 'elastico' => 'Elástico ou faixa'];
const BSJ_REGIOES = ['joelho', 'lombar', 'quadril'];

function bsjLer(string $q): array
{
    return (new BuscaDoSeuJeito)->interpretar($q, BSJ_REGIOES, BSJ_POSICOES, BSJ_EQUIP);
}

it('UC-FBI-14 · "glúteo médio deitado de lado sem material" vira texto + posição + sem material', function () {
    $r = bsjLer('glúteo médio deitado de lado sem material');

    expect($r['interpretou'])->toBeTrue()
        ->and(array_column($r['termos'], 'tipo'))->toBe(['texto', 'equipamento', 'posicao'])
        ->and($r['termos'][0]['rotulo'])->toBe('glúteo médio')
        ->and($r['termos'][0]['valor'])->toBe('gluteo medio')
        ->and($r['termos'][1]['valor'])->toBe('nenhum')
        ->and($r['termos'][2]['valor'])->toBe('deitado_lado');
});

it('UC-FBI-14 · região, sinônimo curto de posição e material do vocabulário fechado', function () {
    $r = bsjLer('joelho em pé com cadeira');

    expect(array_column($r['termos'], 'valor'))->toBe(['em_pe', 'cadeira', 'joelho'])
        ->and($r['interpretou'])->toBeTrue();
});

it('UC-FBI-14 · frase só de texto não é "do seu jeito" (cai na busca por nome)', function () {
    expect(bsjLer('ponte glútea')['interpretou'])->toBeFalse();
});

it('UC-FBI-14 · ordena por quantos termos batem, depois nome; quem não bate nenhum fica de fora', function () {
    $termos = bsjLer('glúteo médio deitado de lado sem material')['termos'];
    $lista = [
        ['name' => 'Ponte', 'region' => 'quadril', 'pose' => 'deitado_costas', 'equipment' => ['nenhum'], 'synonyms' => [], 'steps' => []],
        ['name' => 'Ostra', 'region' => 'quadril', 'pose' => 'deitado_lado', 'equipment' => ['nenhum'], 'synonyms' => ['glúteo médio'], 'steps' => []],
        ['name' => 'Abdução', 'region' => 'quadril', 'pose' => 'deitado_lado', 'equipment' => ['nenhum'], 'synonyms' => [], 'steps' => ['Fortalece o glúteo médio']],
        ['name' => 'Agachamento', 'region' => 'joelho', 'pose' => 'em_pe', 'equipment' => ['cadeira'], 'synonyms' => [], 'steps' => []],
    ];

    $saida = (new BuscaDoSeuJeito)->ordenar($lista, $termos);

    expect(array_column($saida, 'name'))->toBe(['Abdução', 'Ostra', 'Ponte'])
        ->and($saida[0]['motivos'])->toBe(['glúteo médio', 'Sem material', 'Deitado de lado'])
        ->and($saida[2]['motivos'])->toBe(['Sem material']);
});
