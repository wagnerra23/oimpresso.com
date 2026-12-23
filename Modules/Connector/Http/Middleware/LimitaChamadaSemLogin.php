<?php

namespace Modules\Connector\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;

/**
 * Limite por IP das chamadas recusadas por falta de login na API do Connector.
 *
 * O Laravel ordena os middlewares por prioridade e põe `auth` antes de `throttle`: quem não
 * se autentica para no 401 e nunca chega ao limitador. Este envolve o `auth` e conta só as
 * recusas. Requisição com token válido nunca é barrada aqui, então uma máquina com token
 * vencido em laço não derruba as outras da mesma loja (mesmo IP).
 *
 * `AuthenticatesRequests` é a marca que o Laravel usa para ordenar: com ela, esta classe
 * entra na prioridade do `auth` e, por vir antes na lista da rota, fica do lado de fora.
 */
class LimitaChamadaSemLogin implements AuthenticatesRequests
{
    public const POR_MINUTO = 120;

    public function __construct(private RateLimiter $limitador)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        // O pipeline de rotas já transformou a exceção em resposta (401, ou 302 para o login
        // quando o cliente não manda Accept: application/json); a origem fica em `exception`.
        if (! ($response->exception ?? null) instanceof AuthenticationException) {
            return $response;
        }

        $chave = 'connector:sem-login:'.$request->ip();

        if ($this->limitador->tooManyAttempts($chave, self::POR_MINUTO)) {
            return response()->json(['message' => 'Too Many Attempts.'], 429, [
                'Retry-After' => $this->limitador->availableIn($chave),
            ]);
        }

        $this->limitador->hit($chave, 60);

        return $response;
    }
}
