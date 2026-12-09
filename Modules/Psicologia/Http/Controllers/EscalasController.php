<?php

namespace Modules\Psicologia\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Psicologia\Entities\Escala;
use Modules\Psicologia\Http\Controllers\Concerns\CasoDoPsicologo;
use Modules\Psicologia\Services\RegistroDeAcesso;

/**
 * Grava a aplicação de uma escala (US-PSI-004). Só o psicólogo da equipe, com o CRP conferido.
 * O escore e o alerta do item 9 do PHQ-9 são calculados pelo Model, não aceitos do formulário.
 * Alerta grava `alerta_risco` no log, só com ids.
 */
class EscalasController extends Controller
{
    use CasoDoPsicologo;

    public function store(Request $request, int $id): RedirectResponse
    {
        [$psi, $plano] = $this->caso($request, $id);
        $this->exigirEquipe($request, $plano);
        $disp = Escala::disponiveis();
        $dados = $request->validate([
            'escala' => ['required', Rule::in(array_keys($disp))],
            'aplicada_em' => ['required', 'date', 'before_or_equal:today'],
            'pontos' => ['required', 'array'],
            'pontos.*' => ['required', 'integer', 'min:0'],
        ], ['escala.in' => 'Escala indisponível (o HADS só entra com a licença confirmada).']);
        $def = $disp[$dados['escala']];
        $request->validate([
            'pontos' => ['size:'.$def['itens']],
            // `integer` aqui também: sem regra numérica na MESMA chamada, o `max` mede o tamanho da
            // string ("4" tem 1 caractere) e o ponto acima do máximo escapava para o Model (exceção).
            'pontos.*' => ['integer', 'max:'.$def['max_item']],
        ], ['pontos.size' => "A {$def['nome']} tem {$def['itens']} itens."]);

        $e = DB::transaction(function () use ($request, $psi, $plano, $dados) {
            $e = Escala::query()->create([
                'business_id' => $plano->business_id,
                'plano_id' => $plano->id,
                'paciente_id' => $plano->paciente_id,
                'autor_id' => $psi->id,
                'escala' => $dados['escala'],
                'aplicada_em' => $dados['aplicada_em'],
                'respostas' => json_encode(array_map('intval', array_values($dados['pontos']))),
            ]);
            $log = app(RegistroDeAcesso::class);
            $log->registrar($plano->business_id, $request->user(), 'escala_aplicada', (int) $plano->paciente_id, ['escala_id' => (int) $e->id]);
            if ($e->alerta) {
                $log->registrar($plano->business_id, $request->user(), 'alerta_risco', (int) $plano->paciente_id, ['escala_id' => (int) $e->id]);
            }

            return $e;
        });

        return back()->with($e->alerta ? 'warning' : 'success', $e->alerta
            ? 'Escala gravada. Item 9 do PHQ-9 positivo: o aviso aparece só para você.'
            : 'Escala gravada.');
    }
}
