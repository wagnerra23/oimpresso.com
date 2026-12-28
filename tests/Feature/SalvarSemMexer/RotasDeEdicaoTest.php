<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Tests\Support\OQueMudou;

/** Pelo nome do método ou pelo fim do endereço, o POST que edita o que já existe: POST que cria não tem o que perder. */
const SSM_EDITA = '/(^|[_\-\/a-z])(update|edit|editar|salvar|atualizar|alterar|mudar|trocar|definir|ajustar|ajustes|configurar|configuracoes|settings)/i';

/**
 * As rotas de edição que gravam: PUT, PATCH, e POST que edita ("POST " na frente). De método, de classe com __invoke ou de
 * função solta no arquivo de rotas. Endereço antigo que só redireciona fica de fora.
 *
 * @return array<string, string> rota => classe
 */
function ssmRotasDeEdicao(): array
{
    $rotas = [];
    foreach (Route::getRoutes() as $r) {
        /** @var \Illuminate\Routing\Route $r */
        [$classe, $metodo] = array_pad(explode('@', $r->getActionName()), 2, '__invoke');
        // Route::redirect e Route::any respondem também a GET; o resto é instalar módulo.
        if (in_array('GET', $r->methods(), true) || str_contains('/'.$r->uri(), '/install') || ($classe !== 'Closure' && ! method_exists($classe, $metodo))) {
            continue;
        }
        if (array_intersect(['PUT', 'PATCH'], $r->methods()) !== []) {
            $rotas[$r->uri()] = $classe;
        } elseif (in_array('POST', $r->methods(), true) && (preg_match(SSM_EDITA, $metodo) || preg_match(SSM_EDITA, basename(preg_replace('#/\{\w+\??\}$#', '', $r->uri()))))) {
            $rotas['POST '.$r->uri()] = $classe;
        }
    }

    return $rotas;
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
        ->and(array_values(array_diff(ssmRotasProvadas(), array_keys(ssmRotasDeEdicao()))))->toBe([]);
});

it('rota de edição nova entra na prova, ou na lista do que ainda está de fora', function () {
    $lista = array_filter(array_map('trim', file(__DIR__.'/fora-da-prova.txt')), fn ($l) => $l !== '' && $l[0] !== '#');
    $rotas = ssmRotasDeEdicao();
    $semProva = array_diff(array_keys($rotas), ssmRotasProvadas());
    fwrite(STDOUT, sprintf("\nSalvar sem mexer: %d de %d rotas de edição provadas.\n", count(ssmRotasProvadas()), count($rotas)));

    // No PR, só a rota do controller que ele tocou, ou a função solta: a que outro PR deixou sem prova não é assunto deste.
    $novas = array_filter(array_diff($semProva, $lista), fn (string $rota): bool => OQueMudou::tudo() || $rotas[$rota] === 'Closure' || OQueMudou::tocou($rotas[$rota]));
    expect(array_values($novas))->toBe([], 'Rota de edição nova sem prova: escreva o caso, ou anote em fora-da-prova.txt.');
    OQueMudou::tudo() && expect(array_values(array_diff($lista, $semProva)))->toBe([], 'Já tem prova, ou não existe mais: tire de fora-da-prova.txt.');
});

it('a fila sabe que caso rodar quando o controller ou a tela dele muda', function () {
    require_once base_path('scripts/tests/testes-que-avisam.php');
    $semCaso = [];
    foreach (Route::getRoutes() as $r) {
        if (in_array($r->uri(), ssmRotasProvadas(), true) && in_array('PUT', $r->methods(), true) && ! str_starts_with($r->uri(), 'connector/')) {
            $arquivo = str_replace(base_path().'/', '', (string) (new ReflectionClass(explode('@', $r->getActionName())[0]))->getFileName());
            array_filter(SALVAR, fn (string $onde): bool => preg_match("#{$onde}#", $arquivo) === 1) === [] && $semCaso[] = "{$r->uri()} ({$arquivo})";
        }
    }
    preg_match_all('#(Pages|views)/[A-Za-z_/]*[A-Za-z_]#', implode(' ', SALVAR), $m);
    $pastas = array_filter(array_unique($m[0]), fn (string $p): bool => glob(base_path('resources/'.(str_starts_with($p, 'Pages') ? 'js/' : '').$p.'*')) === []);

    expect($semCaso)->toBe([])->and(array_values($pastas))->toBe([]);
});
