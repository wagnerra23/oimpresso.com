<?php

declare(strict_types=1);

use App\Support\Uniafibro\Conteudo;
use App\Support\Uniafibro\Layout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * /direitos da Uniafibro (https://vivafibro.com.br/direitos): páginas geradas de Markdown.
 * Ver memory/requisitos/Site/RUNBOOK-uniafibro.md §6.
 *
 * Sem tenant e sem banco (sqlite-safe). Os testes apontam uma pasta de exemplo, para não
 * depender do texto real das páginas, que muda a cada revisão.
 */
beforeEach(function () {
    config(['uniafibro.pasta_conteudo' => base_path('tests/fixtures/uniafibro-direitos')]);
    config(['uniafibro.contatos' => [
        'wagner' => ['whatsapp' => '', 'email' => ''],
        'giselli' => ['whatsapp' => '', 'email' => ''],
    ]]);
});

function uniafibroDireitosRota(string $url): ?string
{
    try {
        return Route::getRoutes()->match(Request::create($url))->getName();
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
        return null;
    }
}

it('o índice /direitos abre sem login, com as duas seções, a busca e o aviso', function () {
    $this->assertGuest();

    $html = $this->get('http://vivafibro.com.br/direitos')->assertOk()->getContent();

    expect($html)->toStartWith('<!DOCTYPE html>');
    expect($html)->toContain('id="direitos"');
    expect($html)->toContain('id="guias"');
    expect($html)->toContain('href="/direitos/exemplo-direito"');
    expect($html)->toContain('href="/direitos/exemplo-guia"');
    expect($html)->toContain('role="search"');
    expect($html)->toContain('não é consultoria jurídica');
});

it('a página traz título, data de revisão, PDF, índice lateral, aviso e fontes', function () {
    $html = $this->get('http://vivafibro.com.br/direitos/exemplo-direito')->assertOk()->getContent();

    expect($html)->toContain('<h1>Exemplo de direito</h1>');
    expect($html)->toContain('Revisado em 15/11/2026');
    expect($html)->toContain('href="/direitos/exemplo-direito.pdf"');
    expect($html)->toContain('<h2 id="atendimento-no-sus">');
    expect($html)->toContain('<a href="#atendimento-no-sus">Atendimento no SUS</a>');
    expect($html)->toContain('não é consultoria jurídica');
    expect($html)->toContain('Fontes oficiais');
    expect($html)->toContain('https://www.planalto.gov.br/exemplo');
});

it('não carrega script nem rastreador, nem o que vier escrito como HTML no .md', function () {
    foreach (['/direitos', '/direitos/exemplo-direito', '/direitos?q=sus'] as $caminho) {
        $html = $this->get('http://vivafibro.com.br'.$caminho)->getContent();

        expect($html)->not->toContain('<script');
        expect($html)->not->toMatch('/googletagmanager|google-analytics|gtag\(|fbq\(/i');
    }
});

it('slug sem arquivo, ou com caractere fora do padrão, volta para /direitos', function () {
    $this->get('http://vivafibro.com.br/direitos/nao-existe')->assertRedirect('https://vivafibro.com.br/direitos');
    $this->get('http://vivafibro.com.br/direitos/nao-existe.pdf')->assertRedirect('https://vivafibro.com.br/direitos');
    // "_LEIA-ME" não casa o slug: cai no redirect geral do domínio.
    $this->get('http://vivafibro.com.br/direitos/_LEIA-ME')->assertRedirect('https://vivafibro.com.br');
});

it('o PDF da página é gerado no servidor', function () {
    $r = $this->get('http://vivafibro.com.br/direitos/exemplo-direito.pdf');

    $r->assertOk();
    expect((string) $r->headers->get('Content-Type'))->toContain('application/pdf');
    expect((string) $r->headers->get('Content-Disposition'))->toContain('uniafibro-exemplo-direito.pdf');
});

it('a busca acha palavra sem acento nem maiúscula e mostra o trecho', function () {
    $html = $this->get('http://vivafibro.com.br/direitos?q=CARTEIRINHA%20catarinense')->assertOk()->getContent();

    expect($html)->toContain('Resultado para');
    expect($html)->toContain('href="/direitos/exemplo-direito"');
    expect(Conteudo::buscar('limitacoes'))->toHaveCount(1);
    expect(Conteudo::buscar('palavra-que-nao-existe'))->toBe([]);
});

it('contatos vazios: nem botão do WhatsApp nem bloco de contato no rodapé', function () {
    $html = $this->get('http://vivafibro.com.br/direitos')->getContent();

    expect($html)->not->toContain('wa.me');
    expect($html)->not->toContain('mailto:');
    expect($html)->not->toContain('id="t-contato"');
});

it('contatos preenchidos aparecem sem o nome da pessoa e e-mail inválido é ignorado', function () {
    config(['uniafibro.contatos' => [
        'wagner' => ['whatsapp' => '', 'email' => 'contato@exemplo.org'],
        'giselli' => ['whatsapp' => '+55 (48) 99999-0000', 'email' => 'isto nao e email'],
    ]]);

    $html = $this->get('http://vivafibro.com.br/direitos')->getContent();

    expect(Layout::whatsapp())->toContain('href="https://wa.me/5548999990000"');
    expect($html)->toContain('id="t-contato"');
    expect($html)->toContain('href="mailto:contato@exemplo.org"');
    expect($html)->not->toContain('isto nao e email');
    // A chave do slot é só interna: o site não mostra nome de dirigente.
    expect($html)->not->toMatch('/wagner|giselli/i');
});

it('as rotas /direitos não capturam oimpresso.com', function () {
    expect(uniafibroDireitosRota('http://vivafibro.com.br/direitos'))->toBe('uniafibro.direitos');
    expect(uniafibroDireitosRota('http://vivafibro.com.br/direitos/exemplo-direito'))->toBe('uniafibro.direitos.pagina');
    expect(uniafibroDireitosRota('http://vivafibro.com.br/direitos/exemplo-direito.pdf'))->toBe('uniafibro.direitos.pdf');
    expect((string) uniafibroDireitosRota('https://oimpresso.com/direitos'))->not->toStartWith('uniafibro.');
    expect(uniafibroDireitosRota('https://oimpresso.com/privacidade'))->toBe('publico.privacidade');
});

it('a home tem os 10 itens do menu (com A rede e Notícias), destaca Direitos e tem o botão grande no topo', function () {
    $home = (string) file_get_contents(resource_path('uniafibro/home.html'));
    $ini = strpos($home, '<nav class="nav"');
    $menu = substr($home, $ini, strpos($home, '</nav>', $ini) - $ini);

    preg_match_all('/<li>/', $menu, $m);
    expect(count($m[0]))->toBe(10);
    expect($menu)->toContain('<a href="/rede">A rede</a>');
    expect($menu)->toContain('<a href="/noticias">Notícias</a>');
    expect($menu)->toMatch('/<a class="destaque" href="\/direitos">.*Direitos<\/a>/');
    expect($home)->toMatch('/class="btn btn-claro btn-grande" href="\/direitos">.*Seus Direitos<\/a>/');
    // O botão vem antes do lema, no topo. Busca pelos ELEMENTOS do corpo: a classe também está no
    // CSS do <head> e o lema também está na meta description.
    $botao = strpos($home, '<p class="topo-direitos">');
    $lema = strpos($home, '<p class="lema">');
    expect($botao)->toBeInt();
    expect($lema)->toBeInt();
    expect($botao)->toBeLessThan($lema);
    // Portal da Associada só entra quando existir (onda 6 da ADR 0451). Olha só a lista de links:
    // o comentário HTML acima do menu cita o Portal de propósito.
    $links = substr($menu, strpos($menu, '<ul>'), strpos($menu, '</ul>') - strpos($menu, '<ul>'));
    expect($links)->not->toMatch('/portal/i');
});

it('a pasta real de conteúdo só tem arquivos com frontmatter completo', function () {
    config(['uniafibro.pasta_conteudo' => resource_path('uniafibro/direitos')]);

    foreach (Conteudo::todas() as $secao => $paginas) {
        foreach ($paginas as $p) {
            foreach (['title', 'resumo', 'secao', 'ordem', 'updated_at', 'disclaimer_version', 'fontes'] as $campo) {
                expect($p['meta'])->toHaveKey($campo);
            }
            expect($p['meta']['fontes'])->not->toBeEmpty();
            expect((int) $p['meta']['disclaimer_version'])->toBe(Layout::AVISO_VERSAO);
        }
    }
    expect(Conteudo::existe('_LEIA-ME'))->toBeFalse();
});

it('as páginas de lei abrem e citam a fonte oficial de cada lei', function () {
    config(['uniafibro.pasta_conteudo' => resource_path('uniafibro/direitos')]);

    $federal = $this->get('http://vivafibro.com.br/direitos/lei-federal')->assertOk()->getContent();
    expect($federal)->toContain('planalto.gov.br/ccivil_03/_ato2023-2026/2023/lei/L14705.htm');
    expect($federal)->toContain('planalto.gov.br/ccivil_03/_ato2023-2026/2025/lei/L15176.htm');
    // No .md a frase quebra de linha ("não é\nautomático"); o HTML mantém a quebra.
    expect($federal)->toMatch('/não é\s+automático/u');

    $sc = $this->get('http://vivafibro.com.br/direitos/lei-estadual-sc')->assertOk()->getContent();
    expect($sc)->toContain('ADI 5033647-81.2025.8.24.0000');
    expect($sc)->toContain('fcee.sc.gov.br');
});

it('nenhum texto afirma validade da carteira que a lei e a FCEE não informam', function () {
    // A Lei 18.928/2024 sancionada não traz prazo; o "5 anos" era do projeto original (PL 068/2023).
    expect((string) file_get_contents(resource_path('uniafibro/home.html')))->not->toContain('Vale por 5 anos');
    expect((string) file_get_contents(resource_path('uniafibro/direitos/lei-estadual-sc.md')))->not->toMatch('/vale por \d+ anos/i');
});

it('INSS: diz que não há isenção de IR para fibromialgia e aponta a lista oficial', function () {
    config(['uniafibro.pasta_conteudo' => resource_path('uniafibro/direitos')]);

    $html = $this->get('http://vivafibro.com.br/direitos/inss')->assertOk()->getContent();

    expect($html)->toContain('Imposto de renda: não há isenção para fibromialgia');
    expect($html)->toContain('planalto.gov.br/ccivil_03/leis/l7713.htm');
    expect($html)->toContain('não é');
    expect($html)->toContain('garantido');
    // INSS é federal: a Defensoria é a da União.
    expect($html)->toContain('Defensoria Pública da União');
});

it('trabalho: estabilidade só no caso acidentário, sem prometê-la pela fibromialgia', function () {
    config(['uniafibro.pasta_conteudo' => resource_path('uniafibro/direitos')]);

    $html = $this->get('http://vivafibro.com.br/direitos/trabalho')->assertOk()->getContent();

    expect($html)->toContain('acidente do trabalho');
    expect($html)->toContain('A fibromialgia, por si só, <strong>não</strong> dá estabilidade');
    expect($html)->toContain('planalto.gov.br/ccivil_03/leis/l9029.htm');
});

it('como pedir: Meu INSS, CadÚnico antes do BPC, FCEE Digital e ajuda gratuita', function () {
    config(['uniafibro.pasta_conteudo' => resource_path('uniafibro/direitos')]);

    $html = $this->get('http://vivafibro.com.br/direitos/como-pedir')->assertOk()->getContent();

    expect($html)->toContain('Pedir Benefício por Incapacidade');
    expect($html)->toContain('Primeiro o CadÚnico');
    expect($html)->toContain('FCEE Digital');
    expect($html)->toContain('dpu.def.br/previdencia');
    expect($html)->toContain('defensoria.sc.def.br');
});

it('guias práticos: os 11 guias abrem na seção Guias, sem prometer carteira nacional', function () {
    config(['uniafibro.pasta_conteudo' => resource_path('uniafibro/direitos')]);

    $slugs = array_map(fn ($p) => $p['slug'], Conteudo::todas()['guias']);
    expect($slugs)->toBe([
        'carteira-cipf', 'laudo-medico', 'modelos-requerimento', 'perguntas-frequentes',
        'identidade-simbolo-pcd', 'cnh-carro-automatico', 'isencao-ipva-icms', 'carro-novo-isencao', 'vaga-estacionamento',
        'pericia-inss', 'roteiro-atendimento',
    ]);

    foreach ($slugs as $slug) {
        $this->get('http://vivafibro.com.br/direitos/'.$slug)->assertOk();
    }
    $cipf = $this->get('http://vivafibro.com.br/direitos/carteira-cipf')->getContent();
    expect($cipf)->toContain('Não existe carteira <strong>nacional</strong>');
});

it('roteiro de atendimento: não promete resultado, encaminha risco ao CVV e publica as duas apostilas', function () {
    config(['uniafibro.pasta_conteudo' => resource_path('uniafibro/direitos')]);

    $html = $this->get('http://vivafibro.com.br/direitos/roteiro-atendimento')->assertOk()->getContent();

    expect($html)->toContain('Nunca prometa resultado');
    expect($html)->toContain('CVV, 188');
    expect($html)->toContain('/uniafibro/apostilas/apostila-1-carteira-cipf.pdf');
    expect($html)->toContain('/uniafibro/apostilas/apostila-2-inss-aposentadoria-pcd.pdf');
    expect($html)->toContain('/uniafibro/apostilas/apostila-3-direitos-fibromialgia-sc.pdf');
});

it('carteira CIPF: explica a matriz do modelo estadual e o limite de 500 pontos', function () {
    config(['uniafibro.pasta_conteudo' => resource_path('uniafibro/direitos')]);

    $html = $this->get('http://vivafibro.com.br/direitos/carteira-cipf')->assertOk()->getContent();

    expect($html)->toContain('ACR 2016');
    expect($html)->toContain('equipe pode concluir pela equiparação para a carteira.');
    expect($html)->toContain('/uniafibro/oficiais/ses-laudo-biopsicossocial-cipf-deliberacao-500-2026.pdf');
});

it('modelos: avisam que não são formulário oficial e apontam o modelo da FCEE', function () {
    config(['uniafibro.pasta_conteudo' => resource_path('uniafibro/direitos')]);

    $html = $this->get('http://vivafibro.com.br/direitos/modelos-requerimento')->assertOk()->getContent();

    expect($html)->toContain('<strong>não</strong> são formulários oficiais');
    // Central de documentos: uma linha por pedido, com o formulário do órgão e o guia.
    expect($html)->toContain('Todos os documentos, por órgão');
    expect($html)->toContain('<table class="doc-cartoes">');
    // Cada dado leva o nome da coluna, para a linha virar cartão no celular sem perder o rótulo.
    expect($html)->toContain('data-label="Órgão"');
    expect($html)->toContain('data-label="Modelo da VivaFibro"');
    expect($html)->toContain('href="/direitos/isencao-ipva-icms"');
    expect($html)->toContain('fcee.sc.gov.br/informacoes/beneficios-para-pessoas-com-deficiencia');
    // As linhas para preencher à mão não podem virar itálico nem linha horizontal no Markdown.
    expect($html)->not->toContain('<em>');
    expect($html)->not->toContain('<hr');
});

it('guias de documentos: identidade, CNH, IPVA/ICMS, carro novo e vaga abrem com o ponto principal', function () {
    config(['uniafibro.pasta_conteudo' => resource_path('uniafibro/direitos')]);

    $id = $this->get('http://vivafibro.com.br/direitos/identidade-simbolo-pcd')->assertOk()->getContent();
    expect($id)->toContain('pessoa com deficiência física');
    expect($id)->toContain('só na versão digital');

    $cnh = $this->get('http://vivafibro.com.br/direitos/cnh-carro-automatico')->assertOk()->getContent();
    expect($cnh)->toContain('Junta Médica Especial');
    expect($cnh)->toContain('não serve');

    $ipva = $this->get('http://vivafibro.com.br/direitos/isencao-ipva-icms')->assertOk()->getContent();
    expect($ipva)->toContain('dois profissionais');
    expect($ipva)->toContain('596');

    $carro = $this->get('http://vivafibro.com.br/direitos/carro-novo-isencao')->assertOk()->getContent();
    expect($carro)->toContain('Até 31/12/2026: IPI');
    expect($carro)->toContain('antes</strong> da nota fiscal');

    $vaga = $this->get('http://vivafibro.com.br/direitos/vaga-estacionamento')->assertOk()->getContent();
    expect($vaga)->toContain('Credencial em papel');
});

it('guia da perícia do INSS: abre com os erros comuns, as tabelas e os modelos para o perito', function () {
    config(['uniafibro.pasta_conteudo' => resource_path('uniafibro/direitos')]);

    $html = $this->get('http://vivafibro.com.br/direitos/pericia-inss')->assertOk()->getContent();
    expect($html)->toContain('os 9 erros mais comuns');
    expect($html)->toContain('<table');
    expect($html)->toContain('Folha D: requerimento de registro no laudo pericial');
    // Os títulos não trazem número próprio: o índice lateral já numera (evita "2. 1. Por que...").
    expect($html)->not->toContain('>1. Por que o INSS nega');
    // As listas de conferir vieram de caixinhas do documento-base: no site são lista comum.
    expect($html)->not->toContain('[ ]');

    $this->get('http://vivafibro.com.br/direitos/pericia-inss.pdf')->assertOk();
});

it('leis da sua cidade: Criciúma com as leis conferidas, logo depois da lei estadual', function () {
    config(['uniafibro.pasta_conteudo' => resource_path('uniafibro/direitos')]);

    $slugs = array_map(fn ($p) => $p['slug'], Conteudo::todas()['direitos']);
    expect(array_slice($slugs, 0, 3))->toBe(['lei-federal', 'lei-estadual-sc', 'leis-municipais']);

    $html = $this->get('http://vivafibro.com.br/direitos/leis-municipais')->assertOk()->getContent();
    expect($html)->toContain('Lei 7.764, de 12 de agosto de 2020');
    expect($html)->toContain('Lei 8.394, de 13 de julho de 2023');
    expect($html)->toContain('em verificação');
});

it('todo link para outra página de /direitos aponta para um .md que existe', function () {
    $quebrados = [];
    $total = 0;
    foreach (glob(resource_path('uniafibro/direitos/*.md')) as $arquivo) {
        preg_match_all('#\]\(/direitos/([a-z0-9-]+)\)#', (string) file_get_contents($arquivo), $m);
        foreach ($m[1] as $slug) {
            $total++;
            if (! is_file(resource_path('uniafibro/direitos/'.$slug.'.md'))) {
                $quebrados[] = basename($arquivo).' → '.$slug;
            }
        }
    }
    expect($total)->toBeGreaterThan(0);
    expect($quebrados)->toBe([]);
});

it('todo link para arquivo do próprio site (/uniafibro/...) aponta para arquivo que existe em public/', function () {
    $quebrados = [];
    $total = 0;
    foreach (glob(resource_path('uniafibro/direitos/*.md')) as $arquivo) {
        preg_match_all('#\]\((/uniafibro/[^)\s]+)\)#', (string) file_get_contents($arquivo), $m);
        foreach ($m[1] as $caminho) {
            $total++;
            if (! is_file(public_path(ltrim($caminho, '/')))) {
                $quebrados[] = basename($arquivo).' → '.$caminho;
            }
        }
    }

    expect($total)->toBeGreaterThan(0);
    expect($quebrados)->toBe([]);
});

it('tabelas de até 3 colunas seguem tabela no computador; as de 4 ou mais viram cartões', function () {
    $tres = '<table>
<thead>
<tr>
<th>A</th>
<th>B</th>
<th>C</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>2</td>
<td>3</td>
</tr>
</tbody>
</table>';
    // Até 3 colunas: continua <table> simples, mas cada célula leva o rótulo para o celular.
    $saida3 = \App\Support\Uniafibro\Conteudo::cartoes($tres);
    expect($saida3)->not->toContain('doc-cartoes');
    expect($saida3)->toContain('<td data-label="B">2</td>');

    $quatro = str_replace(['<th>C</th>', '<td>3</td>'], ['<th>C</th>
<th>D &amp; E</th>', '<td>3</td>
<td>4</td>'], $tres);
    $saida = \App\Support\Uniafibro\Conteudo::cartoes($quatro);
    expect($saida)->toContain('<table class="doc-cartoes">');
    expect($saida)->toContain('<td data-label="A">1</td>');
    expect($saida)->toContain('<td data-label="D &amp; E">4</td>');
});

it('home e páginas de direitos: fundo claro por padrão, botão Escuro, menu do celular e as mesmas fontes', function () {
    config(['uniafibro.pasta_conteudo' => resource_path('uniafibro/direitos')]);
    $home = (string) file_get_contents(resource_path('uniafibro/home.html'));
    $pagina = $this->get('http://vivafibro.com.br/direitos/inss')->assertOk()->getContent();
    $css = (string) file_get_contents(public_path('uniafibro/direitos.css'));

    foreach ([$home, $pagina] as $html) {
        expect($html)->toContain('id="tema-claro" checked');
        expect($html)->toContain('id="tema-escuro"');
        expect($html)->toContain('<label for="menu-abre" class="menu-btn">Menu</label>');
    }
    // O escuro deixou de seguir o sistema: só entra pelo botão.
    expect($home)->not->toContain('prefers-color-scheme');
    expect($css)->not->toContain('prefers-color-scheme');
    expect($home)->toContain('/uniafibro/fontes/inter-latin-wght-normal.woff2');
    expect($css)->toContain('/uniafibro/fontes/source-serif-4-latin-wght-normal.woff2');
    // Sem rastreador: as fontes são do próprio site.
    expect($home)->not->toContain('fonts.googleapis');
});
