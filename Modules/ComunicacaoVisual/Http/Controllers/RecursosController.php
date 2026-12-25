<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use App\Services\Support\SupportAccessService;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;

/**
 * Liga e desliga as funções da gráfica na empresa (US-COMVIS-024): PUT /comunicacao-visual/api/recursos/{recurso}
 * { ligado }. Só quem cuida do cadastro (`comvis.material.manage`); as de `SO_ADMINISTRADOR`, só o superadmin. Tier 0: empresa da sessão.
 */
class RecursosController extends Controller
{
    use ExigeRecurso;

    public function update(Request $request, string $recurso, RecursosDaGrafica $recursos): JsonResponse
    {
        $this->exigirPermissao(['comvis.material.manage']);
        $dados = $request->validate(['ligado' => ['required', 'boolean']]);
        in_array($recurso, RecursosDaGrafica::SO_ADMINISTRADOR, true) && ! $this->administrador()
            && abort(403, 'Só o administrador do oimpresso liga ou desliga esta função.');
        $biz = $this->biz();

        return $this->tentar(function () use ($recursos, $biz, $recurso, $dados) {
            $recursos->definir($biz, $recurso, (bool) $dados['ligado'], (int) auth()->id());

            return ['recursos' => $recursos->paraTela($biz)];
        });
    }

    /** O administrador, ou ele mesmo olhando a empresa pelo modo suporte: é o único jeito de estar na empresa de um cliente. */
    private function administrador(): bool
    {
        $origem = User::find((int) session('previous_user_id'));

        return (bool) auth()->user()?->can('superadmin') || ($origem !== null && app(SupportAccessService::class)->isSuperadmin($origem));
    }
}
