<?php

declare(strict_types=1);

namespace App\Support\Uniafibro;

/**
 * Moldura HTML das páginas de direitos da Uniafibro (e da VivaFibro, via Marca): HTML + CSS, sem JavaScript, sem rastreador.
 * Não é Blade de propósito (catraca da migração Blade→React, ADR 0277). Todo texto vindo do
 * frontmatter passa por e(); o corpo vem do CommonMark com html_input=strip.
 *
 * Ver memory/requisitos/Site/RUNBOOK-uniafibro.md §6.
 */
final class Layout
{
    public const AVISO_VERSAO = 2;

    public const AVISO = 'Orientação geral, não é consultoria jurídica. As regras mudam e cada caso tem detalhes. '
        .'Antes de pedir um benefício ou entrar na Justiça, fale com um advogado ou com a Defensoria Pública (do Estado; para o INSS, a da União). '
        .'Sobre a sua saúde, fale com o seu médico.';

    /** Endereço do site desta requisição, sem barra final (uniafibro.com.br ou vivafibro.com.br). */
    public static function base(): string
    {
        return Marca::base();
    }

    /** Página completa, já com a marca do domínio (Marca::aplicar). */
    public static function documento(string $titulo, string $descricao, string $caminho, string $miolo): string
    {
        return Marca::aplicar(self::moldura($titulo, $descricao, $caminho, $miolo));
    }

    private static function moldura(string $titulo, string $descricao, string $caminho, string $miolo): string
    {
        $t = e($titulo);
        $d = e($descricao);
        $url = e(self::base().$caminho);

        return <<<HTML
        <!DOCTYPE html>
        <html lang="pt-BR">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>{$t} — Uniafibro</title>
            <meta name="description" content="{$d}">
            <meta name="theme-color" content="#6b3fa0">
            <link rel="canonical" href="{$url}">
            <link rel="icon" type="image/png" href="/uniafibro/favicon.png">
            <link rel="stylesheet" href="/uniafibro/direitos.css?v=2026-12-03a">
        </head>
        <body>
            <a class="pular" href="#conteudo">Pular para o conteúdo</a>
            {$miolo}
        </body>
        </html>
        HTML;
    }

    /**
     * Mesmo menu da home (9 itens, [W] 2026-11-15), com "Direitos" em destaque. O Portal da
     * Associada entra quando a onda 6 da ADR 0451 existir.
     */
    /**
     * Tamanho do texto e cor do fundo: controles pequenos dentro do menu, como ícones
     * ([W] 2026-11-30: a barra "Texto A A+ A++ Claro Escuro" no topo ficou "ridícula").
     * Rádio + :has(), sem JavaScript. No celular aparecem dentro do menu aberto.
     */
    public const AJUSTES = '<div class="ajustes" role="group" aria-label="Tamanho do texto e cor do fundo"><span class="seg"><input type="radio" name="fonte" id="fonte-1" checked><label for="fonte-1" title="Texto normal"><span class="a1" aria-hidden="true">A</span><span class="vh">Texto normal</span></label><input type="radio" name="fonte" id="fonte-2"><label for="fonte-2" title="Texto maior"><span class="a2" aria-hidden="true">A</span><span class="vh">Texto maior</span></label><input type="radio" name="fonte" id="fonte-3"><label for="fonte-3" title="Texto bem maior"><span class="a3" aria-hidden="true">A</span><span class="vh">Texto bem maior</span></label></span><span class="seg"><input type="radio" name="tema" id="tema-claro" checked><label for="tema-claro" title="Fundo claro"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4.5" fill="currentColor"/><path d="M12 2v2.5M12 19.5V22M2 12h2.5M19.5 12H22M4.9 4.9l1.8 1.8M17.3 17.3l1.8 1.8M4.9 19.1l1.8-1.8M17.3 6.7l1.8-1.8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><span class="vh">Fundo claro</span></label><input type="radio" name="tema" id="tema-escuro"><label for="tema-escuro" title="Fundo escuro"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M20 14.5A8.5 8.5 0 0 1 9.5 4a8.5 8.5 0 1 0 10.5 10.5Z" fill="currentColor"/></svg><span class="vh">Fundo escuro</span></label></span></div>';

