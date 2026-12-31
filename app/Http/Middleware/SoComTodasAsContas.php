<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Acesso\ContasDaPessoa;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Tela que soma as contas da empresa inteira: não abre para quem só vê parte delas (US-FIN-102). */
final class SoComTodasAsContas
{
    public const AVISO = 'Esta tela soma a empresa inteira, e o seu acesso é só a uma parte.';

    public function handle(Request $request, Closure $next): Response
    {
        abort_if(ContasDaPessoa::limitada((int) $request->user()?->business_id), 403, self::AVISO);

        return $next($request);
    }
}
