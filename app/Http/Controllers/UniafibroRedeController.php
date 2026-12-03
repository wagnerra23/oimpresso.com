<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Uniafibro\Layout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * Biblioteca de leis, páginas das associações da rede e notícias/agenda em uniafibro.com.br.
 * Dados em resources/uniafibro/rede.php (versionado; depois vem do painel das associações).
 * Sem banco, sem JavaScript, mesmo padrão calmo das páginas de Direitos ([W] aprovou a prévia
 * em 2026-11-30). Ver memory/requisitos/Site/RUNBOOK-uniafibro.md §7.
 */
class UniafibroRedeController extends Controller
{
    private const ICONE_LEI = '<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 3v18M7 21h10M5 7h14M5 7l-3 7a3 3 0 0 0 6 0L5 7ZM19 7l-3 7a3 3 0 0 0 6 0l-3-7Z"/></svg>';

    private const ICONE_AGENDA = '<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>';

    private const ICONE_NOTICIA = '<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 5h13v14H6a2 2 0 0 1-2-2V5Z"/><path d="M17 9h3v8a2 2 0 0 1-2 2"/><path d="M8 9h5M8 13h5"/></svg>';

    public const SLUG = '[a-z0-9-]{1,40}';

    /** @return array<string, mixed> */
    public static function dados(): array
    {
        $d = require resource_path('uniafibro/rede.php');
        // Biblioteca de leis do painel ([W] 2026-12-02): com leis marcadas "publicar no site", o site
        // passa a ler de lá; enquanto vazia, continua no arquivo.
        $leis = \Modules\Associacoes\Services\BibliotecaDeLeis::doSite();
        if ($leis !== null) {
            $d['leis'] = $leis;
        }

        return $d;
    }

    public function leis(): Response
    {
        $d = self::dados();
        $porNivel = ['federal' => '', 'estadual' => ''];
        foreach ($d['leis'] as $l) {
            if (isset($porNivel[$l['nivel']])) {
                $porNivel[$l['nivel']] .= self::lei($l);
            }
        }

        $cidades = '';
        foreach ($d['cidades'] as $slug => $c) {
            $a = $d['associacoes'][$c['associacao']] ?? null;
            $cidades .= '<li><a class="cidade" href="/direitos/leis/'.e($slug).'"><b>'.e($c['nome']).'</b>'
                .'<i>'.e($a ? $a['sigla'].' · '.$a['regiao'] : '').'</i>'.self::contagem(self::leisDaCidade($slug)).'</a></li>';
        }

        $miolo = '<main class="hub" id="conteudo"><header class="cabeca">'
            .self::trilha(['/direitos' => 'Direitos'])
            .'<h1>Biblioteca de leis</h1>'
            .'<p class="sub">Todas as leis sobre fibromialgia que valem em Santa Catarina, do Brasil inteiro até a sua cidade, reunidas pelas associações da rede. Cada uma com o link do texto oficial.</p>'
            .'</header>'
            .'<p class="rotulo-sec">Brasil</p><h2 class="sec">Valem em todo o país</h2><ul class="leis">'.$porNivel['federal'].'</ul>'
            .'<p class="rotulo-sec">Santa Catarina</p><h2 class="sec">Valem em todo o estado</h2><ul class="leis">'.$porNivel['estadual'].'</ul>'
            .'<p class="rotulo-sec">Municípios</p><h2 class="sec">Nas cidades da rede</h2>'
            .'<p class="sec-sub">A lei da cidade vale dentro do município: atendimento nas repartições, ônibus, estacionamento e direitos de quem é servidor da prefeitura.</p>'
            .'<ul class="cidades">'.$cidades.'</ul>'
            .self::convite('lei').Layout::aviso().'</main>';

        return $this->pagina('Biblioteca de leis', 'Leis sobre fibromialgia que valem em Santa Catarina: federais, estadual e das cidades da rede, com o link do texto oficial.', '/direitos/leis', 'direitos', $miolo);
    }

