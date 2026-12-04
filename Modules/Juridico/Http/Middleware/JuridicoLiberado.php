<?php

namespace Modules\Juridico\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Juridico\Services\JuridicoAcesso;

/**
 * Barra toda rota autenticada do /juridico quando a empresa não tem o pacote `juridico_module` (ou o do
 * LinhaCuidado, de que depende) ou o usuário não tem `juridico.access` nem `juridico.autorizar` (403).
 * Com o papel pedido na rota — `advogado` (caixa de casos) ou `autorizar` (registro da escolha do associado)
 * — exige aquele papel. O papel `relatorio` (US-JURIDICO-008) tem portão próprio: pacote + `juridico.relatorio`. Checa a cada request: desligar o pacote corta o acesso na seguinte.
 */
class JuridicoLiberado
{
    public function handle(Request $request, Closure $next, ?string $papel = null)
    {
        $acesso = app(JuridicoAcesso::class);
        $user = $request->user();
        if ($papel === 'relatorio') {
            // Relatório da associação (US-JURIDICO-008): portão próprio, sem exigir o papel de advogado ou de quem autoriza.
            abort_unless($acesso->podeVerRelatorio($user, $request->session()->get('user.business_id')), 403, __('juridico::juridico.sem_acesso'));

            return $next($request);
        }
        $liberado = $acesso->liberado($user, $request->session()->get('user.business_id'));
        abort_unless($liberado, 403, __('juridico::juridico.sem_acesso'));

        if ($papel === 'escritorio') {
            // Rotas do AdvPerícia (US-JURIDICO-013): só com o pacote do escritório; o da associação não abre.
            abort_unless($acesso->escritorioAtivo((int) $request->session()->get('user.business_id')), 403, __('juridico::juridico.sem_acesso'));
        } elseif ($papel === 'advogado') {
            abort_unless($acesso->ehAdvogado($user), 403, __('juridico::juridico.sem_acesso'));
        } elseif ($papel === 'autorizar') {
            abort_unless($acesso->podeAutorizar($user), 403, __('juridico::juridico.sem_acesso'));
        }

        return $next($request);
    }
}
