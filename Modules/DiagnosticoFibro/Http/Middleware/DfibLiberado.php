<?php

namespace Modules\DiagnosticoFibro\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\DiagnosticoFibro\Services\DfibModos;

/**
 * Sem pacote ou com modo efetivo desligado, a rota não existe para a empresa (404). Com o módulo
 * ligado, o usuário ainda precisa de `dfib.access` (403). Checa a cada request.
 */
class DfibLiberado
{
    public function handle(Request $request, Closure $next)
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_if(app(DfibModos::class)->modoEfetivo($biz) === DfibModos::DESLIGADO, 404);

        $user = $request->user();
        abort_unless($user && ($user->can(DfibModos::PERMISSAO) || $user->can('superadmin')), 403, __('diagnosticofibro::diagnosticofibro.sem_permissao'));

        return $next($request);
    }
}