    public function cidade(string $slug): Response|RedirectResponse
    {
        $d = self::dados();
        $c = $d['cidades'][$slug] ?? null;
        if ($c === null) {
            return redirect(\App\Support\Uniafibro\Layout::base().'/direitos/leis');
        }
        $a = $d['associacoes'][$c['associacao']] ?? null;
        $leis = self::leisDaCidade($slug);
        $vigor = count(array_filter($leis, fn ($l) => $l['situacao'] === 'vigor'));
        $verif = count($leis) - $vigor;

        $fatos = '';
        if ($leis !== []) {
            $fatos .= '<li><strong>'.$vigor.'</strong> '.($vigor === 1 ? 'lei em vigor' : 'leis em vigor').'</li>';
            if ($verif > 0) {
                $fatos .= '<li><strong>'.$verif.'</strong> em verificação</li>';
            }
        }
        if ($a) {
            $fatos .= '<li>Associação da região: <a href="/rede/'.e($c['associacao']).'">'.e($a['sigla']).'</a></li>';
        }

        $lista = $leis === []
            ? self::vazio(self::ICONE_LEI, 'Nenhuma lei enviada ainda', 'Se '.e($c['nome']).' tem lei sobre fibromialgia, a associação da região envia e a Uniafibro confere no site oficial antes de publicar. Enquanto isso, valem a <a href="/direitos/leis">lei federal e a estadual</a>.')
            : '<ul class="leis">'.implode('', array_map([self::class, 'lei'], $leis)).'</ul>';

        $miolo = '<main class="hub" id="conteudo"><header class="cabeca">'
            .self::trilha(['/direitos' => 'Direitos', '/direitos/leis' => 'Biblioteca de leis'])
            .'<h1>Leis de '.e($c['nome']).'</h1>'
            .'<p class="sub">O que a cidade garante para quem tem fibromialgia, além da lei federal e da estadual.</p>'
            .($fatos === '' ? '' : '<ul class="fatos">'.$fatos.'</ul>')
            .'</header>'.$lista.self::convite('lei').Layout::aviso().'</main>';

        return $this->pagina('Leis de '.$c['nome'], 'Leis sobre fibromialgia em '.$c['nome'].', com o link do texto oficial.', '/direitos/leis/'.$slug, 'direitos', $miolo);
    }

