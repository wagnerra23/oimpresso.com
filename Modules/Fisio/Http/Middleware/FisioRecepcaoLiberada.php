<?php

namespace Modules\Fisio\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Fisio\Services\FisioAcesso;

/**
 * Portão da tela da recepção (/fisio/recepcao, US-FISIO-085): pacote `fisio_module` da empresa +
 * `fisio.recepcao` (ou `fisio.access`). 403 sem eles. Mesma regra do item de menu
 * (`FisioAcesso::recepcaoLiberada`), para menu e rota não discordarem.
 */
class FisioRecepcaoLiberada
{
    public function handle(Request $request, Closure $next)
    {
        $liberado = app(FisioAcesso::class)->recepcaoLiberada(
            $request->user(),
            $request->session()->get('user.business_id')
        );

        abort_unless($liberado, 403, __('fisio::fisio.sem_acesso'));

        return $next($request);
    }
}
