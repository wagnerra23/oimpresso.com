<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Shell\Sino;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sino do layout: quantas notificações a pessoa não leu, a lista e "marcar todas como lidas". */
class SinoController extends Controller
{
    public function index(Request $request, Sino $sino): JsonResponse
    {
        $pessoa = $request->user();
        // `?resumo=1` é a conferência periódica do layout: só o número, sem montar a lista.
        if ($request->boolean('resumo')) {
            return response()->json(['nao_lidas' => $sino->naoLidas($pessoa)]);
        }

        return response()->json(['nao_lidas' => $sino->naoLidas($pessoa), 'itens' => $sino->itens($pessoa)]);
    }

    public function lerTudo(Request $request, Sino $sino): JsonResponse
    {
        $sino->lerTudo($request->user());

        return response()->json(['nao_lidas' => 0]);
    }
}
