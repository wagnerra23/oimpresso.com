<?php

namespace Modules\Direitos\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Direitos\Services\DireitosAcesso;

/**
 * Barra toda rota PREMIUM do /meus-direitos quando a empresa não tem o pacote `direitos_module` (ou o do
 * LinhaCuidado, de que o dossiê depende) ou o usuário não tem `direitos.access` (403). O guia e o checklist
 * gratuitos (/meus-direitos/guia) ficam fora deste middleware. Checa a cada request.
 */
class DireitosLiberado
{
    public function handle(Request $request, Closure $next)
    {
        $liberado = app(DireitosAcesso::class)->liberado(
            $request->user(),
            $request->session()->get('user.business_id')
        );

        abort_unless($liberado, 403, __('direitos::direitos.sem_acesso'));

        return $next($request);
    }
}
