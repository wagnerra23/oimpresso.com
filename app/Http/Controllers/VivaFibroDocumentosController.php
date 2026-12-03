<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\VivaFibro\Documentos;
use App\Support\Uniafibro\Layout;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Termos, privacidade, contrato de operador e RIPD publicados no site (C1-08 · ADR 0476 D4).
 * Só texto de resources/vivafibro/documentos: não lê banco nem sessão.
 */
class VivaFibroDocumentosController extends Controller
{
    public const SLUG = 'termos|privacidade|operador|ripd';

    public function mostrar(string $documento): Response
    {
        $meta = Documentos::meta($documento);
        $corpo = Layout::nav('documentos')
            .'<div class="pagina"><header class="cabeca"><h1>'.e((string) $meta['titulo']).'</h1>'
            .'<p class="meta">Versão '.e((string) $meta['versao']).'</p></header>'
            .'<main id="conteudo"><article class="texto">'
            .Str::markdown(Documentos::texto($documento), ['html_input' => 'escape', 'allow_unsafe_links' => false])
            .'</article></main></div>'.Layout::rodape();

        return response(Layout::documento((string) $meta['titulo'], 'Documento da plataforma VivaFibro.', '/documentos/'.$documento, $corpo))
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