    public function rede(): Response
    {
        $d = self::dados();
        $cartoes = '';
        foreach ($d['associacoes'] as $slug => $a) {
            $cartoes .= '<li><a class="cidade" href="/rede/'.e($slug).'"><b>'.e($a['sigla']).'</b>'
                .'<i>'.e($a['cidade'].' · '.$a['regiao']).'</i><span class="conta zero">'.e($a['nome']).'</span></a></li>';
        }

        $dir = self::diretorio();
        $porUf = [];
        foreach ($dir['associacoes'] as $x) {
            $porUf[$x['uf']][] = $x;
        }
        uksort($porUf, fn ($a, $b) => strcoll(self::UFS[$a] ?? $a, self::UFS[$b] ?? $b));
        $estados = '';
        foreach ($porUf as $uf => $lista) {
            usort($lista, fn ($a, $b) => strcoll($a['cidade'], $b['cidade']));
            $itens = '';
            foreach ($lista as $x) {
                $nome = e($x['nome']).($x['sigla'] !== '' && ! str_contains($x['nome'], $x['sigla']) ? ' ('.e($x['sigla']).')' : '');
                $onde = $x['cidade'] !== '' ? e($x['cidade']) : 'atuação estadual';
                $insta = $x['instagram'] !== '' ? ' · <a href="https://www.instagram.com/'.e($x['instagram']).'/" rel="noopener noreferrer">@'.e($x['instagram']).'</a>' : '';
                $itens .= '<li><strong>'.$nome.'</strong> — '.$onde.$insta.'</li>';
            }
            $n = count($lista);
            $estados .= '<li class="oport"><div class="oport-cab"><div><strong>'.e(self::UFS[$uf] ?? $uf).'</strong>'
                .'<span>'.$n.' '.($n === 1 ? 'associação ou grupo' : 'associações e grupos').'</span></div></div>'
                .'<details><summary>Ver a lista</summary><ul class="req">'.$itens.'</ul></details></li>';
        }

        $servicos = '';
        foreach ($dir['servicos'] as $x) {
            $servicos .= '<li class="oport"><div class="oport-cab"><div><strong>'.e($x['nome']).'</strong>'
                .'<span>'.e($x['cidade'].' · '.$x['uf']).'</span></div></div>'
                .'<p>'.e($x['oferece']).'</p>'
                .'<details><summary>Como chegar lá</summary><ul class="req"><li>'.e($x['acesso']).'</li>'
                .($x['endereco'] !== '' ? '<li>'.e($x['endereco']).'</li>' : '').'</ul>'
                .($x['fonte'] !== '' ? '<p class="por"><a href="'.e($x['fonte']).'" rel="noopener noreferrer">Fonte</a></p>' : '')
                .'</details></li>';
        }

        $total = count($dir['associacoes']);
        $miolo = '<main class="hub" id="conteudo"><header class="cabeca">'.self::trilha([])
            .'<h1>A rede</h1>'
            .'<p class="sub">'.$total.' associações e grupos de fibromialgia em '.count($porUf).' estados, conferidos na Receita Federal ou em fonte pública. '
            .'Cada um com o seu nome, a sua diretoria e a sua história; o site só os reúne num mapa.</p>'
            .'<p class="sub-link"><a href="/oportunidades">Oportunidades para as associações →</a></p>'
            .'</header>'
            .'<p class="rotulo-sec">Santa Catarina</p><h2 class="sec">Com página completa</h2>'
            .'<p class="sec-sub">Encontros, como entrar, o que oferecem e as leis da região.</p>'
            .'<ul class="cidades espaco">'.$cartoes.'</ul>'
            .'<p class="rotulo-sec">Brasil</p><h2 class="sec">Associações e grupos por estado</h2>'
            .'<p class="sec-sub">A sua associação não está aqui ou quer a página completa? É grátis: fale com a gente. Dados conferidos em '.e(self::dataLonga($dir['atualizado'])).'.</p>'
            .'<ul class="oports">'.$estados.'</ul>'
            .'<p class="rotulo-sec" id="servicos">Onde tratar</p><h2 class="sec">Serviços públicos que atendem fibromialgia</h2>'
            .'<p class="sec-sub">A porta de entrada quase sempre é a UBS: leve o laudo e peça o encaminhamento. Horários e regras mudam; ligue antes de ir.</p>'
            .'<ul class="oports">'.$servicos.'</ul>'
            .Layout::aviso().'</main>';

        return $this->pagina('A rede', 'Associações e grupos de fibromialgia do Brasil, por estado, e os serviços públicos que atendem.', '/rede', 'rede', $miolo);
    }

    /** @return array{atualizado: string, associacoes: list<array<string, string>>, servicos: list<array<string, string>>} */
    public static function diretorio(): array
    {
        return require resource_path('uniafibro/diretorio.php');
    }

    private const UFS = ['AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas', 'BA' => 'Bahia', 'CE' => 'Ceará', 'DF' => 'Distrito Federal', 'ES' => 'Espírito Santo', 'GO' => 'Goiás', 'MA' => 'Maranhão', 'MT' => 'Mato Grosso', 'MS' => 'Mato Grosso do Sul', 'MG' => 'Minas Gerais', 'PA' => 'Pará', 'PB' => 'Paraíba', 'PR' => 'Paraná', 'PE' => 'Pernambuco', 'PI' => 'Piauí', 'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte', 'RS' => 'Rio Grande do Sul', 'RO' => 'Rondônia', 'RR' => 'Roraima', 'SC' => 'Santa Catarina', 'SP' => 'São Paulo', 'SE' => 'Sergipe', 'TO' => 'Tocantins'];

