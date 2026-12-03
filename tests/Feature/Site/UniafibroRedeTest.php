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

it('notícias e agenda mostram o que foi aprovado e tiram da agenda o evento que já passou', function () {
    $html = $this->get('http://uniafibro.com.br/noticias')->assertOk()->getContent();
    expect($html)->toContain('<h1>Notícias e agenda</h1>');
    expect($html)->toContain('<a href="/noticias" aria-current="page">Notícias</a>');

    $dados = \App\Http\Controllers\UniafibroRedeController::dados();
    foreach ($dados['noticias'] as $n) {
        expect($html)->toContain(e($n['titulo']));
    }
    $futuros = 0;
    foreach ($dados['eventos'] as $ev) {
        if ($ev['data'] >= date('Y-m-d')) {
            $futuros++;
            expect($html)->toContain(e($ev['titulo']));
        } else {
            expect($html)->not->toContain(e($ev['titulo']));
        }
    }
    if ($futuros === 0) {
        expect($html)->toContain('Nenhum encontro marcado por enquanto');
    }
});

it('o hub de Direitos abre com o cartão da Biblioteca de leis', function () {
    config(['uniafibro.pasta_conteudo' => base_path('tests/fixtures/uniafibro-direitos')]);
    $html = $this->get('http://uniafibro.com.br/direitos')->assertOk()->getContent();
    expect($html)->toContain('href="/direitos/leis"');
});

it('a página da associação sempre mostra como participar, o que oferece e o contato', function () {
    $afasj = $this->get('http://uniafibro.com.br/rede/afasj')->assertOk()->getContent();
    expect($afasj)->toContain('<h2>Como participar</h2>');
    expect($afasj)->toContain('comprovante de residência');
    expect($afasj)->toContain('<h2>O que oferece</h2>');
    expect($afasj)->toContain('Fale com a AFASJ');

    // Sem dado: aviso, nunca bloco vazio. Blocos opcionais vazios não aparecem.
    $ascaf = $this->get('http://uniafibro.com.br/rede/ascaf')->assertOk()->getContent();
    expect($ascaf)->toContain('Ainda não informado. Pergunte à ASCAF pelo Instagram.');
    $dadosAscaf = \App\Http\Controllers\UniafibroRedeController::dados()['associacoes']['ascaf'];
    foreach (['parceiros' => 'Parceiros', 'ajudar' => 'Como ajudar'] as $campo => $titulo) {
        $dadosAscaf[$campo] === []
            ? expect($ascaf)->not->toContain('<h2>'.$titulo.'</h2>')
            : expect($ascaf)->toContain('<h2>'.$titulo.'</h2>');
    }

    // Cidades atendidas vêm do mapa de cidades.
    $agfesc = $this->get('http://uniafibro.com.br/rede/agfesc')->assertOk()->getContent();
    expect($agfesc)->toContain('Cidades atendidas');
    expect($agfesc)->toContain('href="/direitos/leis/tubarao"');
});

it('a diretoria publicada lista só cargos e o contato é só da associação', function () {
    foreach (UniafibroRedeController::dados()['associacoes'] as $a) {
        foreach (['encontros', 'como_entrar', 'mensalidade', 'whatsapp', 'email', 'cnpj', 'utilidade_publica', 'estatuto_url', 'contas_url'] as $campo) {
            expect($a)->toHaveKey($campo);
        }
        foreach (['oferece', 'parceiros', 'ajudar', 'diretoria', 'conquistas'] as $lista) {
            expect($a[$lista])->toBeArray();
        }
        // Nenhum CPF em dado publicado.
        expect(json_encode($a, JSON_UNESCAPED_UNICODE))->not->toMatch('/\d{3}\.\d{3}\.\d{3}-\d{2}/');
    }
});

it('oportunidades abre sem login e todo requisito existe na lista de documentos', function () {
    $html = $this->get('http://uniafibro.com.br/oportunidades')->assertOk()->getContent();
    expect($html)->toContain('<h1>Oportunidades para as associações</h1>');
    expect($html)->toContain('Agenda do ano');
    expect($html)->not->toContain('<script');

    $o = UniafibroRedeController::oportunidadesDados();
    foreach ($o['oportunidades'] as $op) {
        expect($html)->toContain(e($op['titulo']));
        expect($op['anos'])->toBeIn([0, 1, 2, 3]);
        foreach ($op['requisitos'] as $r) {
            expect($o['documentos'])->toHaveKey($r);
        }
    }
    // A /rede leva às oportunidades.
    $this->get('http://uniafibro.com.br/rede')->assertOk()->assertSee('href="/oportunidades"', false);
});

it('mostra o diretório nacional por estado e os serviços públicos em /rede', function () {
    $dir = \App\Http\Controllers\UniafibroRedeController::diretorio();
    expect($dir['associacoes'])->not->toBeEmpty();
    $html = $this->get('http://uniafibro.com.br/rede')->assertOk()->getContent();
    expect($html)->toContain('Associações e grupos por estado');
    expect($html)->toContain('Bahia');
    expect($html)->toContain('id="servicos"');
    expect($html)->toContain(e($dir['servicos'][0]['nome']));
    expect($html)->not->toContain('<script');
});

it('a história de cada associação fica na página dela, com fonte em cada marco', function () {
    $agfesc = $this->get('http://uniafibro.com.br/rede/agfesc')->assertOk()->getContent();
    expect($agfesc)->toContain('Nossa história');
    expect($agfesc)->toContain('Fundação formal da AGFESC');
    expect($agfesc)->toContain('class="linha-tempo"');

    foreach (UniafibroRedeController::dados()['associacoes'] as $a) {
        foreach ($a['linha_do_tempo'] ?? [] as $marco) {
            expect($marco['ano'])->not->toBe('');
            expect($marco['texto'])->not->toBe('');
            expect($marco['fonte'])->not->toBe('');
        }
    }
});

it('a AREFI mostra o álbum de fotos e as fotos da linha do tempo; associação sem fotos não mostra álbum', function () {
    $arefi = $this->get('http://uniafibro.com.br/rede/arefi')->assertOk()->getContent();
    $fotos = UniafibroRedeController::dados()['associacoes']['arefi']['fotos'];
    expect($arefi)->toContain('<h2>Álbum</h2>');
    expect(substr_count($arefi, '<div class="album">'))->toBe(1);
    expect(substr_count($arefi, '<figure>'))->toBe(count($fotos));
    expect($arefi)->toContain('/uniafibro/rede/arefi/daniel.jpg');
    expect($arefi)->toContain('class="com-foto"');
    expect($arefi)->not->toContain('<script');
    foreach ($fotos as $f) {
        expect(file_exists(public_path('uniafibro/rede/arefi/'.$f['arquivo'])))->toBeTrue();
    }

    $agfesc = $this->get('http://uniafibro.com.br/rede/agfesc')->assertOk()->getContent();
    expect($agfesc)->not->toContain('<h2>Álbum</h2>');
});
