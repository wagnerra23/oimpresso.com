<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Modules\LinhaCuidado\Services\Profissional\EmpresasDoProfissional;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vínculo removido corta o acesso na hora (US-LC-016 · ADR 0472 · C3-02).
 *
 * Em toda requisição de uma sessão que entrou numa associação pelo seletor de empresa, confere se
 * o vínculo ainda vale. Se a associação removeu o vínculo (ou desligou o usuário), a sessão volta
 * para o login de origem ANTES de qualquer rota rodar: a associação some do alcance já neste
 * request. Sessão comum (sem a chave do seletor) só paga uma leitura de sessão.
 */
class VinculoDoProfissionalVigente
{
    public function __construct(private readonly EmpresasDoProfissional $empresas) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }
        $origem = (int) $request->session()->get(EmpresasDoProfissional::SESSAO_ORIGEM, 0);
        $atual = Auth::guard('web')->user();
        if ($origem > 0 && $atual !== null && ! $this->empresas->ehDoVinculo($origem, $atual)) {
            // Chave que sobrou de outra sessão: o usuário logado não nasceu de vínculo desta origem.
            // Só esquece a chave — nunca entra como a origem por causa dela.
            $request->session()->forget(EmpresasDoProfissional::SESSAO_ORIGEM);

            return $next($request);
        }
        if ($origem > 0 && $atual !== null && ! $this->empresas->vinculoVigente($origem, $atual)) {
            $this->empresas->voltarParaOrigem($request);
            $msg = 'O vínculo com esta associação foi removido. Você voltou para a sua empresa.';
            if ($request->expectsJson()) {
                abort(403, $msg);
            }

            session()->flash('status', ['success' => 0, 'msg' => $msg]);

            return $request->header('X-Inertia') ? Inertia::location('/home') : redirect('/home');
        }

        return $next($request);
    }
}