    public function associacao(string $slug): Response|RedirectResponse
    {
        $d = self::dados();
        $a = $d['associacoes'][$slug] ?? null;
        if ($a === null) {
            return redirect(\App\Support\Uniafibro\Layout::base().'/rede');
        }
        $sigla = e($a['sigla']);
        $cidade = e($a['cidade']);
        $naoInformado = '<p class="nao-informado">Ainda não informado. Pergunte à '.$sigla.' pelo Instagram.</p>';

        $fatos = '<li>'.e($a['cidade'].' · '.$a['regiao']).'</li>'
            .($a['desde'] !== '' ? '<li>Desde <strong>'.e($a['desde']).'</strong></li>' : '')
            .'<li>Associação da rede Uniafibro</li>';

        $eventos = array_values(array_filter($d['eventos'], fn ($x) => ($x['associacao'] ?? '') === $slug));
        $noticias = array_values(array_filter($d['noticias'], fn ($x) => ($x['associacao'] ?? '') === $slug));

        $leis = [];
        $cidades = '';
        foreach ($d['cidades'] as $cs => $c) {
            if ($c['associacao'] === $slug) {
                $leis = array_merge($leis, self::leisDaCidade($cs));
                $cidades .= '<li><a href="/direitos/leis/'.e($cs).'"><b>'.e($c['nome']).'</b><span>leis da cidade</span></a></li>';
            }
        }

        // 1. Como participar (sempre aparece).
        $participar = '';
        foreach ([['Encontros', $a['encontros']], ['Como entrar', $a['como_entrar']], ['Mensalidade', $a['mensalidade']]] as [$rot, $txt]) {
            if ($txt !== '') {
                $participar .= '<div><dt>'.$rot.'</dt><dd>'.e($txt).'</dd></div>';
            }
        }
        $participar = $participar === '' ? $naoInformado : '<dl class="dados">'.$participar.'</dl>';

        // 3. O que oferece (sempre aparece).
        $oferece = $a['oferece'] === [] ? $naoInformado : self::itens($a['oferece']);

        // Transparência: só o que existe.
        $transp = '';
        if ($a['cnpj'] !== '') {
            $transp .= '<div><dt>CNPJ</dt><dd>'.e($a['cnpj']).'</dd></div>';
        }
        if ($a['desde'] !== '') {
            $transp .= '<div><dt>Fundação</dt><dd>'.e($a['desde']).'</dd></div>';
        }
        if ($a['utilidade_publica'] !== '') {
            $transp .= '<div><dt>Utilidade pública</dt><dd>'.e($a['utilidade_publica']).'</dd></div>';
        }
        if ($a['estatuto_url'] !== '') {
            $transp .= '<div><dt>Estatuto</dt><dd><a href="'.e($a['estatuto_url']).'" rel="noopener noreferrer">Ler o estatuto</a></dd></div>';
        }
        if ($a['contas_url'] !== '') {
            $transp .= '<div><dt>Prestação de contas</dt><dd><a href="'.e($a['contas_url']).'" rel="noopener noreferrer">Ver o relatório do ano</a></dd></div>';
        }

        $secao = fn (string $titulo, string $corpo) => '<section><h2>'.$titulo.'</h2>'.$corpo.'</section>';

        $principal = ($a['historia'] !== '' ? $secao('Quem somos', '<p class="historia">'.e($a['historia']).'</p>') : '')
            .(($a['linha_do_tempo'] ?? []) === [] ? '' : $secao('Nossa história', self::linhaDoTempo($a['linha_do_tempo'], $slug)))
            .(($a['fotos'] ?? []) === [] ? '' : $secao('Álbum', self::album($a['fotos'], $slug)))
            .$secao('Como participar', $participar)
            .$secao('O que oferece', $oferece)
            .$secao('Próximos encontros', $eventos === []
                ? self::vazio(self::ICONE_AGENDA, 'Nenhum encontro marcado por enquanto', "Os encontros, palestras e bazares da {$sigla} aparecem aqui, com data, horário e local, assim que a associação publicar.")
                : self::listaEventos($eventos, $d))
            .($noticias === [] ? '' : $secao('Notícias', self::listaNoticias($noticias, $d)))
            .$secao('Leis da região', $leis === []
                ? self::vazio(self::ICONE_LEI, 'Nenhuma lei enviada ainda', "Se {$cidade} tem lei sobre fibromialgia, a {$sigla} envia e a Uniafibro confere no site oficial antes de publicar. Enquanto isso, valem a <a href=\"/direitos/leis\">lei federal e a estadual</a>.")
                : '<ul class="leis">'.implode('', array_map([self::class, 'lei'], $leis)).'</ul>')
            .($a['conquistas'] === [] ? '' : $secao('Conquistas', self::itens($a['conquistas'])))
            .($a['parceiros'] === [] ? '' : $secao('Parceiros', self::itens($a['parceiros'])))
            .($a['diretoria'] === [] ? '' : $secao('Diretoria', self::itens($a['diretoria'])))
            .($transp === '' ? '' : $secao('Transparência', '<dl class="dados">'.$transp.'</dl>'))
            .($a['ajudar'] === [] ? '' : $secao('Como ajudar', self::itens($a['ajudar'])));

        // 4. Contato (sempre aparece): só canais DA associação.
        $contato = '<a class="botao" href="https://www.instagram.com/'.e($a['instagram']).'/" rel="noopener noreferrer">Instagram da '.$sigla.'</a>';
        if ($a['whatsapp'] !== '') {
            $contato .= '<a class="botao botao-linha" href="https://wa.me/'.e(preg_replace('/\D/', '', $a['whatsapp'])).'" rel="noopener noreferrer">WhatsApp da '.$sigla.'</a>';
        }
        if ($a['email'] !== '') {
            $contato .= '<a class="botao botao-linha" href="mailto:'.e($a['email']).'">'.e($a['email']).'</a>';
        }

        $outras = '';
        foreach ($d['associacoes'] as $os => $o) {
            if ($os !== $slug) {
                $outras .= '<li><a href="/rede/'.e($os).'"><b>'.e($o['sigla']).'</b><span>'.e($o['cidade']).'</span></a></li>';
            }
        }

        $miolo = '<main class="assoc" id="conteudo"><header class="cabeca">'.self::trilha(['/rede' => 'A rede'])
            .'<h1>'.$sigla.'</h1><p class="sub">'.e($a['nome']).'</p><ul class="fatos">'.$fatos.'</ul></header>'
            .'<div>'.$principal.'</div><aside class="lateral">'
            .'<div class="ficha"><h3>Fale com a '.$sigla.'</h3><p>Para entrar ou saber dos próximos encontros.</p><div class="contatos">'.$contato.'</div></div>'
            .($cidades === '' ? '' : '<div class="ficha"><h3>Cidades atendidas</h3><ul class="outras">'.$cidades.'</ul></div>')
            .'<div class="ficha"><h3>Outras da rede</h3><ul class="outras">'.$outras.'</ul></div>'
            .'</aside></main>';

        return $this->pagina($a['sigla'].' — '.$a['cidade'], $a['nome'].': como participar, o que oferece, encontros e leis da região.', '/rede/'.$slug, 'rede', $miolo);
    }

