<?php

namespace Modules\TerapiaOcupacional\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\TerapiaOcupacional\Services\TerapiaOcupacionalAcesso;

/**
 * Barra toda rota autenticada do /terapia-ocupacional quando a empresa não tem o pacote
 * `terapiaocupacional_module` (ou o do LinhaCuidado, de que depende) ou o usuário não tem
 * `terapiaocupacional.access` (403). Checa a cada request: desligar o pacote corta o acesso no seguinte.
 */
class TerapiaOcupacionalLiberado
{
    public function handle(Request $request, Closure $next)
    {
        $liberado = app(TerapiaOcupacionalAcesso::class)->liberado(
            $request->user(),
            $request->session()->get('user.business_id')
        );

        abort_unless($liberado, 403, __('terapiaocupacional::terapiaocupacional.sem_acesso'));

        return $next($request);
    }
}