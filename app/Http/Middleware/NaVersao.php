<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\Tarefas\LiberacaoPorEtapas;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `na_versao:DEV-12`: a rota só existe para a empresa que já recebeu a versão com a tarefa DEV-12. */
final class NaVersao
{
    public function __construct(private readonly LiberacaoPorEtapas $etapas) {}

    public function handle(Request $request, Closure $next, string $tarefa): Response
    {
        abort_unless($this->etapas->chegou($tarefa, (int) $request->user()?->business_id), 404);

        return $next($request);
    }
}
