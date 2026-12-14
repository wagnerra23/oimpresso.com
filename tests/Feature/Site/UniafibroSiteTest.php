<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Página inicial da Uniafibro (https://vivafibro.com.br), servida pelo app do oimpresso.
 * Ver memory/requisitos/Site/RUNBOOK-uniafibro.md.
 *
 * Sem tenant e sem banco: a página é só texto e imagem (sqlite-safe).
 */
function uniafibroRotaPara(string $url): ?string
{
    return Route::getRoutes()->match(Request::create($url))->getName();
}

function uniafibroHtml(): string
{
    return (string) file_get_contents(resource_path('uniafibro/home.html'));
}

it('abre a página da rede em uniafibro.com.br, sem login', function () {
    $this->assertGuest();

    $r = $this->get('http://uniafibro.com.br/');

    $r->assertOk();
    expect((string) $r->headers->get('Content-Type'))->toContain('text/html');
    // A resposta É o arquivo estático (BinaryFileResponse — getContent() é vazio por design).
    expect($r->baseResponse->getFile()->getRealPath())->toBe(realpath(resource_path('uniafibro/home.html')));
});

it('a página traz nome, lema, app "em breve" e logo do próprio domínio', function () {
    $html = uniafibroHtml();

    expect($html)->toStartWith('<!DOCTYPE html>');
    expect($html)->toContain('Plataforma independente de informação sobre fibromialgia');
    expect($html)->toContain('Juntas somos mais fortes.');
    expect($html)->toContain('Em breve na Google Play');
    // A imagem vem do próprio domínio (caminho relativo), não de oimpresso.com.
    expect($html)->toContain('src="/uniafibro/logo.png"');
});

it('não publica link da Play nem carrega script ou rastreador', function () {
    $html = uniafibroHtml();

    expect($html)->not->toContain('play.google.com');
    expect($html)->not->toContain('<script');
    expect($html)->not->toMatch('/googletagmanager|google-analytics|gtag\(|fbq\(/i');
});

it('www.vivafibro.com.br redireciona (301) para o domínio principal', function () {
    $this->get('http://www.vivafibro.com.br/')->assertRedirect('https://vivafibro.com.br/')->assertStatus(301);
    $this->get('http://www.vivafibro.com.br/qualquer')->assertRedirect('https://vivafibro.com.br/qualquer');
});

it('outro caminho no domínio da associação volta ao início em vez de abrir o ERP', function () {
    $this->get('http://vivafibro.com.br/login')->assertRedirect('https://vivafibro.com.br');
});

it('o link do app do paciente abre no site, não volta ao início (ADR 0488)', function () {
    // O link que a associação entrega é {url_base}/paciente/{token}, e url_base é o site. O caminho
    // genérico do site não pode capturar o app nem o portal do Fisio que ele abre (incidente 2026-12-05:
    // o link levava à página inicial do VivaFibro).
    foreach (['vivafibro.com.br', 'uniafibro.com.br'] as $site) {
        expect(uniafibroRotaPara("https://{$site}/paciente/tok-exemplo"))->toBe('nucleopaciente.app.show');
        // A entrada do app da Play (sem token) também fica no app.
        expect(uniafibroRotaPara("https://{$site}/paciente"))->toBe('nucleopaciente.app.entrada');
        expect(uniafibroRotaPara("https://{$site}/.well-known/assetlinks.json"))->toBe('ponto.app_links.android');
        expect(uniafibroRotaPara("https://{$site}/fisio/p/tok-exemplo"))->toStartWith('fisio.portal.');
        // O resto do site segue voltando ao início.
        expect(uniafibroRotaPara("https://{$site}/login"))->toEndWith('.outros');
        expect(uniafibroRotaPara("https://{$site}/pacientes"))->toEndWith('.outros');
    }
});

it('os links que a associação divulga abrem no site: cadastro, confirmação com PIN e voucher', function () {
    // Os três saem com url_base (o site). Em 2026-12-14 o link de cadastro caía na página inicial.
    foreach (['vivafibro.com.br', 'uniafibro.com.br'] as $site) {
        expect(uniafibroRotaPara("https://{$site}/associacoes/entrar/abc1234567"))->toBe('associacoes.entrar.show');
        expect(uniafibroRotaPara("https://{$site}/associacoes/confirmar/tokExemplo"))->toBe('associacoes.confirmar.show');
        expect(uniafibroRotaPara("https://{$site}/associacoes/voucher/ABCDE-FGHIJ"))->toBe('associacoes.voucher.conferir');
        // As telas internas da associação seguem fora do site.
        expect(uniafibroRotaPara("https://{$site}/associacoes"))->toEndWith('.outros');
        expect(uniafibroRotaPara("https://{$site}/associacoes/1/cadastro-pelo-link"))->toEndWith('.outros');
    }
});

it('nos sites da rede as URLs (assets e redirect) ficam no próprio site, não em oimpresso.com', function () {
    // Incidente 2026-12-05: o app do paciente abria em vivafibro.com.br com o JavaScript vindo de
    // oimpresso.com, e o navegador bloqueava o módulo de outra origem (tela em branco).
    $raiz = fn (string $host) => \App\Providers\AppServiceProvider::raizDaRequisicao('https://oimpresso.com', $host);
    expect($raiz('vivafibro.com.br'))->toBe('https://vivafibro.com.br');
    expect($raiz('uniafibro.com.br'))->toBe('https://uniafibro.com.br');
    expect($raiz('VivaFibro.com.br'))->toBe('https://vivafibro.com.br');
    // Fora dos sites, a raiz segue app.url.
    expect($raiz('oimpresso.com'))->toBe('https://oimpresso.com');
    expect($raiz('www.vivafibro.com.br'))->toBe('https://oimpresso.com');
    expect($raiz(''))->toBe('https://oimpresso.com');
});

it('as rotas da Uniafibro não capturam oimpresso.com', function () {
    expect(uniafibroRotaPara('http://uniafibro.com.br/'))->toBe('uniafibro.home');
    expect(uniafibroRotaPara('http://vivafibro.com.br/'))->toBe('vivafibro.home');
    expect((string) uniafibroRotaPara('https://oimpresso.com/'))->not->toStartWith('uniafibro.');
    expect((string) uniafibroRotaPara('https://oimpresso.com/login'))->not->toStartWith('uniafibro.');
    expect(uniafibroRotaPara('https://oimpresso.com/privacidade'))->toBe('publico.privacidade');
});

it('o logo existe no public/', function () {
    expect(is_file(public_path('uniafibro/logo.png')))->toBeTrue();
});

it('direitos: cita as leis com número e não promete equiparação automática', function () {
    $html = uniafibroHtml();

    // Fontes conferidas no texto oficial (Planalto · Alesc/TJSC) em 2026-11-12.
    expect($html)->toContain('Lei 15.176/2025');
    expect($html)->toContain('Lei 14.705/2023');
    expect($html)->toContain('Lei estadual 18.928/2024');
    expect($html)->toContain('avaliação');
    expect($html)->toContain('biopsicossocial');
    expect($html)->toContain('não é automática');
    // Conteúdo de saúde e de direitos é informativo — o aviso não pode sumir.
    expect($html)->toContain('não substitui a consulta');
    expect($html)->toContain('não substitui orientação jurídica');
});

it('quem somos: só entidades, sem nome de dirigente, com as sete associações em destaque equivalente', function () {
    $html = uniafibroHtml();

    expect($html)->not->toContain('Giselli');
    expect($html)->toContain('A história de cada associação');
    expect($html)->toContain('href="/rede/agfesc"');
    expect($html)->toContain('AMASF');
    $ini = strpos($html, 'class="membros"');
    $lista = substr($html, $ini, strpos($html, '</ul>', $ini) - $ini);
    foreach (['AGFESC', 'AFIBROMAR', 'AFICOR', 'AREFI', 'AFASJ', 'AFAGAS', 'ASCAF'] as $sigla) {
        expect($lista)->toContain('<strong>'.$sigla.'</strong>');
    }
    // ACPFA não está na rede (decisão [W] 2026-11-23).
    expect($lista)->not->toContain('ACPFA');
    // Cada associação está num <li> próprio e todo link da lista é um Instagram aberto.
    expect(substr_count($lista, '<li>'))->toBe(7);
    preg_match_all('/href="([^"]+)"/', $lista, $links);
    foreach ($links[1] as $link) {
        expect($link)->toStartWith('https://www.instagram.com/');
    }
});

it('quem somos conta a história de cada associação, cada uma com o Instagram oficial', function () {
    $html = uniafibroHtml();

    $ini = strpos($html, 'Associações de Santa Catarina com página completa');
    expect($ini)->not->toBeFalse();
    $bloco = substr($html, $ini, strpos($html, 'A causa em números', $ini) - $ini);
    foreach (['AGFESC Girassóis', 'AFICOR', 'AREFI', 'AFIBROMAR', 'AFASJ', 'AFAGAS', 'ASCAF'] as $nome) {
        expect($bloco)->toContain('<h3>'.$nome.'</h3>');
    }
    preg_match_all('/<div class="cartao">(.*?)<\/div>/s', $bloco, $cartoes);
    expect(count($cartoes[1]))->toBe(7);
    foreach ($cartoes[1] as $cartao) {
        expect($cartao)->toMatch('/href="https:\/\/www\.instagram\.com\/[a-z0-9_.]+\/"/');
    }
});

it('a rede diz em quantas mesorregiões está e quais faltam', function () {
    $html = uniafibroHtml();

    expect($html)->toContain('4 das 6 mesorregiões de Santa Catarina');
    expect($html)->toContain('O Norte e a Serra são os próximos');
});

it('AFICOR cita a Lei estadual 19.025/2024, não o projeto de lei', function () {
    $html = uniafibroHtml();

    expect($html)->toContain('Lei 19.025');
    expect($html)->toContain('leis.alesc.sc.gov.br/ato-normativo/22526');
    expect($html)->not->toContain('PL 113/2024');
});

it('prevalência vem de estudo de prevalência e não repete o número sem fonte', function () {
    $html = uniafibroHtml();

    expect($html)->toContain('scielo.br/j/brjp/a/P4BYQRctt5MDZPRSQ8t7mCD');
    // O número de SC é a mesma estimativa aplicada à população do IBGE, com as duas fontes.
    expect($html)->toContain('cerca de 166 mil pessoas');
    expect($html)->toContain('ibge.gov.br/cidades-e-estados/sc');
    expect($html)->not->toContain('2,5%');
    expect($html)->not->toContain('perto de 3%');
});

it('texto: nada de "portadoras" visível nem de palavras coladas', function () {
    $html = uniafibroHtml();
    $visivel = preg_replace('/href="[^"]*"/', '', $html);

    expect($visivel)->not->toMatch('/portador/i');
    expect($html)->not->toMatch('/associaçãoda|regiãooutras|Cunhafundadora/');
});

it('vozes: só falas publicadas, cada uma com o link da matéria', function () {
    $html = uniafibroHtml();

    expect($html)->toContain('Vozes da fibromialgia');
    // Cada depoimento é uma <figure class="voz"> com link para a fonte pública.
    preg_match_all('/<figure class="voz[^"]*">(.*?)<\/figure>/s', $html, $m);
    expect(count($m[1]))->toBeGreaterThanOrEqual(3);
    foreach ($m[1] as $fig) {
        expect($fig)->toMatch('/href="https:\/\/[^"]+"/');
    }
});

it('usa a logomarca oficial no topo e o símbolo no ícone da aba', function () {
    $html = uniafibroHtml();

    expect($html)->toContain('src="/uniafibro/logomarca.png"');
    expect($html)->toContain('href="/uniafibro/favicon.png"');
    expect(is_file(public_path('uniafibro/logomarca.png')))->toBeTrue();
    expect(is_file(public_path('uniafibro/favicon.png')))->toBeTrue();
});

it('conquistas: cada marco da luta pelas leis aponta o documento oficial', function () {
    $html = uniafibroHtml();

    expect($html)->toContain('Conquistas: a luta pelas leis');
    expect($html)->toContain('Lei 8.394/2023');
    $ini = strpos($html, 'id="conquistas"');
    $fim = strpos($html, '</section>', $ini);
    preg_match_all('/<li[^>]*><span class="ano">.*?<\/li>/s', substr($html, $ini, $fim - $ini), $m);
    expect(count($m[0]))->toBeGreaterThanOrEqual(5);
    foreach ($m[0] as $marco) {
        expect($marco)->toContain('class="fonte"');
    }
});

it('cuidado em equipe: lista as seis áreas e diz que tem tratamento mas não tem cura', function () {
    $html = uniafibroHtml();

    expect($html)->toContain('id="cuidado"');
    foreach (['Médico', 'Fisioterapia', 'Educação física', 'Psicologia', 'Nutrição', 'Assistência social'] as $area) {
        expect($html)->toContain('<h3>'.$area.'</h3>');
    }
    expect($html)->toContain('tem tratamento, mas não tem cura');
});

it('a rede: associação mantém nome, diretoria e CNPJ e sabe como entrar', function () {
    $html = uniafibroHtml();

    expect($html)->toContain('id="rede"');
    expect($html)->toContain('continua com seu nome, sua diretoria e seu CNPJ');
    expect($html)->toContain('Lei estadual 18.162/2021');
    expect($html)->toContain('Sua associação quer a página dela?');
});

it('app: descreve o portal (check-in, FIQR, link + PIN) sem prometer teleconsulta', function () {
    $html = uniafibroHtml();
    $ini = strpos($html, 'id="app"');
    $secao = substr($html, $ini, strpos($html, '</section>', $ini) - $ini);

    expect($secao)->toContain('check-in');
    expect($secao)->toContain('FIQR');
    expect($secao)->toContain('PIN');
    expect($secao)->not->toMatch('/teleconsulta|videochamada|consulta por vídeo/i');
});

it('perguntas frequentes e o aviso de que o site não substitui orientação médica', function () {
    $html = uniafibroHtml();

    expect($html)->toContain('id="duvidas"');
    preg_match_all('/<details>/', $html, $m);
    expect(count($m[0]))->toBeGreaterThanOrEqual(5);
    expect($html)->toContain('Este site não substitui orientação médica.');
});

it('SEO: description e Open Graph próprios', function () {
    $html = uniafibroHtml();

    expect($html)->toMatch('/<meta name="description" content="[^"]{80,}">/');
    expect($html)->toContain('<meta property="og:title"');
    expect($html)->toContain('<meta property="og:description"');
    expect($html)->toContain('<link rel="canonical" href="https://uniafibro.com.br/">');
});

it('atendimento: começa pelo posto de saúde e lista os serviços de referência com fonte', function () {
    $html = uniafibroHtml();

    expect($html)->toContain('Onde buscar atendimento em SC');
    expect($html)->toContain('Unidade Básica de Saúde');
    expect($html)->toContain('<table class="servicos">');
    expect($html)->toContain('saude.sc.gov.br');
});

it('apresenta o site como plataforma independente, não como entidade', function () {
    $html = uniafibroHtml();
    expect($html)->not->toContain('Em formação');
    expect($html)->toContain('Não é uma entidade e não fala em nome de nenhuma');
});

it('o www responde 301 para o mesmo caminho no domínio sem www, cada site no seu', function () {
    $this->get('http://www.uniafibro.com.br/rede?x=1')->assertStatus(301)->assertRedirect('https://uniafibro.com.br/rede?x=1');
    $this->get('http://www.vivafibro.com.br/direitos')->assertStatus(301)->assertRedirect('https://vivafibro.com.br/direitos');
    $this->get('http://uniafibro.com.br/rede')->assertOk();
});

it('dois sites: uniafibro.com.br é o institucional e vivafibro.com.br o comercial', function () {
    $uni = $this->get('http://uniafibro.com.br/')->assertOk();
    expect($uni->baseResponse->getFile()->getRealPath())->toBe(realpath(resource_path('uniafibro/home.html')));
    $viva = $this->get('http://vivafibro.com.br/')->assertOk();
    // o comercial sai do vivafibro/home.html com os preços da config (C1-04): nenhum marcador sobra
    expect($viva->getContent())->toContain('Você no centro.')
        ->toContain('R$ '.\App\Services\VivaFibro\Planos::mensal('associacao', 0).'<span')
        ->toContain('até '.\App\Services\VivaFibro\Planos::faixas()[0].' ativos')
        ->toContain(config('vivafibro.trial_dias').' dias grátis')
        ->toContain('Acima de '.last(\App\Services\VivaFibro\Planos::faixas()).' associados')
        ->toContain('você paga '.\App\Services\VivaFibro\Planos::meses('anual').' meses')
        ->not->toContain('{{vf:');
});

it('a página do comercial é a landing do manual, com a marca VivaFibro e sem terceiros', function () {
    $html = (string) file_get_contents(resource_path('vivafibro/home.html'));
    expect($html)->toContain('Você no centro.<br>A equipe ao redor.')
        ->toContain('Seus direitos, explicados sem juridiquês.')
        ->toContain('id="planos"')
        ->toContain('VivaFibro é uma plataforma da WR Sistemas.')
        ->toContain('<link rel="canonical" href="https://vivafibro.com.br/">')
        ->toContain('/uniafibro/fontes/plus-jakarta-sans-latin-wght-normal.woff2')
        ->not->toContain('>Uniafibro<')
        ->not->toContain('[PREÇO]')
        ->not->toContain('href="#"')
        ->not->toMatch('/<script|fonts\.googleapis|googletagmanager|gtag\(|fbq\(/i');
    foreach (['vivafibro-logomarca.png', 'vivafibro-simbolo-180.png', 'vivafibro-favicon.png', 'vivafibro-app.png', 'vivafibro-simbolo.svg', 'direitos-vivafibro.css', 'fontes/plus-jakarta-sans-latin-wght-normal.woff2'] as $f) {
        expect(is_file(public_path('uniafibro/'.$f)))->toBeTrue();
    }
});

it('as páginas geradas levam a marca do domínio', function () {
    $uni = $this->get('http://uniafibro.com.br/direitos')->assertOk()->getContent();
    expect($uni)->toContain('— Uniafibro</title>')
        ->toContain('/uniafibro/direitos.css')
        ->toContain('<link rel="canonical" href="https://uniafibro.com.br/direitos">')
        ->not->toContain('VivaFibro');
    $viva = $this->get('http://vivafibro.com.br/direitos')->assertOk()->getContent();
    expect($viva)->toContain('— VivaFibro</title>')
        ->toContain('/uniafibro/direitos-vivafibro.css')
        ->toContain('/uniafibro/vivafibro-simbolo.svg')
        ->toContain('<link rel="canonical" href="https://vivafibro.com.br/direitos">')
        ->not->toContain('>Uniafibro<')
        ->not->toContain('#6b3fa0');
});