    /**
     * $ativo marca a página atual no menu: direitos | rede | noticias. "A rede" abre /rede e
     * "Notícias" abre /noticias ([W] aprovou a prévia em 2026-11-30); os outros itens levam às
     * seções da home.
     */
    public static function nav(string $ativo = 'direitos'): string
    {
        $atual = fn (string $chave) => $ativo === $chave ? ' aria-current="page"' : '';
        $itens = '';
        foreach (['fibromialgia' => 'Fibromialgia', 'cuidado' => 'Cuidado', 'quem-somos' => 'Quem somos'] as $id => $nome) {
            $itens .= '<li><a href="/#'.$id.'">'.$nome.'</a></li>';
        }
        $itens .= '<li><a href="/rede"'.$atual('rede').'>A rede</a></li>';
        $itens .= '<li><a class="destaque" href="/direitos"'.$atual('direitos').'>'.self::ESCUDO.'Direitos</a></li>';
        $itens .= '<li><a href="/noticias"'.$atual('noticias').'>Notícias</a></li>';
        foreach (['atendimento' => 'Atendimento', 'app' => 'App', 'duvidas' => 'Dúvidas', 'contato' => 'Contato'] as $id => $nome) {
            $itens .= '<li><a href="/#'.$id.'">'.$nome.'</a></li>';
        }

        return '<nav class="nav" aria-label="Menu do site"><div class="nav-in">'
            .'<a class="marca" href="/"><img src="/uniafibro/simbolo-180.png" alt="" width="34" height="34">Uniafibro</a>'
            .'<input type="checkbox" id="menu-abre" class="menu-chk"><label for="menu-abre" class="menu-btn">Menu</label>'
            .'<ul>'.$itens.'</ul>'.self::AJUSTES.'</div></nav>';
    }

    public const ESCUDO = '<svg class="escudo" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5l-8-3Z" fill="currentColor"/></svg>';

    public static function busca(string $valor = ''): string
    {
        $v = e($valor);

        return <<<HTML
        <form class="busca" action="/direitos" method="get" role="search">
            <label for="q">Procurar nos direitos e guias</label>
            <div><input id="q" name="q" type="search" value="{$v}" maxlength="80" placeholder="Ex.: BPC, laudo, carteirinha"><button type="submit">Procurar</button></div>
        </form>
        HTML;
    }

    public static function aviso(): string
    {
        return '<p class="aviso" role="note"><strong>Atenção:</strong> '.e(self::AVISO).'</p>';
    }

    public static function rodape(): string
    {
        $contato = self::blocoContato();
        $zap = self::whatsapp();

        return <<<HTML
        <footer class="rodape">
            {$contato}
            <p>Uniafibro — plataforma independente sobre fibromialgia. Cada associação tem aqui a sua página.</p>
            <p>Este site não usa rastreadores nem publicidade.</p>
        </footer>
        {$zap}
        HTML;
    }

    /**
     * Slots de contato preenchidos (config/uniafibro.php). Número só com dígitos, e-mail só se válido.
     * A chave do slot nunca aparece na página.
     *
     * @return list<array{whatsapp: string, email: string}>
     */
    public static function contatos(): array
    {
        $saida = [];
        foreach ((array) config('uniafibro.contatos', []) as $slot) {
            $zap = preg_replace('/\D+/', '', (string) ($slot['whatsapp'] ?? '')) ?? '';
            $email = trim((string) ($slot['email'] ?? ''));
            $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
            if ($zap !== '' || $email !== '') {
                $saida[] = ['whatsapp' => $zap, 'email' => $email];
            }
        }

        return $saida;
    }

    /** Bloco "Contato" do rodapé: não é renderizado enquanto os slots estão vazios. */
    public static function blocoContato(): string
    {
        $itens = '';
        foreach (self::contatos() as $c) {
            if ($c['whatsapp'] !== '') {
                $itens .= '<li><a href="https://wa.me/'.e($c['whatsapp']).'" rel="noopener noreferrer">WhatsApp</a></li>';
            }
            if ($c['email'] !== '') {
                $itens .= '<li><a href="mailto:'.e($c['email']).'">'.e($c['email']).'</a></li>';
            }
        }

        return $itens === '' ? '' : '<section class="contato" aria-labelledby="t-contato"><h2 id="t-contato">Contato</h2><ul>'.$itens.'</ul></section>';
    }

    /** Botão flutuante: primeiro slot com WhatsApp. Sem número, não aparece. */
    public static function whatsapp(): string
    {
        foreach (self::contatos() as $c) {
            if ($c['whatsapp'] !== '') {
                return '<a class="zap" href="https://wa.me/'.e($c['whatsapp']).'" rel="noopener noreferrer">Fale pelo WhatsApp</a>';
            }
        }

        return '';
    }

    public static function data(mixed $valor): string
    {
        if (is_int($valor)) {
            return date('d/m/Y', $valor);
        }
        $ts = strtotime((string) $valor);

        return $ts === false ? e((string) $valor) : date('d/m/Y', $ts);
    }

    /** @param  list<mixed>  $fontes */
    public static function fontes(array $fontes): string
    {
        $itens = '';
        foreach ($fontes as $f) {
            if (! is_array($f) || empty($f['url'])) {
                continue;
            }
            $itens .= '<li><a href="'.e((string) $f['url']).'" rel="noopener noreferrer">'.e((string) ($f['titulo'] ?? $f['url'])).'</a></li>';
        }

        return $itens === '' ? '' : '<section class="fontes" aria-labelledby="t-fontes"><h2 id="t-fontes">Fontes oficiais</h2><ul>'.$itens.'</ul></section>';
    }
}
