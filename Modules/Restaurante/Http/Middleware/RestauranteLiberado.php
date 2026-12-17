<?php

namespace Modules\Restaurante\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Restaurante\Services\RestauranteAcesso;

/**
 * Barra as telas do restaurante quando a empresa não tem o pacote `restaurante_module` ou o
 * usuário não tem `restaurante.access` (403). Checa a cada request: desligar o pacote corta o
 * acesso no request seguinte.
 */
class RestauranteLiberado
{
    public function handle(Request $request, Closure $next)
    {
        $liberado = app(RestauranteAcesso::class)->liberado(
            $request->user(),
            $request->session()->get('user.business_id')
        );

        abort_unless($liberado, 403, __('restaurante::restaurante.sem_acesso'));

        return $next($request);
    }
}
