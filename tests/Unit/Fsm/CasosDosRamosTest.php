<?php

declare(strict_types=1);

use App\Domain\Fsm\Modelos\CasosDoPrototipo;
use App\Domain\Fsm\Modelos\CasosDosRamos;
use App\Domain\Fsm\Modelos\CatalogoModelos;

/**
 * UC-FLXT-26 — o estado do caso de ramo sai do teste: caso sem prova viva não fica na tela.
 *
 * @see resources/js/Pages/Fluxos/Index.casos.md
 */
function ramosRaiz(): string
{
    return dirname(__DIR__, 3) . '/';
}

/** Nomes dos testes do arquivo que contêm o trecho. */
function ramosTestesCom(string $arquivo, string $trecho): array
{
    $fonte = is_file(ramosRaiz() . $arquivo) ? (string) file_get_contents(ramosRaiz() . $arquivo) : '';
    preg_match_all("/\b(?:it|test)\(\s*'((?:[^'\\\\]|\\\\.)*)'/", $fonte, $m);

    return array_values(array_filter($m[1], fn (string $nome) => str_contains($nome, $trecho)));
}

it('UC-FLXT-26 · todo caso de ramo tem teste que existe, com o nome citado, fora de quarentena', function () {
    $quarentena = '';
    foreach (glob(ramosRaiz() . '.github/*quarantine.list') ?: [] as $lista) {
        $quarentena .= implode("\n", preg_grep('/^\s*#/', file($lista) ?: [], PREG_GREP_INVERT)) . "\n";
    }
    expect($quarentena)->not->toBe('');

    $sem = [];
    foreach (CasosDosRamos::CASOS as $id => $c) {
        if ($c[7] === []) {
            $sem[] = "{$id}: sem prova";
        }
        foreach ($c[7] as [$arquivo, $trecho]) {
            if (ramosTestesCom($arquivo, $trecho) === []) {
                $sem[] = "{$id}: {$arquivo} não tem teste com \"{$trecho}\"";
            }
            if (str_contains($quarentena, $arquivo)) {
                $sem[] = "{$id}: {$arquivo} está em quarentena";
            }
        }
    }
    expect($sem)->toBe([])
        // Controle: o leitor recusa arquivo e trecho que não existem.
        ->and(ramosTestesCom('tests/Unit/Fsm/NaoExiste.php', 'UC'))->toBe([])
        ->and(ramosTestesCom('tests/Unit/Fsm/CasosDosRamosTest.php', 'UC-INEXISTENTE-1'))->toBe([]);
});

it('UC-FLXT-26 · número e título não se repetem, nem com os 38 do protótipo', function () {
    $ids = array_column(CatalogoModelos::casos(), 'id');
    $titulos = array_map('mb_strtolower', array_column(CatalogoModelos::casos(), 'titulo'));

    expect(array_diff_key(array_flip(array_keys(CasosDosRamos::CASOS)), array_flip(array_column(CasosDoPrototipo::CASOS, 0))))
        ->toHaveCount(count(CasosDosRamos::CASOS))
        ->and(count(array_unique($ids)))->toBe(count($ids))
        ->and(count(array_unique($titulos)))->toBe(count($titulos))
        ->and(count(CatalogoModelos::titulos()))->toBe(count($ids));
});

it('UC-FLXT-26 · o caso de ramo aponta processo, porte e atividade que existem e entra nos modelos do ramo', function () {
    foreach (CasosDosRamos::CASOS as $id => $c) {
        expect(CatalogoModelos::DOMINIOS + CatalogoModelos::PROCESSOS_SEM_MODELO)->toHaveKey($c[1])
            ->and(CatalogoModelos::PORTES)->toHaveKey($c[4])
            ->and($c[5])->not->toBe([])
            ->and(array_diff($c[5], array_keys(CatalogoModelos::ATIVIDADES + CatalogoModelos::RAMOS_SEM_MODELO)))->toBe([], $id)
            // Ramo sem modelo só usa o processo que nenhum modelo cria, e vice-versa.
            ->and(isset(CatalogoModelos::PROCESSOS_SEM_MODELO[$c[1]]))->toBe(array_intersect($c[5], array_keys(CatalogoModelos::ATIVIDADES)) === [], $id);
    }
    $casos = fn (string $m) => CatalogoModelos::modelo($m)['casos'];
    // Troca com vale é da roupa; vistoria é da oficina; preço por m² é da gráfica.
    expect($casos('loja-roupa'))->toContain('UC-FLX-105')->not->toContain('UC-FLX-89', 'UC-FLX-39')
        ->and($casos('oficina'))->toContain('UC-FLX-89')->not->toContain('UC-FLX-105')
        ->and($casos('balcao'))->toContain('UC-FLX-39')
        // Transferir entre lojas começa no porte grande: fora do balcão, que é só micro.
        ->and($casos('balcao'))->not->toContain('UC-FLX-127')
        ->and($casos('loja-roupa'))->toContain('UC-FLX-127');
});

it('UC-FLXT-27 · loja de roupa: o modelo vem recomendado em todo porte e não cria produção', function () {
    foreach (array_keys(CatalogoModelos::PORTES) as $porte) {
        expect(CatalogoModelos::recomendar($porte, 'roupa')[0])->toBe(['id' => 'loja-roupa', 'encaixe' => 4, 'rotulo' => 'Recomendado']);
    }
    expect(array_keys(CatalogoModelos::modelo('loja-roupa')['processos']))->toBe(['venda', 'compra']);
});
