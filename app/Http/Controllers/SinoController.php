<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Shell\Sino;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sino do layout: quantas notificações a pessoa não leu, a lista em páginas e marcar como lida (uma ou todas). */
class SinoController extends Controller
{
    public function index(Request $request, Sino $sino): JsonResponse
    {
        $pessoa = $request->user();
        // `?resumo=1` é a conferência periódica do layout: só o número, sem montar a lista.
        if ($request->boolean('resumo')) {
            return response()->json(['nao_lidas' => $sino->naoLidas($pessoa)]);
        }

        return response()->json(['nao_lidas' => $sino->naoLidas($pessoa)] + $sino->itens($pessoa, (int) $request->input('pagina', 1)));
    }

    /** Com `id` marca só aquela notificação; sem `id`, todas. Sempre as da própria pessoa. */
    public function lerTudo(Request $request, Sino $sino): JsonResponse
    {
        $pessoa = $request->user();
        $id = $request->input('id');
        if (is_string($id) && $id !== '') {
            $sino->ler($pessoa, $id);

            return response()->json(['nao_lidas' => $sino->naoLidas($pessoa)]);
        }
        $sino->lerTudo($pessoa);

        return response()->json(['nao_lidas' => 0]);
    }
}
