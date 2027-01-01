<?php

declare(strict_types=1);

use App\Support\Rapidez\RotasComIndiceUmaVez;
use Illuminate\Http\Request;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Tests\TestCase;

uses(TestCase::class);

/*
 * A coleção de rotas do app refaz os índices por nome e por ação uma vez só, e responde o mesmo que a do framework.
 * Não toca em dado de empresa: só olha as rotas.
 */

/** O que dá para perguntar à coleção, em texto comparável: qual rota cada nome e cada ação devolvem. */
function mapaDeRotas(RouteCollection $c, array $acoes): array
{
    $qual = fn (?Route $r) => $r === null ? null : implode('|', $r->methods()).' '.$r->getDomain().'/'.$r->uri().' #'.spl_object_id($r);

    return [
        'nomes' => array_map($qual, $c->getRoutesByName()),
        'acoes' => array_combine($acoes, array_map(fn ($a) => $qual($c->getByAction($a)), $acoes)),
        'todas' => array_map($qual, $c->getRoutes()),
    ];
}

function rotaDeTeste(string $uri, string $nome = '', string $acao = '', array $metodos = ['GET', 'HEAD'], string $dominio = ''): Route
{
    return new Route($metodos, $uri, array_filter(['as' => $nome, 'uses' => $acao, 'controller' => $acao, 'domain' => $dominio])
        + ['uses' => fn () => 'ok']);
}

it('o app usa a coleção que refaz o índice uma vez só', function () {
    $rotas = app('router')->getRoutes();

    // Rota que conta quantas vezes o nome dela é lido: cada refazimento lê uma vez (e mais uma, para guardar).
    $conta = new class(['GET'], 'teste-indice-conta', ['as' => 'teste.indice.conta', 'uses' => fn () => 'ok']) extends Route
    {
        public int $lidos = 0;

        public function getName()
        {
            $this->lidos++;

            return parent::getName();
        }
    };
    $rotas->add($conta);
    $conta->lidos = 0;

    for ($i = 0; $i < 44; $i++) {
        $rotas->refreshNameLookups();
        $rotas->refreshActionLookups();
    }
    expect($rotas->getByName('teste.indice.conta'))->toBe($conta)
        ->and(route('teste.indice.conta', [], false))->toBe('/teste-indice-conta')
        ->and($conta->lidos)->toBe(1);
});

it('com todas as rotas do app, nome e ação devolvem a mesma rota que no framework', function () {
    $doApp = app('router')->getRoutes();
    $doFramework = new RouteCollection;
    foreach ($doApp->getRoutes() as $rota) {
        $doFramework->add($rota);
    }
    $doFramework->refreshNameLookups();
    $doFramework->refreshActionLookups();

    $acoes = array_values(array_unique(array_filter(array_map(fn (Route $r) => $r->getAction('controller'), $doApp->getRoutes()))));
    expect(count($doApp->getRoutesByName()))->toBeGreaterThan(1000)
        ->and(count($acoes))->toBeGreaterThan(1000)
        ->and(mapaDeRotas($doApp, $acoes))->toBe(mapaDeRotas($doFramework, $acoes));
});

it('passo a passo, responde igual ao framework', function () {
    $acoes = ['A@um', 'A@dois', 'B@um', 'C@um', 'D@um'];
    $passos = [
        'acrescenta' => fn ($c, $r) => array_map($c->add(...), [$r['a'], $r['b'], $r['dominio']]),
        'nome repetido' => fn ($c, $r) => $c->add($r['repetida']),
        'nome dado depois de acrescentar' => fn ($c, $r) => $c->add($r['semNome'])->name('dada.depois'),
        'refaz' => fn ($c, $r) => [$c->refreshNameLookups(), $c->refreshActionLookups()],
        'refaz de novo' => fn ($c, $r) => [$c->refreshNameLookups(), $c->refreshActionLookups()],
        'mesmo endereço, outra ação' => fn ($c, $r) => $c->add($r['substituta']),
        'rota depois do boot' => fn ($c, $r) => $c->add($r['tardia']),
        'refaz no fim' => fn ($c, $r) => [$c->refreshNameLookups(), $c->refreshActionLookups()],
    ];
    $novas = fn () => [
        'a' => rotaDeTeste('a', 'nome.a', 'A@um'),
        'b' => rotaDeTeste('b', 'nome.b', 'A@dois'),
        'dominio' => rotaDeTeste('a', 'nome.b', 'B@um', dominio: 'marca.test'),
        'repetida' => rotaDeTeste('c', 'nome.a', 'A@um'),
        'semNome' => rotaDeTeste('d'),
        'substituta' => rotaDeTeste('a', 'nome.novo', 'C@um'),
        'tardia' => rotaDeTeste('e', 'nome.tardio', 'D@um'),
    ];
    $sem = fn (array $mapa) => json_decode(preg_replace('/ #\d+/', '', json_encode($mapa)), true);

    $nossa = [new RotasComIndiceUmaVez, $novas()];
    $deles = [new RouteCollection, $novas()];
    foreach ($passos as $nome => $passo) {
        $passo(...$nossa);
        $passo(...$deles);
        // Depois de mandar refazer não se pergunta nada: a rota seguinte entra com o índice vencido.
        if (! in_array($nome, ['refaz', 'refaz de novo'], true)) {
            expect($sem(mapaDeRotas($nossa[0], $acoes)))->toBe($sem(mapaDeRotas($deles[0], $acoes)), $nome);
        }
    }

    // Nome repetido: no framework vale a PRIMEIRA rota da lista, e a de domínio vem antes de todas.
    expect($nossa[0]->getByName('nome.a')->uri())->toBe('c')
        ->and($nossa[0]->getByName('nome.b')->getDomain())->toBe('marca.test')
        ->and($nossa[0]->hasNamedRoute('dada.depois'))->toBeTrue()
        ->and($nossa[0]->getByAction('C@um')->uri())->toBe('a')
        ->and($nossa[0]->match(Request::create('/e'))->getName())->toBe('nome.tardio');
});

it('a rota que entra com o índice vencido não muda quem já tinha o nome', function () {
    foreach ([new RouteCollection, new RotasComIndiceUmaVez] as $c) {
        $c->add(rotaDeTeste('primeira'))->name('disputado');
        $c->refreshNameLookups();
        $c->add(rotaDeTeste('segunda', 'disputado'));

        expect($c->getByName('disputado')->uri())->toBe('primeira');
    }
});

it('serve ao route:cache: vira a coleção compilada com os mesmos nomes', function () {
    $c = new RotasComIndiceUmaVez;
    $c->add(rotaDeTeste('a', 'nome.a', 'A@um'));
    $c->add(rotaDeTeste('b/{id}', 'nome.b', 'B@um'));
    $c->refreshNameLookups();
    $c->refreshActionLookups();

    $compilada = $c->toCompiledRouteCollection(app('router'), app());

    expect($compilada)->toBeInstanceOf(CompiledRouteCollection::class)
        ->and(array_keys($compilada->getRoutesByName()))->toBe(['nome.a', 'nome.b'])
        ->and($compilada->getByAction('B@um')->uri())->toBe('b/{id}')
        ->and($compilada->match(Request::create('/b/7'))->getName())->toBe('nome.b');
});
