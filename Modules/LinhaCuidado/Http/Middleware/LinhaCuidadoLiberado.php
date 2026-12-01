<?php

namespace Modules\LinhaCuidado\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;

/**
 * Barra toda rota autenticada do /linha-cuidado quando a empresa não tem o pacote
 * `linhacuidado_module` ou o usuário não tem `linhacuidado.access` (403). Checa a cada request:
 * desligar o pacote corta o acesso no request seguinte.
 */
class LinhaCuidadoLiberado
{
    public function handle(Request $request, Closure $next)
    {
        $liberado = app(LinhaCuidadoAcesso::class)->liberado(
            $request->user(),
            $request->session()->get('user.business_id')
        );

        abort_unless($liberado, 403, __('linhacuidado::linhacuidado.sem_acesso'));

        return $next($request);
    }
}
