<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;
use Tighten\Ziggy\BladeRouteGenerator;
use Tighten\Ziggy\Ziggy;

uses(TestCase::class);

/*
 * O `@routes` guardado pronto sai igual, byte a byte, ao que o Ziggy montaria na hora.
 * Não toca em dado de empresa: o mapa não depende de usuário nem de empresa.
 */

beforeEach(function () {
    config(['cache.default' => 'array']);
    Cache::store('array')->clear();
    // Faz de conta que houve `config:cache`, num arquivo só deste teste.
    $this->configEmCache = tempnam(sys_get_temp_dir(), 'cfg');
    $_SERVER['APP_CONFIG_CACHE'] = $_ENV['APP_CONFIG_CACHE'] = $this->configEmCache;
    putenv('APP_CONFIG_CACHE='.$this->configEmCache);
    paginaNova();
});

afterEach(function () {
    unset($_SERVER['APP_CONFIG_CACHE'], $_ENV['APP_CONFIG_CACHE']);
    putenv('APP_CONFIG_CACHE');
    @unlink($this->configEmCache);
    paginaNova();
});

/** Cada página é um processo: o que o Ziggy guarda em estático não passa de uma para outra. */
function paginaNova(): void
{
    Ziggy::clearRoutes();
    BladeRouteGenerator::$generated = false;
}

/** O que a página leva, pelo mesmo `@routes` do layout. */
function pelaPagina(string $grupo = ''): string
{
    paginaNova();

    return Blade::render($grupo === '' ? '@routes' : "@routes('{$grupo}')");
}

/** O que o Ziggy, sem nada guardado, montaria na hora. */
function peloZiggy(?string $grupo = null): string
{
    paginaNova();

    return (new BladeRouteGenerator)->generate($grupo);
}

function montouNaHora(): bool
{
    return (new ReflectionProperty(Ziggy::class, 'cache'))->getValue() !== null;
}

it('logado e visitante recebem o mesmo texto do Ziggy, e a segunda página não monta nada', function () {
    foreach (['' => null, 'public' => 'public'] as $naPagina => $noZiggy) {
        $esperado = peloZiggy($noZiggy);

        expect(pelaPagina($naPagina) === $esperado)->toBeTrue()
            ->and(montouNaHora())->toBeTrue()
            ->and(pelaPagina($naPagina) === $esperado)->toBeTrue()
            ->and(montouNaHora())->toBeFalse();
    }
    expect(strlen(peloZiggy()))->toBeGreaterThan(strlen(peloZiggy('public')) + 100_000);
});

it('no portal da marca o mapa leva o endereço do portal, mesmo com o do sistema já guardado', function () {
    config(['uniafibro.apps' => ['marca.test' => 'vivafibro']]);
    $textos = [];
    foreach (['oimpresso.test', 'marca.test', 'oimpresso.test', 'marca.test'] as $host) {
        URL::forceRootUrl(AppServiceProvider::raizDaRequisicao('https://oimpresso.test', $host));
        URL::forceScheme('https');

        $pagina = pelaPagina();
        expect($pagina === peloZiggy())->toBeTrue()
            ->and($pagina)->toContain('"url":"https:\/\/'.$host.'"');
        $textos[$host] = $pagina;
    }
    expect($textos['marca.test'])->not->toContain('oimpresso.test');
});

it('rota nova, valor padrão de endereço e configuração do Ziggy renovam o mapa na hora', function () {
    $antes = pelaPagina();

    Route::get('teste-mapa-pronto/{id}', fn () => 'ok')->where('id', '[0-9]+')->name('teste.mapa.pronto');
    app('router')->getRoutes()->refreshNameLookups();
    $comRota = pelaPagina();
    expect($antes)->not->toContain('teste.mapa.pronto')
        ->and($comRota)->toContain('"teste.mapa.pronto":{"uri":"teste-mapa-pronto\/{id}"')
        ->and($comRota === peloZiggy())->toBeTrue();

    URL::defaults(['idioma' => 'pt']);
    expect(pelaPagina() === peloZiggy())->toBeTrue()
        ->and(pelaPagina())->toContain('"defaults":{"idioma":"pt"}');

    config(['ziggy.groups.public' => ['teste.mapa.*']]);
    expect(pelaPagina('public') === peloZiggy('public'))->toBeTrue()
        ->and(pelaPagina('public'))->toContain('teste.mapa.pronto');
});

it('uma publicação nova (config:cache refeito) monta o mapa de novo', function () {
    pelaPagina();
    pelaPagina();
    expect(montouNaHora())->toBeFalse();

    touch($this->configEmCache, time() + 60);
    clearstatcache();

    pelaPagina();
    expect(montouNaHora())->toBeTrue();
});

it('sem config:cache nada é guardado', function () {
    unlink($this->configEmCache);

    expect(pelaPagina() === peloZiggy())->toBeTrue();
    pelaPagina();
    expect(montouNaHora())->toBeTrue();
});

it('o segundo @routes da mesma página continua sendo só o acréscimo', function () {
    pelaPagina('public'); // já guardado: a página de baixo lê pronto, e ainda assim a segunda chamada é acréscimo
    paginaNova();
    $pagina = Blade::render("@routes('public')|@routes('public')");

    paginaNova();
    $z = new BladeRouteGenerator;
    expect($pagina === $z->generate('public').'|'.$z->generate('public'))->toBeTrue()
        ->and($pagina)->toContain('Object.assign(Ziggy.routes,');
});
