<?php

namespace Modules\Juridico\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Juridico\Services\JuridicoAcesso;

/**
 * Barra toda rota autenticada do /juridico quando a empresa não tem o pacote `juridico_module` (ou o do
 * LinhaCuidado, de que depende) ou o usuário não tem `juridico.access` nem `juridico.autorizar` (403).
 * Com o papel pedido na rota — `advogado` (caixa de casos) ou `autorizar` (registro da escolha do associado)
 * — exige aquele papel. Checa a cada request: desligar o pacote corta o acesso na seguinte.
 *
 * Escritório em só leitura (US-JURIDICO-020 · {@see JuridicoAcesso::escritorioSomenteLeitura}): GET/HEAD/OPTIONS
 * passam; qualquer escrita, em rota do escritório ou do J1, volta 403 com o aviso (na visita Inertia, volta à tela
 * com o aviso no flash). Ver e baixar nunca param; nada é apagado.
 */
class JuridicoLiberado
{
    public function handle(Request $request, Closure $next, ?string $papel = null)
    {
        $acesso = app(JuridicoAcesso::class);
        $user = $request->user();
        $liberado = $acesso->liberado($user, $request->session()->get('user.business_id'));
        abort_unless($liberado, 403, __('juridico::juridico.sem_acesso'));

        $biz = (int) $request->session()->get('user.business_id');
        if (! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true) && $acesso->escritorioSomenteLeitura($biz)) {
            if ($request->header('X-Inertia')) {
                return redirect()->back(303)->with('status', ['success' => 0, 'msg' => JuridicoAcesso::AVISO_SOMENTE_LEITURA]);
            }
            abort(403, JuridicoAcesso::AVISO_SOMENTE_LEITURA);
        }

        if ($papel === 'escritorio') {
            // Rotas do AdvPerícia (US-JURIDICO-013): só com o pacote do escritório (ativo ou em só leitura); o da
            // associação não abre.
            abort_unless($acesso->escritorioLeitura($biz), 403, __('juridico::juridico.sem_acesso'));
        } elseif ($papel === 'advogado') {
            abort_unless($acesso->ehAdvogado($user), 403, __('juridico::juridico.sem_acesso'));
        } elseif ($papel === 'autorizar') {
            abort_unless($acesso->podeAutorizar($user), 403, __('juridico::juridico.sem_acesso'));
        }

        return $next($request);
    }
}
