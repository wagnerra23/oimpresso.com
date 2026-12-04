<?php

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\Calculo\CalculoDoCaso;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\RegistroDeAcesso;

/**
 * Cálculo previdenciário próprio do caso (US-JURIDICO-009): JSON com aptidão por regra, RMI estimada e memória.
 * Atrás da flag `juridico.calculo.ligado` (desligada até o dono conferir os casos de referência) e do mesmo gate
 * do caso (JuridicoAcesso::casoDeTrabalhoOuFalha) e da parte `cnis` liberada pelo associado.
 */
class CalculoController extends Controller
{
    public function __construct(
        private readonly JuridicoAcesso $acesso,
        private readonly CalculoDoCaso $calculo,
        private readonly RegistroDeAcesso $registro,
    ) {}

    public function show(Request $request, int $id): JsonResponse
    {
        abort_unless((bool) config('juridico.calculo.ligado', false), 404);
        $user = $request->user();
        $caso = $this->acesso->casoDeTrabalhoOuFalha($id, $user);
        abort_unless($caso->origem === Caso::ORIGEM_ESCRITORIO || $caso->autorizacao->libera('cnis'), 403, 'O associado não liberou o CNIS para este caso.');
        $dados = $request->validate([
            'sexo' => ['required', 'in:M,F'],
            'nascimento' => ['required', 'date_format:Y-m-d', 'before:today'],
            'referencia' => ['nullable', 'date_format:Y-m-d'],
            'acidentaria' => ['nullable', 'boolean'],
            'deficiencia_seqs' => ['nullable', 'array'],
            'deficiencia_seqs.*' => ['integer'],
        ]);

        $resultado = $this->calculo->calcular($caso, $dados);
        $this->registro->doCaso($caso, $user, 'calculo_feito', ['cnis_id' => $resultado['cnis']['id'], 'versao' => $resultado['versao']]);

        return response()->json($resultado);
    }
}
