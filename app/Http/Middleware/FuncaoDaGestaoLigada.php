<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Gestao\FuncoesDaGestao;
use Closure;
use Illuminate\Http\Request;

/** Rota de uma função da gestão que a empresa ainda não ligou não existe para ela (404). */
class FuncaoDaGestaoLigada
{
    public function __construct(private readonly FuncoesDaGestao $funcoes)
    {
    }

    public function handle(Request $request, Closure $next, string $funcao)
    {
        abort_unless($this->funcoes->ligada((int) session('user.business_id'), $funcao), 404);

        return $next($request);
    }
}
