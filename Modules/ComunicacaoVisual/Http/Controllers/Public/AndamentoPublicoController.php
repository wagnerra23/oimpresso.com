<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers\Public;

use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Modules\ComunicacaoVisual\Services\AndamentoDaOs;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /andamento-cv/{token} — página PÚBLICA do andamento (US-COMVIS-049). Só lê. Código desconhecido, função
 * desligada ou OS cancelada = 404, sem dizer por quê. `noindex` e `no-referrer`, como o aceite do orçamento.
 */
class AndamentoPublicoController extends Controller
{
    public function __invoke(string $token, AndamentoDaOs $andamento): Response
    {
        $dados = $andamento->paraCliente($token) ?? abort(404);
        $r = Inertia::render('ComunicacaoVisual/AndamentoPublico', ['andamento' => $dados])->toResponse(request());
        $r->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $r->headers->set('Referrer-Policy', 'no-referrer');

        return $r;
    }
}
