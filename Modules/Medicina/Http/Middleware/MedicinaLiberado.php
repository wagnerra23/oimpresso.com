<?php

namespace Modules\Medicina\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Medicina\Services\MedicinaAcesso;

/**
 * Barra toda rota autenticada do /medicina quando a empresa não tem o pacote `medicina_module`
 * (e o `linhacuidado_module`, de que o Medicina depende) ou o usuário não tem `medicina.access`
 * (403). Checa a cada request: desligar o pacote corta o acesso no request seguinte.
 */
class MedicinaLiberado
{
    public function handle(Request $request, Closure $next)
    {
        $liberado = app(MedicinaAcesso::class)->liberado(
            $request->user(),
            $request->session()->get('user.business_id')
        );

        abort_unless($liberado, 403, __('medicina::medicina.sem_acesso'));

        return $next($request);
    }
}
