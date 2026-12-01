<?php

namespace Modules\ServicoSocial\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\ServicoSocial\Services\ServicoSocialAcesso;

/**
 * Barra toda rota autenticada do /servico-social quando a empresa não tem o pacote
 * `servicosocial_module` ou o usuário não tem `servicosocial.access` (403). Checa a cada request:
 * desligar o pacote corta o acesso no request seguinte.
 */
class ServicoSocialLiberado
{
    public function handle(Request $request, Closure $next)
    {
        $liberado = app(ServicoSocialAcesso::class)->liberado(
            $request->user(),
            $request->session()->get('user.business_id')
        );

        abort_unless($liberado, 403, __('servicosocial::servicosocial.sem_acesso'));

        return $next($request);
    }
}
