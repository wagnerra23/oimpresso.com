<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Acesso\LeituraSensivel;
use App\Services\Acesso\UsoPorArea;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Depois de responder: em que dia a pessoa usou cada área, e quem abriu cadastro sensível. Nunca atrapalha o pedido. */
final class RastroDeUso
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! $response->isSuccessful()) {
            return;
        }
        foreach ([UsoPorArea::class, LeituraSensivel::class] as $quem) {
            try {
                app($quem)->anotar($request);
            } catch (\Throwable) {
                // tabela ainda não migrada ou banco fora: o registro espera o próximo pedido
            }
        }
    }
}