    public function oportunidades(): Response
    {
        $o = self::oportunidadesDados();
        $docs = $o['documentos'];

        $lista = '';
        foreach ($o['oportunidades'] as $op) {
            $req = implode('', array_map(fn ($k) => '<li>'.e($docs[$k] ?? $k).'</li>', $op['requisitos']));
            $tempo = $op['anos'] > 0
                ? '<span class="selo selo-verif">'.$op['anos'].' '.($op['anos'] === 1 ? 'ano' : 'anos').' de CNPJ</span>'
                : '<span class="selo selo-vigor">Sem tempo mínimo</span>';
            $lista .= '<li class="oport"><div class="oport-cab"><div><strong>'.e($op['titulo']).'</strong><span>'.e($op['com_quem']).'</span></div>'.$tempo.'</div>'
                .'<p>'.e($op['resumo']).'</p>'
                .'<details><summary>O que precisa</summary><ul class="req">'.$req.'</ul>'
                .($op['nota'] !== '' ? '<p class="por">'.e($op['nota']).'</p>' : '')
                .'<p class="por">Base: '.e($op['base']).'</p></details></li>';
        }

        $agenda = '';
        foreach ($o['agenda'] as $ag) {
            $agenda .= '<li class="lei"><div class="lei-num">'.e($ag['quando']).'</div><div class="lei-txt"><strong>'.e($ag['titulo']).'</strong><p>'.e($ag['texto']).'</p></div><div class="lei-acoes"></div></li>';
        }

        $miolo = '<main class="hub" id="conteudo"><header class="cabeca">'.self::trilha(['/rede' => 'A rede'])
            .'<h1>Oportunidades para as associações</h1>'
            .'<p class="sub">Onde as associações da rede conseguem recursos, espaço e voz, e o que cada caminho exige. Cada associação acompanha no painel o que já pode pedir e o que falta.</p>'
            .'</header>'
            .'<p class="rotulo-sec">Caminhos</p><h2 class="sec">O que existe e o que exige</h2>'
            .'<p class="sec-sub">O tempo mínimo conta da data do CNPJ. A lei de parcerias pede 1 ano para a prefeitura e 3 para o estado e a União; cada governo pode reduzir.</p>'
            .'<ul class="oports">'.$lista.'</ul>'
            .'<p class="rotulo-sec">Calendário</p><h2 class="sec">Agenda do ano</h2>'
            .'<p class="sec-sub">Emenda tem época certa: quem pede fora dela perde o ano.</p>'
            .'<ul class="leis">'.$agenda.'</ul>'
            .'<div class="convite"><div><strong>Quer ajuda com um pedido?</strong><p>A Uniafibro ajuda a montar o projeto e a juntar os documentos.</p></div><a class="botao" href="/#contato">Falar com a Uniafibro</a></div>'
            .Layout::aviso().'</main>';

        return $this->pagina('Oportunidades para as associações', 'Editais, emendas, parcerias e conselhos: onde as associações de fibromiálgicos conseguem recursos e o que cada caminho exige.', '/oportunidades', 'rede', $miolo);
    }

