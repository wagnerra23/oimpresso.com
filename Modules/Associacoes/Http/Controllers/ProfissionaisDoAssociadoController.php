<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Associacoes\Entities\Associada;
use Modules\NucleoPaciente\Entities\Compartilhamento;
use Modules\NucleoPaciente\Support\Compartilhamentos;

/**
 * A associação vê, na ficha do associado, os profissionais que ele indicou e o que eles escreveram
 * no plano (PR C4 · ADR 0474 D5 · C4-05). Só o FATO (data, profissão, título) que o paciente deixou
 * o profissional escrever; a evolução clínica fica no prontuário da clínica e nunca chega aqui.
 * Lê só a empresa da sessão (o associado é achado pelo escopo da empresa, ADR 0093).
 */
class ProfissionaisDoAssociadoController extends Controller
{
    public function __invoke(Request $request, int $id, Compartilhamentos $compartilhamentos): JsonResponse
    {
        $associada = Associada::query()->findOrFail($id);
        $biz = (int) $associada->business_id;
        $contato = (int) $associada->contact_id;

        return response()->json([
            'profissionais' => $compartilhamentos->doPaciente($biz, $contato)->map(fn (Compartilhamento $c) => [
                'id' => (int) $c->id,
                'vigente' => $c->vigente(),
                'aceito_em' => $c->aceito_em->toDateString(),
                'escreve_no_plano' => $c->vigente() && $c->escrever_plano,
            ])->values()->all(),
            'plano' => $compartilhamentos->contribuicoes($biz, $contato),
        ]);
    }
}