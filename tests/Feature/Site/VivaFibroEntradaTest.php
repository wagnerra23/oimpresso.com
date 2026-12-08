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

it('UC-VFLOG-02 o Entrar do site comercial leva à entrada VivaFibro', function () {
    $html = file_get_contents(resource_path('vivafibro/home.html'));
    expect($html)->toContain('https://oimpresso.com/entrar/vivafibro')
        ->not->toContain('https://oimpresso.com/login');
});
