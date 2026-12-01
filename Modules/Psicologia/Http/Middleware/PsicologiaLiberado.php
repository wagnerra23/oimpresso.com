<?php

namespace Modules\Psicologia\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Psicologia\Services\PsicologiaAcesso;

/**
 * Barra toda rota autenticada do /psicologia quando a empresa não tem o pacote
 * `psicologia_module` ou o usuário não tem `psicologia.access` (403). Checa a cada request.
 * Passar aqui NÃO abre registro privado nenhum: isso é decidido registro a registro
 * por {@see PsicologiaAcesso::registrosVisiveis()}.
 */
class PsicologiaLiberado
{
    public function handle(Request $request, Closure $next)
    {
        $liberado = app(PsicologiaAcesso::class)->liberado(
            $request->user(),
            $request->session()->get('user.business_id')
        );

        abort_unless($liberado, 403, __('psicologia::psicologia.sem_acesso'));

        return $next($request);
    }
}