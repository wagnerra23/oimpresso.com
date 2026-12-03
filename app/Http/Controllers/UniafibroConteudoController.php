<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Uniafibro\Conteudo;
use App\Support\Uniafibro\Layout;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * "Seus Direitos" e "Guias Práticos" em https://uniafibro.com.br/direitos — páginas geradas a
 * partir de Markdown versionado (resources/uniafibro/direitos/*.md). Sem banco, sem tenant,
 * sem JavaScript. Não é Inertia nem Blade pelos mesmos motivos da home (UniafibroSiteController).
 *
 * Ver memory/requisitos/Site/RUNBOOK-uniafibro.md §6.
 */
class UniafibroConteudoController extends Controller
{
    public function indice(Request $request): Response
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $grupos = Conteudo::todas();

        $miolo = '';
        if ($q !== '') {
            $achados = Conteudo::buscar($q);
            $itens = '';
            foreach ($achados as $a) {
                $p = $a['pagina'];
                $itens .= '<li><a href="/direitos/'.e($p['slug']).'">'.e((string) $p['meta']['title']).'</a><p>'.e($a['trecho']).'</p></li>';
            }
            $miolo .= '<section class="resultados" aria-live="polite"><h2>Resultado para “'.e($q).'”</h2>'
                .($itens === '' ? '<p>Nada encontrado. Tente outra palavra, como "INSS", "laudo" ou "carteirinha".</p>' : '<ul>'.$itens.'</ul>')
                .'</section>';
        }

        foreach (Conteudo::SECOES as $secao => $nome) {
            // A Biblioteca de leis (UniafibroRedeController) abre a lista de Seus Direitos.
            $cartoes = $secao === array_key_first(Conteudo::SECOES)
                ? '<li><a class="cartao" href="/direitos/leis"><strong>Biblioteca de leis</strong><span>Todas as leis sobre fibromialgia que valem em SC: federais, estadual e das cidades da rede, com o texto oficial.</span></a></li>'
                : '';
            foreach ($grupos[$secao] as $p) {
                $cartoes .= '<li><a class="cartao" href="/direitos/'.e($p['slug']).'"><strong>'.e((string) $p['meta']['title']).'</strong>'
                    .'<span>'.e((string) ($p['meta']['resumo'] ?? '')).'</span></a></li>';
            }
            $miolo .= '<section class="grupo" id="'.e($secao).'" aria-labelledby="t-'.e($secao).'"><h2 id="t-'.e($secao).'">'.e($nome).'</h2>'
                .($cartoes === '' ? '<p>Em preparação.</p>' : '<ul class="cartoes">'.$cartoes.'</ul>')
                .'</section>';
        }

        $corpo = Layout::nav()
            .'<main id="conteudo" class="hub"><header class="cabeca"><h1>Seus direitos</h1>'
            .'<p class="sub">O que a lei garante para quem tem fibromialgia, o que depende de avaliação e onde pedir, com o link da fonte oficial em cada ponto.</p>'
            .Layout::busca($q).'</header>'
            .$miolo.Layout::aviso().'</main>'.Layout::rodape();

        return $this->html(Layout::documento('Seus direitos', 'Direitos da pessoa com fibromialgia em Santa Catarina, com fonte oficial: SUS, deficiência, carteirinha, INSS, trabalho e como pedir.', '/direitos', $corpo));
    }

    public function pagina(string $slug): Response|RedirectResponse
    {
        if (! Conteudo::existe($slug)) {
            return redirect(\App\Support\Uniafibro\Layout::base().'/direitos');
        }
        $p = Conteudo::pagina($slug);
        $m = $p['meta'];
        $secao = Conteudo::SECOES[$m['secao'] ?? ''] ?? 'Seus Direitos';

        $indice = '';
        foreach ($p['indice'] as $i) {
            $indice .= '<li><a href="#'.e($i['id']).'">'.e($i['titulo']).'</a></li>';
        }
        $indice = $indice === '' ? '' : '<details class="indice" open><summary>Nesta página</summary><ol>'.$indice.'</ol></details>';

        // Relacionados: as outras páginas da mesma seção (até 5), na coluna da direita.
        $relacionados = '';
        foreach ((Conteudo::todas()[$m['secao'] ?? ''] ?? []) as $r) {
            if ($r['slug'] === $slug) {
                continue;
            }
            $relacionados .= '<li><a href="/direitos/'.e($r['slug']).'">'.e((string) $r['meta']['title']).'</a></li>';
            if (substr_count($relacionados, '<li>') >= 5) {
                break;
            }
        }
        $relacionados = $relacionados === '' ? '' : '<nav class="relacionados" aria-label="Páginas relacionadas"><p>Relacionados</p><ul>'.$relacionados.'</ul></nav>';

        // Padrão "calmo" ([W] 2026-11-30, âncora Mayo Clinic): fundo branco, título em serifa,
        // resposta logo no começo, aviso legal discreto no fim, índice à esquerda e relacionados à direita.
        $corpo = Layout::nav()
            .'<div class="pagina"><header class="cabeca">'
            .'<p class="trilha"><a href="/">Início</a> <span aria-hidden="true">›</span> <a href="/direitos">'.e($secao).'</a></p>'
            .'<h1>'.e((string) $m['title']).'</h1>'
            .'<p class="sub">'.e((string) ($m['resumo'] ?? '')).'</p>'
            .'<p class="meta">Revisado em '.Layout::data($m['updated_at'] ?? '').' · Guia da Uniafibro <a class="btn-pdf" href="/direitos/'.e($slug).'.pdf">Baixar em PDF</a></p>'
            .'</header>'
            .'<aside class="lado-esq">'.$indice.'</aside>'
            .'<main id="conteudo">'
            .'<article class="texto">'.$p['html'].'</article>'
            .Layout::fontes((array) ($m['fontes'] ?? []))
            .Layout::aviso()
            .'</main>'
            .'<aside class="lado-dir">'.$relacionados.'</aside>'
            .'</div>'.Layout::rodape();

        return $this->html(Layout::documento((string) $m['title'], (string) ($m['resumo'] ?? ''), '/direitos/'.$slug, $corpo));
    }

    public function pdf(string $slug): \Symfony\Component\HttpFoundation\Response
    {
        if (! Conteudo::existe($slug)) {
            return redirect(\App\Support\Uniafibro\Layout::base().'/direitos');
        }
        // Guia diagramado (PDF estático) tem prioridade sobre o PDF gerado do markdown.
        $estatico = public_path("uniafibro/guias/{$slug}.pdf");
        if (is_file($estatico)) {
            return response()->file($estatico, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.\App\Support\Uniafibro\Marca::chave().'-'.$slug.'.pdf"',
            ]);
        }
        $p = Conteudo::pagina($slug);
        $m = $p['meta'];
        $html = '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><style>'
            .'body{font-family:DejaVu Sans,sans-serif;font-size:12pt;line-height:1.5;color:#222}'
            .'h1{color:#4b2477;font-size:20pt}h2{color:#4b2477;font-size:15pt;margin-top:18pt}'
            .'.aviso{border:1pt solid #6b3fa0;padding:8pt;background:#f3eefa}a{color:#4b2477}'
            .'table{border-collapse:collapse}td,th{border:1pt solid #999;padding:4pt}</style></head><body>'
            .'<p>'.e(\App\Support\Uniafibro\Marca::dominio()).'/direitos/'.e($slug).'</p>'
            .'<h1>'.e((string) $m['title']).'</h1><p>Revisado em '.Layout::data($m['updated_at'] ?? '').'</p>'
            .Layout::aviso().$p['html'].Layout::fontes((array) ($m['fontes'] ?? [])).'</body></html>';

        return Pdf::loadHTML(\App\Support\Uniafibro\Marca::aplicar($html))->setPaper('a4', 'portrait')
            ->download(\App\Support\Uniafibro\Marca::chave()."-{$slug}.pdf");
    }

    private function html(string $html): Response
    {
        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
