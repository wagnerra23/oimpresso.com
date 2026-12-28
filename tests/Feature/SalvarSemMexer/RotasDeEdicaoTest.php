<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/** As rotas de edição (PUT e PATCH) que gravam alguma coisa. Endereço antigo que só redireciona fica de fora. @return list<string> */
function ssmRotasDeEdicao(): array
{
    $rotas = [];
    foreach (Route::getRoutes() as $r) {
        [$classe, $metodo] = array_pad(explode('@', $r->getActionName()), 2, '');
        if (array_intersect(['PUT', 'PATCH'], $r->methods()) !== [] && $metodo !== '' && method_exists($classe, $metodo)) {
            $rotas[] = $r->uri();
        }
    }

    return array_values(array_unique($rotas));
}

/** As rotas que algum caso desta pasta prova: lidas dos próprios casos, para não haver segunda lista a manter. @return list<string> */
function ssmRotasProvadas(): array
{
    $texto = implode('', array_map('file_get_contents', array_diff(glob(__DIR__.'/*Test.php'), [__FILE__])));
    preg_match_all("/'rota' => '([^']+)'|\\\$blade\('([^']+)'/", $texto, $m);

    return array_values(array_unique(array_filter([...$m[1], ...$m[2]])));
}

it('todo caso prova uma rota que existe', function () {
    expect(ssmRotasProvadas())->not->toBe([])
        ->and(array_values(array_diff(ssmRotasProvadas(), ssmRotasDeEdicao())))->toBe([]);
});

it('rota de edição nova entra na prova, ou na lista do que ainda está de fora', function () {
    $lista = array_filter(array_map('trim', file(__DIR__.'/fora-da-prova.txt')), fn ($l) => $l !== '' && $l[0] !== '#');
    $semProva = array_diff(ssmRotasDeEdicao(), ssmRotasProvadas());
    fwrite(STDOUT, sprintf("\nSalvar sem mexer: %d de %d rotas de edição provadas.\n", count(ssmRotasProvadas()), count(ssmRotasDeEdicao())));

    expect(array_values(array_diff($semProva, $lista)))->toBe([], 'Rota de edição nova sem prova: escreva o caso, ou anote em fora-da-prova.txt.')
        ->and(array_values(array_diff($lista, $semProva)))->toBe([], 'Já tem prova, ou não existe mais: tire de fora-da-prova.txt.');
});
