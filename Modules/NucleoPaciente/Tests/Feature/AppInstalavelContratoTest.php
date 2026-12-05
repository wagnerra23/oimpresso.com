<?php

declare(strict_types=1);
// @covers-us US-NP-015

use Modules\NucleoPaciente\Services\Portal\MarcaDoApp;

uses(Tests\TestCase::class);

/**
 * UC-NPA-10 · o app do paciente se instala com a marca do endereço ([W] 2026-12-05: "quero poder
 * baixar com a logo do VivaFibro"). No vivafibro.com.br, nome "VivaFibro" e o símbolo dela; em
 * outro endereço, o nome neutro. O manifesto é público e não abre o token (não diz de quem é).
 */
$manifesto = function (string $host): array {
    $r = $this->get('https://'.$host.'/paciente/tok-qualquer/manifest.webmanifest');
    $r->assertOk();
    expect((string) $r->headers->get('Content-Type'))->toContain('application/manifest+json');

    return (array) $r->json();
};

it('UC-NPA-10 · no vivafibro.com.br o app instalado chama VivaFibro e usa o símbolo dela', function () use ($manifesto) {
    $m = $manifesto->call($this, 'vivafibro.com.br');

    expect($m['name'])->toBe('VivaFibro')
        ->and($m['short_name'])->toBe('VivaFibro')
        ->and($m['start_url'])->toBe('/paciente/tok-qualquer')
        ->and($m['scope'])->toBe('/')
        ->and($m['display'])->toBe('standalone');

    $icones = collect($m['icons']);
    // O Android exige 192 e 512; o maskable não deixa o símbolo ser cortado no ícone redondo.
    expect($icones->pluck('sizes')->all())->toContain('192x192', '512x512')
        ->and($icones->where('purpose', 'maskable')->count())->toBe(1);
    foreach ($icones as $i) {
        expect($i['src'])->toStartWith('/uniafibro/vivafibro-app');
        $arquivo = public_path(ltrim($i['src'], '/'));
        expect(is_file($arquivo))->toBeTrue("ícone {$i['src']} precisa existir em public/");
        [$w, $h] = getimagesize($arquivo);
        expect("{$w}x{$h}")->toBe($i['sizes']);
    }

    // Público e antes do PIN: nada da pessoa nem da clínica.
    expect(json_encode($m))->not->toContain('business')->not->toContain('paciente_id');
});

it('UC-NPA-10 · fora do site da VivaFibro o app fica com o nome neutro', function () use ($manifesto) {
    $m = $manifesto->call($this, 'oimpresso.com');

    expect($m['name'])->toBe('Meu app de saúde')
        ->and(collect($m['icons'])->pluck('src')->every(fn ($s) => str_starts_with($s, '/img/fisio-portal')))->toBeTrue();
});

it('UC-NPA-10 · as telas do app e a Carteira ligam o manifesto; as outras páginas não', function () {
    expect(MarcaDoApp::tokenDaPagina('/paciente/abc.DEF-1'))->toBe('abc.DEF-1')
        ->and(MarcaDoApp::tokenDaPagina('/paciente/abc/saude/exercicios'))->toBe('abc')
        ->and(MarcaDoApp::tokenDaPagina('/associacoes/m/abc'))->toBe('abc')
        ->and(MarcaDoApp::tokenDaPagina('/associacoes/associadas'))->toBeNull()
        ->and(MarcaDoApp::tokenDaPagina('/login'))->toBeNull();

    // A marca segue o endereço, com ou sem www.
    expect(MarcaDoApp::atual('www.vivafibro.com.br')['nome'])->toBe('VivaFibro')
        ->and(MarcaDoApp::atual('vivafibro.com.br')['apple'])->toBe('/uniafibro/vivafibro-app-apple-180.png')
        ->and(MarcaDoApp::atual('oimpresso.com')['nome'])->toBe('Meu app de saúde');
    expect(is_file(public_path('uniafibro/vivafibro-app-apple-180.png')))->toBeTrue();
});

it('UC-NPA-11 · o app da Play abre em /paciente sem token: tela que pede o link, sem dado nenhum', function () {
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $this->get('https://vivafibro.com.br/paciente', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);

    $r->assertOk();
    expect($r->json('component'))->toBe('NucleoPaciente/Public/App')
        ->and($r->json('props.erro'))->toBe('sem_link')
        ->and($r->json('props.token'))->toBe('')
        ->and($r->json('props.etapa'))->toBeNull()
        ->and($r->json('props'))->not->toHaveKey('cartoes');
});

it('UC-NPA-11 · o assetlinks.json deixa o app da Play abrir em tela cheia nos dois domínios', function () {
    foreach (['vivafibro.com.br', 'oimpresso.com'] as $host) {
        $r = $this->get("https://{$host}/.well-known/assetlinks.json");
        $r->assertOk();
        $d = (array) $r->json();
        $alvo = collect($d)->firstWhere('target.package_name', 'com.oimpresso.fisio');
        expect($alvo)->not->toBeNull()
            ->and($alvo['relation'])->toBe(['delegate_permission/common.handle_all_urls'])
            ->and($alvo['target']['namespace'])->toBe('android_app')
            ->and($alvo['target']['sha256_cert_fingerprints'])->toHaveCount(2);
        foreach ($alvo['target']['sha256_cert_fingerprints'] as $digital) {
            expect($digital)->toMatch('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/');
        }
    }
});
