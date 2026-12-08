<?php

declare(strict_types=1);
// @covers-us US-ASSOC-017

use Inertia\Testing\AssertableInertia;

it('UC-VFLOG-01 a entrada VivaFibro abre a tela com a marca e guarda a marca na sessão', function () {
    $this->get('https://oimpresso.com/entrar/vivafibro')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Site/LoginVivaFibro', false)->where('marca', 'vivafibro'))
        ->assertSessionHas('marca', 'vivafibro');
});

it('UC-VFLOG-02 o Entrar do site comercial leva ao sistema em app.vivafibro.com.br', function () {
    $html = file_get_contents(resource_path('vivafibro/home.html'));
    // Dois Entrar: o do topo e o do menu do celular.
    expect(substr_count($html, 'href="https://app.vivafibro.com.br/login"'))->toBe(2)
        ->and($html)->not->toContain('https://oimpresso.com/login')
        ->and($html)->not->toContain('https://oimpresso.com/entrar/vivafibro');
});

it('UC-VFLOG-03 em app.vivafibro.com.br o /login abre com a marca, mesmo sem sessão', function () {
    // Sem sessão é o caso de quem acabou de sair: o logout limpa a sessão e volta para /login.
    $this->get('https://app.vivafibro.com.br/login')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Site/LoginVivaFibro', false)->where('marca', 'vivafibro'))
        ->assertSessionHas('marca', 'vivafibro');

    // Controle: em oimpresso.com o /login segue o do sistema.
    $this->flushSession();
    $this->get('https://oimpresso.com/login')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Site/Login', false)->where('marca', 'oimpresso'));
});

it('UC-VFLOG-04 app.vivafibro.com.br abre direto o sistema, sem vitrine', function () {
    $this->get('https://app.vivafibro.com.br/')->assertRedirect('/login');
});

it('UC-VFLOG-05 em app.vivafibro.com.br os links ficam no próprio endereço, não voltam para oimpresso.com', function () {
    $raiz = fn (string $host) => \App\Providers\AppServiceProvider::raizDaRequisicao('https://oimpresso.com', $host);
    expect($raiz('app.vivafibro.com.br'))->toBe('https://app.vivafibro.com.br')
        ->and($raiz('APP.VivaFibro.com.br'))->toBe('https://app.vivafibro.com.br')
        ->and($raiz('oimpresso.com'))->toBe('https://oimpresso.com');

    // O endereço do sistema não serve as páginas do site (essas são do vivafibro.com.br).
    expect(\App\Support\Uniafibro\MarcaDoApp::doHost('app.vivafibro.com.br'))->toBe('vivafibro')
        ->and(\App\Support\Uniafibro\MarcaDoApp::doHost('vivafibro.com.br'))->toBeNull()
        ->and(\App\Support\Uniafibro\MarcaDoApp::doHost('oimpresso.com'))->toBeNull()
        ->and(\App\Support\Uniafibro\MarcaDoApp::doHost(''))->toBeNull();
});