    /** @return array<string, mixed> */
    public static function oportunidadesDados(): array
    {
        return require resource_path('uniafibro/oportunidades.php');
    }

    /** @param  list<string>  $itens */
    private static function itens(array $itens): string
    {
        return '<ul class="itens">'.implode('', array_map(fn ($i) => '<li>'.e($i).'</li>', $itens)).'</ul>';
    }

    public function noticias(): Response
    {
        $d = self::dados();
        $eventos = $d['eventos'];
        usort($eventos, fn ($x, $y) => strcmp((string) $x['data'], (string) $y['data']));
        $eventos = array_values(array_filter($eventos, fn ($x) => (string) $x['data'] >= date('Y-m-d')));
        $noticias = $d['noticias'];
        usort($noticias, fn ($x, $y) => strcmp((string) $y['data'], (string) $x['data']));

        $miolo = '<main class="hub" id="conteudo"><header class="cabeca">'.self::trilha([])
            .'<h1>Notícias e agenda</h1>'
            .'<p class="sub">O que as associações da rede estão fazendo: encontros, palestras, bazares, conquistas na Câmara e na Prefeitura. Cada notícia com o nome da associação e o link do post original.</p>'
            .'</header><div class="duas agenda-larga">'
            .'<section><p class="rotulo-sec">Agenda</p><h2 class="sec">Próximos encontros</h2>'.($eventos === []
                ? self::vazio(self::ICONE_AGENDA, 'Nenhum encontro marcado por enquanto', 'Quando uma associação publicar um encontro, ele aparece aqui com data, horário, cidade e local.')
                : self::listaEventos($eventos, $d)).'</section>'
            .'<section><p class="rotulo-sec">Notícias</p><h2 class="sec">Da rede</h2>'.($noticias === []
                ? self::vazio(self::ICONE_NOTICIA, 'Ainda sem notícias', 'As associações publicam pelo painel. A Uniafibro revisa cada notícia antes de ela aparecer aqui.')
                : self::listaNoticias($noticias, $d)).'</section>'
            .'</div>'.self::convite('noticia').'</main>';

        return $this->pagina('Notícias e agenda', 'Encontros, palestras, bazares e conquistas das associações de fibromiálgicos de Santa Catarina.', '/noticias', 'noticias', $miolo);
    }

