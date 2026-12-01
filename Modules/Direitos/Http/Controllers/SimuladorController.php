<?php

namespace Modules\Direitos\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Direitos\Services\SimuladorLc142;

/**
 * Simulador da LC 142 (US-DIREITOS-005 · premium). Calcula só TEMPO de contribuição nos três graus e no
 * caminho por idade; nunca valor de benefício. Nada é guardado: a conta volta em JSON para a tela.
 */
class SimuladorController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Direitos/Simulador', [
            'requisitos' => SimuladorLc142::REQUISITO_ANOS,
            'idade_minima' => SimuladorLc142::IDADE_MINIMA,
            'aviso' => (string) config('direitos.aviso_educativo'),
        ]);
    }

    public function calcular(Request $request, SimuladorLc142 $simulador): JsonResponse
    {
        $dados = $request->validate([
            'sexo' => ['required', 'in:M,F'],
            'idade' => ['nullable', 'integer', 'min:0', 'max:120'],
            'periodos' => ['present', 'array', 'max:60'],
            'periodos.*.meses' => ['required', 'integer', 'min:0', 'max:'.SimuladorLc142::MAX_MESES_POR_PERIODO],
            'periodos.*.deficiencia' => ['required', 'boolean'],
        ]);

        try {
            $r = $simulador->simular($dados['sexo'], array_map(static fn ($p) => ['meses' => (int) $p['meses'], 'deficiencia' => (bool) $p['deficiencia']], $dados['periodos']),
                isset($dados['idade']) ? (int) $dados['idade'] : null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($r);
    }
}
