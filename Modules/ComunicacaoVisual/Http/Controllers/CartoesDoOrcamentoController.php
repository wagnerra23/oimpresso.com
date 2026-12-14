<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use App\Contracts\Motor\CartoesDoTrabalho;
use App\Support\Motor\CartoesDoTrabalhoJuntos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Os cartões do gerente dentro do orçamento da gráfica reaberto (onda D · UC-CVGER-01 · UC-MOTOR-308):
 * `GET /comunicacao-visual/orcamentos/{id}/cartoes-do-gerente`.
 *
 * Junta os cartões abertos sobre o orçamento (origem `orcamento_grafica` do contrato) e sobre as OS da
 * gráfica que ele gerou (origem `os_grafica`), pelo contrato do núcleo `App\Contracts\Motor\CartoesDoTrabalho`:
 * a Comunicação Visual não conhece o motor. A tela pede o cartão completo ao motor e decide pelo
 * `POST /forja/motor/{id}/decidir`.
 *
 * Portões iguais aos de abrir o orçamento (`OrcamentoController::show`): sem `comvis.orcamento.view` nem
 * `comvis.orcamento.create`, 403; orçamento de outra empresa, apagado ou inexistente, 404 (ADR 0093: a
 * empresa vem da sessão). Os cartões, além disso, só o dono vê (regra do contrato); os outros recebem lista vazia.
 */
class CartoesDoOrcamentoController extends Controller
{
    public function index(Request $request, int $id, CartoesDoTrabalho $motor): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);
        abort_unless($user->can('superadmin') || $user->can('comvis.orcamento.view') || $user->can('comvis.orcamento.create'), 403);
        $biz = (int) ($request->session()->get('user.business_id') ?? $request->session()->get('business.id'));
        abort_if($biz <= 0 || $id <= 0, 404);

        $orcamento = DB::table('comvis_orcamentos')->where('business_id', $biz)->where('id', $id);
        if (Schema::hasColumn('comvis_orcamentos', 'deleted_at')) {
            $orcamento->whereNull('deleted_at');
        }
        abort_unless($orcamento->exists(), 404);

        $trabalhos = [['orcamento_grafica', $id]];
        if (Schema::hasTable('comvis_os')) {
            $os = DB::table('comvis_os')->where('business_id', $biz)->where('orcamento_id', $id);
            if (Schema::hasColumn('comvis_os', 'deleted_at')) {
                $os->whereNull('deleted_at');
            }
            foreach ($os->orderBy('id')->limit(CartoesDoTrabalhoJuntos::LIMITE)->pluck('id') as $osId) {
                $trabalhos[] = ['os_grafica', (int) $osId];
            }
        }

        return response()->json(['cartoes' => CartoesDoTrabalhoJuntos::juntar($motor, $biz, $user, $trabalhos)], 200, ['Cache-Control' => 'no-store']);
    }
}