    /** @return list<array<string, string>> */
    public static function leisDaCidade(string $slug): array
    {
        return array_values(array_filter(self::dados()['leis'], fn ($l) => $l['nivel'] === 'municipal' && ($l['cidade'] ?? '') === $slug));
    }

    /** @param  array<string, string>  $l */
    public static function lei(array $l): string
    {
        $acoes = $l['situacao'] === 'vigor'
            ? '<span class="selo selo-vigor">Em vigor</span>'
            : '<span class="selo selo-verif">Em verificação</span>';
        if ($l['oficial'] !== '') {
            $acoes .= '<a href="'.e($l['oficial']).'" rel="noopener noreferrer">Texto oficial <span aria-hidden="true">↗</span></a>';
        }
        if ($l['guia'] !== '') {
            $acoes .= '<a href="/direitos/'.e($l['guia']).'">Entenda o que muda <span aria-hidden="true">→</span></a>';
        }

        return '<li class="lei"><div class="lei-num">'.e($l['numero']).'<small>'.e($l['data']).'</small></div>'
            .'<div class="lei-txt"><strong>'.e($l['titulo']).'</strong><p>'.e($l['resumo']).'</p>'
            .($l['nota'] !== '' ? '<div class="por">'.e($l['nota']).'</div>' : '').'</div>'
            .'<div class="lei-acoes">'.$acoes.'</div></li>';
    }

    /** @param  list<array<string, string>>  $leis */
    private static function contagem(array $leis): string
    {
        $vigor = count(array_filter($leis, fn ($l) => $l['situacao'] === 'vigor'));
        if ($vigor > 0) {
            return '<span class="conta">'.$vigor.' '.($vigor === 1 ? 'lei em vigor' : 'leis em vigor').'</span>';
        }
        if ($leis !== []) {
            return '<span class="conta zero">'.count($leis).' em verificação</span>';
        }

        return '<span class="conta zero">Nenhuma lei enviada ainda</span>';
    }

    private const MESES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    private const MESES_LONGOS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    /** "2026-11-26" → "26 de novembro de 2026". */
    private static function dataLonga(string $iso): string
    {
        $t = strtotime($iso);

        return $t === false ? e($iso) : (int) date('j', $t).' de '.self::MESES_LONGOS[(int) date('n', $t) - 1].' de '.date('Y', $t);
    }

    /** @param  list<array<string, string>>  $eventos */
    private static function listaEventos(array $eventos, array $d): string
    {
        $h = '';
        foreach ($eventos as $ev) {
            $a = $d['associacoes'][$ev['associacao']] ?? ['sigla' => ''];
            $t = strtotime((string) $ev['data']);
            $dia = $t === false ? '' : date('d', $t);
            $mes = $t === false ? '' : self::MESES[(int) date('n', $t) - 1];
            $onde = trim(($ev['local'] ?? '').' · '.($ev['cidade'] ?? ''), ' ·');
            $h .= '<li class="evento"><div class="cal" aria-hidden="true"><b>'.$dia.'</b><span>'.$mes.'</span></div>'
                .'<div class="nota-corpo"><p class="nota-meta">'.e($a['sigla']).' · '.self::dataLonga((string) $ev['data']).(! empty($ev['hora']) ? ' · '.e($ev['hora']) : '').'</p>'
                .'<h3>'.e($ev['titulo']).'</h3>'.($onde !== '' ? '<p>'.e($onde).'</p>' : '')
                .(! empty($ev['link']) ? '<a class="nota-link" href="'.e($ev['link']).'" rel="noopener noreferrer">Ver no Instagram <span aria-hidden="true">↗</span></a>' : '')
                .'</div></li>';
        }

        return '<ul class="notas">'.$h.'</ul>';
    }

