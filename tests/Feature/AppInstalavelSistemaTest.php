<?php

declare(strict_types=1);

use App\Support\Shell\AppInstalavel;
use Illuminate\Http\Request;

/**
 * O sistema inteiro como app instalável ([W] 2026-12-30): janela própria + ícone, sem service worker.
 * Vizinho de PwaManifestTest (o app do Financeiro), que não muda.
 */
function paginaEm(string $url): string
{
    app()->instance('request', Request::create($url));

    return view('layouts.partials.app-instalavel')->render();
}

it('o manifesto do sistema cobre o site inteiro e abre na tela inicial', function () {
    $manifesto = json_decode((string) file_get_contents(public_path('app.webmanifest')), true);

    expect(json_last_error())->toBe(JSON_ERROR_NONE);
    expect($manifesto['id'])->toBe('/');
    expect($manifesto['scope'])->toBe('/');
    expect($manifesto['start_url'])->toBe('/home');
    expect($manifesto['display'])->toBe('standalone');
    expect($manifesto['name'])->toBe('oimpresso');
    expect($manifesto['lang'])->toBe('pt-BR');
    expect(AppInstalavel::MANIFESTO)->toBe('/app.webmanifest');
});

it('os ícones do manifesto existem e têm o tamanho que declaram', function () {
    $manifesto = json_decode((string) file_get_contents(public_path('app.webmanifest')), true);

    expect(array_column($manifesto['icons'], 'sizes'))->toContain('192x192')->toContain('512x512');
    expect(array_column($manifesto['icons'], 'purpose'))->toContain('maskable');

    foreach ($manifesto['icons'] as $icone) {
        $info = getimagesize(public_path(ltrim($icone['src'], '/')));

        expect($info)->not->toBeFalse();
        expect($info[0].'x'.$info[1])->toBe($icone['sizes']);
        expect($info['mime'])->toBe($icone['type']);
    }

    $apple = getimagesize(public_path(ltrim(AppInstalavel::ICONE_APPLE, '/')));
    expect($apple[0].'x'.$apple[1])->toBe('180x180');
});

it('as telas do sistema apontam para o manifesto do sistema', function (string $url) {
    expect(paginaEm($url))
        ->toContain('<link rel="manifest" href="/app.webmanifest" />')
        ->toContain('/img/app-apple-180.png');
})->with([
    'tela inicial' => ['https://oimpresso.com/home'],
    'venda' => ['https://oimpresso.com/sells/create'],
    'financeiro' => ['https://oimpresso.com/financeiro/unificado'],
    'com www' => ['https://www.oimpresso.com/home'],
]);

it('onde já existe outro app, o do sistema não aparece', function (string $url) {
    expect(trim(paginaEm($url)))->not->toContain('manifest');
})->with([
    'app do paciente' => ['https://oimpresso.com/paciente/abc123/diario'],
    'app do associado' => ['https://oimpresso.com/associacoes/m/abc123'],
    'portal do Fisio' => ['https://oimpresso.com/fisio/p/abc123'],
    'site da associação' => ['https://vivafibro.com.br/home'],
    'site da associação com www' => ['https://www.uniafibro.com.br/home'],
]);

it('os dois layouts do sistema incluem a ligação do app', function () {
    foreach (['inertia', 'app'] as $layout) {
        expect((string) file_get_contents(resource_path("views/layouts/{$layout}.blade.php")))
            ->toContain("@include('layouts.partials.app-instalavel')");
    }
});

it('o app do sistema não registra service worker no site inteiro', function () {
    // Sem service worker não há cópia local de tela nem de dado de empresa. Os três que existem
    // continuam presos à sua área; nenhum pode ganhar o escopo "/".
    $app = (string) file_get_contents(resource_path('js/app.tsx'));

    expect($app)->not->toMatch('/scope:\s*[\'"]\/[\'"]/');
    expect(file_exists(public_path('sw.js')))->toBeFalse();
    expect(file_exists(public_path('sw-app.js')))->toBeFalse();
});
