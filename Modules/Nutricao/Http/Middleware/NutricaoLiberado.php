<?php

namespace Modules\Nutricao\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Nutricao\Services\NutricaoAcesso;

/**
 * Barra toda rota autenticada do /nutricao quando a empresa não tem o pacote `nutricao_module`
 * (ou o do LinhaCuidado, de que depende) ou o usuário não tem `nutricao.access` (403). Checa a cada
 * request: desligar o pacote corta o acesso no request seguinte.
 */
class NutricaoLiberado
{
    public function handle(Request $request, Closure $next)
    {
        $liberado = app(NutricaoAcesso::class)->liberado(
            $request->user(),
            $request->session()->get('user.business_id')
        );

        abort_unless($liberado, 403, __('nutricao::nutricao.sem_acesso'));

        return $next($request);
    }
}