<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Menu\MenuPorRamo;
use App\Services\ShellMenuBuilder;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Html;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tela antiga ou repetida abre a atual (`config/menu_novo.php`, `antigas` · ADR 0511).
 *
 * Só onde vale o menu por ramo, só em abertura de página, e depois de a tela antiga responder: quem não
 * podia abri-la continua barrado por ela, e quem não tem a atual no menu fica na antiga.
 * Link que pede a tela clássica (`?classico` ou `?legacy`, os dois nomes que as telas usam, com ou sem valor) abre a antiga.
 */
class TelaAntigaAbreAAtual
{
    public function handle(Request $request, Closure $next): Response
    {
        $resposta = $next($request);

        $antiga = '/'.trim($request->path(), '/');
        if (! $request->isMethod('GET') || ! isset(config('menu_novo.antigas')[$antiga]) || $request->hasAny(['classico', 'legacy'])) {
            return $resposta;
        }
        $visita = $request->hasHeader('X-Inertia');
        if ($resposta->getStatusCode() !== 200 || ($request->ajax() && ! $visita) || $request->hasHeader('X-Inertia-Partial-Data')
            || ! ($visita || ($resposta instanceof Html && str_contains((string) $resposta->headers->get('Content-Type', 'text/html'), 'text/html')))) {
            return $resposta;
        }
        // O menu desta pessoa já foi montado pela rota (AdminSidebarMenu).
        $menu = app(ShellMenuBuilder::class)->porRamo($request);
        $atual = $menu === null ? null : MenuPorRamo::atualDe($antiga, $menu);
        if ($atual === null) {
            return $resposta;
        }
        $consulta = (string) $request->getQueryString();
        $destino = $atual.($consulta === '' ? '' : (str_contains($atual, '?') ? '&' : '?').$consulta);

        // A tela antiga já gastou o aviso de "salvo" ou de erro, que vale uma leitura só: volta para a fila, e a atual mostra.
        $request->session()->reflash();

        // De React para React, a troca é por dentro; `location` recarrega a página inteira e serve à atual que ainda é Blade.
        return $visita && ! in_array($atual, config('menu_novo.antigas_em_react'), true) ? Inertia::location($destino) : redirect($destino, 302);
    }
}
