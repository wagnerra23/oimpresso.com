<?php

declare(strict_types=1);

namespace Modules\Producao\Http\Controllers;

use App\Contracts\Motor\CartoesDoTrabalho;
use App\Support\Motor\CartoesDoTrabalhoJuntos;
use App\Utils\ModuleUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Os cartões do gerente dentro da Ficha da OS (onda D · UC-PCOSF-11 · UC-MOTOR-307):
 * `GET /producao/ordens/{id}/cartoes-do-gerente`.
 *
 * Junta os cartões abertos sobre a OS (origem `op` do contrato) e sobre a venda que a originou (origem
 * `venda`), pelo contrato do núcleo `App\Contracts\Motor\CartoesDoTrabalho`: a Produção não conhece o
 * motor. A tela pede o cartão completo ao motor e decide pelo `POST /forja/motor/{id}/decidir`.
 *
 * Portões iguais aos da Ficha (OrdemFichaController): sem `producao.access`, ou sem o módulo no pacote,
 * 403; OS de outra empresa ou inexistente, 404 (ADR 0093: a empresa vem da sessão). Os cartões, além
 * disso, só o dono vê (regra do contrato); os outros recebem lista vazia.
 */
class CartoesDaOsController extends Controller
{
    public function __construct(private readonly ModuleUtil $moduleUtil) {}

    public function index(Request $request, int $id, CartoesDoTrabalho $motor): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);
        $biz = (int) $request->session()->get('user.business_id');
        $pacote = $user->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($biz, 'producao_module');
        abort_unless($biz > 0 && $pacote && $user->can('producao.access'), 403);
        abort_if($id <= 0, 404);

        $os = DB::table('pcp_ordens')->where('business_id', $biz)->where('id', $id)->first(['id', 'transaction_id']);
        abort_if($os === null, 404);

        $trabalhos = [['op', $id]];
        if ((int) ($os->transaction_id ?? 0) > 0) {
            $trabalhos[] = ['venda', (int) $os->transaction_id];
        }

        return response()->json(['cartoes' => CartoesDoTrabalhoJuntos::juntar($motor, $biz, $user, $trabalhos)], 200, ['Cache-Control' => 'no-store']);
    }
}
