<?php

namespace Modules\DiagnosticoFibro\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\DiagnosticoFibro\Services\DfibModos;

/** Única rota de uso do esqueleto: diz o modo efetivo e a faixa obrigatória do modo pesquisa. */
class PainelController extends Controller
{
    public function index(Request $request, DfibModos $modos): JsonResponse
    {
        $modo = $modos->modoEfetivo((int) $request->session()->get('user.business_id'));

        return response()->json([
            'modo' => $modo,
            'faixa' => $modo === DfibModos::PESQUISA ? config('diagnosticofibro.faixa_pesquisa') : null,
        ]);
    }
}
