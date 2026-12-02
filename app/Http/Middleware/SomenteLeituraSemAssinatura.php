<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\VivaFibro\SituacaoAssinatura;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fim do teste ou inadimplência = só leitura (C1-07 · ADR 0471 D3).
 *
 * GET/HEAD/OPTIONS passam sempre: ver e exportar nunca param. Escrita de usuário de uma empresa
 * VivaFibro em `somente_leitura` volta 403 com o aviso. Passam também: sair, trocar a própria
 * senha e o superadmin (suporte). Empresa sem assinatura VivaFibro não é afetada.
 */
class SomenteLeituraSemAssinatura
{
    /** Escritas que continuam liberadas: sair da conta e trocar a senha. */
    private const LIBERADAS = ['logout', 'user.updatePassword', 'password.update', 'password.email'];

    public function __construct(private readonly SituacaoAssinatura $situacao) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }
        $user = $request->user();
        if ($user === null || in_array((string) $request->route()?->getName(), self::LIBERADAS, true)) {
            return $next($request);
        }
        if ($user->can('superadmin')) {
            return $next($request);
        }
        $empresa = (int) ($request->session()->get('user.business_id') ?: $user->business_id);
        if (! $this->situacao->somenteLeitura($empresa)) {
            return $next($request);
        }

        $corpo = ['message' => SituacaoAssinatura::AVISO, 'bloqueio' => SituacaoAssinatura::SOMENTE_LEITURA];

        return $request->expectsJson() || $request->header('X-Inertia')
            ? response()->json($corpo, 403)
            : response(SituacaoAssinatura::AVISO, 403);
    }
}
