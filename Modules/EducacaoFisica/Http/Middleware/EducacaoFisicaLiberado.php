<?php

namespace Modules\EducacaoFisica\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\EducacaoFisica\Services\EducacaoFisicaAcesso;

/**
 * Barra toda rota autenticada do /educacao-fisica quando a empresa não tem o pacote
 * `educacaofisica_module` (ou o do LinhaCuidado, de que depende) ou o usuário não tem
 * `educacaofisica.access` (403). Checa a cada request: desligar o pacote corta o acesso no request seguinte.
 */
class EducacaoFisicaLiberado
{
    public function handle(Request $request, Closure $next)
    {
        $liberado = app(EducacaoFisicaAcesso::class)->liberado(
            $request->user(),
            $request->session()->get('user.business_id')
        );

        abort_unless($liberado, 403, __('educacaofisica::educacaofisica.sem_acesso'));

        return $next($request);
    }
}
