<?php

declare(strict_types=1);

namespace Modules\KB\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\KB\Services\AcessoDaKb;
use Symfony\Component\HttpFoundation\Response;

/**
 * Porta das rotas de leitura da `/kb`. Com os níveis desligados é a permissão de sempre; as rotas que
 * gravam, o histórico, as trilhas e as ligações seguem com `can:jana.mcp.memory.manage`.
 */
final class LeituraDaKb
{
    public function __construct(private readonly AcessoDaKb $acesso) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->acesso->podeLer($request->user(), (int) $request->session()->get('user.business_id'))) {
            Gate::authorize(AcessoDaKb::GERIR);
        }

        return $next($request);
    }
}