    /** @param  list<array<string, string>>  $noticias */
    private static function listaNoticias(array $noticias, array $d): string
    {
        $h = '';
        foreach ($noticias as $n) {
            $a = $d['associacoes'][$n['associacao']] ?? ['sigla' => ''];
            $h .= '<li class="nota"><p class="nota-meta"><a href="/rede/'.e($n['associacao']).'">'.e($a['sigla']).'</a> · '.self::dataLonga((string) $n['data']).'</p>'
                .'<h3>'.e($n['titulo']).'</h3>'.(! empty($n['resumo']) ? '<p>'.e($n['resumo']).'</p>' : '')
                .(! empty($n['link']) ? '<a class="nota-link" href="'.e($n['link']).'" rel="noopener noreferrer">Ver no Instagram <span aria-hidden="true">↗</span></a>' : '')
                .'</li>';
        }

        return '<ul class="notas">'.$h.'</ul>';
    }

    private static function vazio(string $icone, string $titulo, string $texto): string
    {
        return '<div class="vazio">'.$icone.'<b>'.e($titulo).'</b><span>'.$texto.'</span></div>';
    }

    private static function convite(string $tipo): string
    {
        [$t, $p] = $tipo === 'lei'
            ? ['A sua associação conhece uma lei da cidade?', 'Mande para a Uniafibro o número, a data e o link do site da Câmara ou da Prefeitura. A gente confere no site oficial antes de publicar.']
            : ['A sua associação tem novidade?', 'Encontro, palestra, bazar ou conquista: mande para a Uniafibro com a data, o local e o link do post. A gente revisa antes de publicar.'];

        return '<div class="convite"><div><strong>'.$t.'</strong><p>'.$p.'</p></div><a class="botao" href="/#contato">Enviar para a Uniafibro</a></div>';
    }

    /** @param  array<string, string>  $niveis */
    private static function trilha(array $niveis): string
    {
        $h = '<p class="trilha"><a href="/">Início</a>';
        foreach ($niveis as $url => $nome) {
            $h .= ' <span aria-hidden="true">›</span> <a href="'.e($url).'">'.e($nome).'</a>';
        }

        return $h.'</p>';
    }


    private function pagina(string $titulo, string $descricao, string $caminho, string $ativo, string $miolo): Response
    {
        $corpo = Layout::nav($ativo).$miolo.Layout::rodape();

        return response(Layout::documento($titulo, $descricao, $caminho, $corpo), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** Linha do tempo da associação: cada marco com o ano, o texto e a fonte (link ou relato). */
    private static function linhaDoTempo(array $itens, string $slug = ''): string
    {
        $li = '';
        foreach ($itens as $i) {
            $fonte = ($i['url'] ?? '') !== ''
                ? '<a class="fonte" href="'.e($i['url']).'" rel="noopener noreferrer">'.e($i['fonte']).'</a>'
                : '<span class="fonte relato">'.e($i['fonte']).'</span>';
            $foto = ($i['foto'] ?? '') !== '' && $slug !== ''
                ? '<a class="marco-foto" href="'.self::fotoUrl($slug, $i['foto']).'"><img src="'.self::fotoUrl($slug, $i['foto']).'" alt="" loading="lazy"></a>'
                : '';
            $li .= '<li'.($foto !== '' ? ' class="com-foto"' : '').'><div><span class="ano">'.e($i['ano']).'</span><p>'.e($i['texto']).'</p>'.$fonte.'</div>'.$foto.'</li>';
        }

        return '<ol class="linha-tempo">'.$li.'</ol>';
    }

    /** Álbum da associação: fotos com legenda; clique abre a foto inteira (sem script). */
    private static function album(array $fotos, string $slug): string
    {
        $fig = '';
        foreach ($fotos as $f) {
            $url = self::fotoUrl($slug, $f['arquivo']);
            $fig .= '<figure><a href="'.$url.'"><img src="'.$url.'" alt="'.e($f['legenda']).'" loading="lazy"></a><figcaption>'.e($f['legenda']).'</figcaption></figure>';
        }

        return '<div class="album">'.$fig.'</div>';
    }

    /** Foto da associação em public/uniafibro/rede/{slug}/ — só nome de arquivo simples, nunca caminho. */
    private static function fotoUrl(string $slug, string $arquivo): string
    {
        return '/uniafibro/rede/'.rawurlencode($slug).'/'.rawurlencode(basename($arquivo));
    }
}
