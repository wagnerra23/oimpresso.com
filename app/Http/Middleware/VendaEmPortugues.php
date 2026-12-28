<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * As telas de venda em React só existem em português. Para quem tem o usuário em inglês (a empresa criada antes de
 * 25/12/2026 nascia assim), a forma de pagamento e o aviso de sucesso vinham do servidor em inglês no meio delas.
 * Os parâmetros são as ações que abrem React também no link direto; a tela clássica segue o idioma do usuário.
 */
final class VendaEmPortugues
{
    public function handle(Request $request, Closure $next, string ...$telasReact): Response
    {
        $abreReact = ! $request->boolean('classico') && ! $request->ajax()
            && in_array($request->route()?->getActionMethod(), $telasReact, true);
        if ($abreReact || $request->hasHeader('X-Inertia')) {
            app()->setLocale('pt');
        }

        return $next($request);
    }
}
