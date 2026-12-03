<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\ProgressionDecision;
use Modules\Fisio\Services\Fibromialgia\ProgressaoDoPaciente;

/**
 * Decisão do fisioterapeuta sobre a progressão sugerida pela regra de dor (US-FISIO-082).
 *
 * Só criação. A evidência é recalculada no servidor; `business_id`, quem decidiu e quando vêm da
 * sessão e do relógio. Paciente de outra empresa: 404 pelo escopo, antes de validar.
 */
class ProgressaoController extends Controller
{
    public function store(Request $request, int $id, ProgressaoDoPaciente $progressao): JsonResponse|RedirectResponse
    {
        $paciente = Patient::daSessaoOuFalha($id);
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);

        $dados = $request->validate([
            'regra' => ['required', 'string', Rule::in(ProgressionDecision::REGRAS)],
            'decisao' => ['required', 'string', Rule::in(ProgressionDecision::DECISOES)],
            'nota' => ['nullable', 'string', 'max:500'],
        ]);

        $decisao = $progressao->decidir($paciente, $dados['regra'], $dados['decisao'], $dados['nota'] ?? null, (int) $request->user()->id);

        if ($request->wantsJson()) {
            return response()->json(['id' => $decisao->id], 201);
        }

        return back()->with('success', $decisao->decision === 'aprovada'
            ? 'Progressão aprovada e registrada. Ajuste as doses no programa.'
            : 'Sugestão recusada e registrada.');
    }
}