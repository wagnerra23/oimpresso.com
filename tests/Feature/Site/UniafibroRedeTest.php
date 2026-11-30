<?php

declare(strict_types=1);

use App\Http\Controllers\UniafibroRedeController;

/**
 * Biblioteca de leis, páginas das associações e notícias/agenda em uniafibro.com.br.
 * Dados versionados em resources/uniafibro/rede.php. Sem tenant e sem banco (sqlite-safe).
 * Ver memory/requisitos/Site/RUNBOOK-uniafibro.md §7.
 */
beforeEach(function () {
    config(['uniafibro.contatos' => [
        'wagner' => ['whatsapp' => '', 'email' => ''],
        'giselli' => ['whatsapp' => '', 'email' => ''],
    ]]);
});

it('a biblioteca de leis abre sem login, com Brasil, SC e as cidades da rede', function () {
    $this->assertGuest();
    $html = $this->get('http://uniafibro.com.br/direitos/leis')->assertOk()->getContent();

    expect($html)->toStartWith('<!DOCTYPE html>');
    expect($html)->toContain('<h1>Biblioteca de leis</h1>');
    expect($html)->toContain('Valem em todo o país');
    expect($html)->toContain('Valem em todo o estado');
    expect($html)->toContain('Lei 15.176');
    expect($html)->toContain('Lei 18.928');
    expect($html)->toContain('href="/direitos/leis/criciuma"');
    expect($html)->not->toContain('<script');
});

it('a página da cidade lista as leis dela; cidade sem lei mostra o aviso; cidade desconhecida volta', function () {
    $cri = $this->get('http://uniafibro.com.br/direitos/leis/criciuma')->assertOk()->getContent();
    expect($cri)->toContain('Leis de Criciúma');
    expect($cri)->toContain('Lei 8.394');
    expect($cri)->toContain('Em verificação');

    $con = $this->get('http://uniafibro.com.br/direitos/leis/concordia')->assertOk()->getContent();
    expect($con)->toContain('Nenhuma lei enviada ainda');

    $this->get('http://uniafibro.com.br/direitos/leis/nao-existe')->assertRedirect('https://uniafibro.com.br/direitos/leis');
});

it('toda lei em vigor tem link oficial; lei em verificação não tem', function () {
    foreach (UniafibroRedeController::dados()['leis'] as $l) {
        if ($l['situacao'] === 'vigor') {
            expect($l['oficial'])->toStartWith('https://');
        } else {
            expect($l['situacao'])->toBe('verificacao');
            expect($l['oficial'])->toBe('');
        }
        if ($l['nivel'] === 'municipal') {
            expect(UniafibroRedeController::dados()['cidades'])->toHaveKey($l['cidade']);
        }
    }
});

it('a rede lista as 7 associações e cada uma tem página com o Instagram dela', function () {
    $rede = $this->get('http://uniafibro.com.br/rede')->assertOk()->getContent();
    $assoc = UniafibroRedeController::dados()['associacoes'];
    expect($assoc)->toHaveCount(7);

    foreach ($assoc as $slug => $a) {
        expect($rede)->toContain('href="/rede/'.$slug.'"');
        $p = $this->get('http://uniafibro.com.br/rede/'.$slug)->assertOk()->getContent();
        expect($p)->toContain('<h1>'.$a['sigla'].'</h1>');
        expect($p)->toContain('https://www.instagram.com/'.$a['instagram'].'/');
        expect($p)->toContain('Próximos encontros');
    }

    $this->get('http://uniafibro.com.br/rede/nao-existe')->assertRedirect('https://uniafibro.com.br/rede');
});

it('notícias e agenda abrem com o aviso de vazio enquanto ninguém publicou', function () {
    $html = $this->get('http://uniafibro.com.br/noticias')->assertOk()->getContent();
    expect($html)->toContain('<h1>Notícias e agenda</h1>');
    expect($html)->toContain('Nenhum encontro marcado por enquanto');
    expect($html)->toContain('<a href="/noticias" aria-current="page">Notícias</a>');
});

it('o hub de Direitos abre com o cartão da Biblioteca de leis', function () {
    config(['uniafibro.pasta_conteudo' => base_path('tests/fixtures/uniafibro-direitos')]);
    $html = $this->get('http://uniafibro.com.br/direitos')->assertOk()->getContent();
    expect($html)->toContain('href="/direitos/leis"');
});
