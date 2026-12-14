<?php

namespace Modules\Nutricao\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Nutricao\Entities\PlanoAlimentar;
use Modules\Nutricao\Entities\Recordatorio;
use Modules\Nutricao\Services\NutricaoAcesso;

/**
 * Recordatório 24h e plano alimentar por porções (US-NUT-003). Mesmo alcance do prontuário
 * (só o nutricionista do plano; fora → 404) e mesma regra de escrita: só CRN conferido grava, e o
 * plano é prescrição (`podePrescrever`). Sem cálculo de nutrientes até a TACO ser liberada.
 */
class PlanoAlimentarController extends Controller
{
    public function __construct(private readonly NutricaoAcesso $acesso) {}

    public function recordatorio(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podeEscrever($plano, $user), 403, 'Só nutricionista com CRN na equipe grava o recordatório.');
        $dados = $request->validate([
            'dia' => ['required', 'date', 'before_or_equal:today'],
            'itens' => ['required', 'array', 'min:1', 'max:40'],
            'itens.*.refeicao' => ['required', 'string', 'max:40'],
            'itens.*.horario' => ['nullable', 'date_format:H:i'],
            'itens.*.alimento' => ['required', 'string', 'max:120'],
            'itens.*.quantidade' => ['required', 'string', 'max:60'],
        ]);

        Recordatorio::query()->create([
            'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'paciente_id' => $plano->paciente_id,
            'dia' => $dados['dia'], 'itens' => array_values($dados['itens']), 'autor_id' => (int) $user->getAuthIdentifier(),
        ]);

        return back()->with('success', 'Recordatório gravado.');
    }

    public function prescrever(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podePrescrever($plano, $user), 403, 'Só nutricionista com CRN na equipe prescreve o plano alimentar.');
        $dados = $request->validate([
            'vigente_desde' => ['required', 'date'],
            'refeicoes' => ['required', 'array', 'min:1', 'max:10'],
            'refeicoes.*.refeicao' => ['required', 'string', 'max:40'],
            'refeicoes.*.horario' => ['nullable', 'date_format:H:i'],
            'refeicoes.*.itens' => ['required', 'array', 'min:1', 'max:20'],
            'refeicoes.*.itens.*.alimento' => ['required', 'string', 'max:120'],
            'refeicoes.*.itens.*.porcao' => ['required', 'string', 'max:60'],
            'orientacao' => ['nullable', 'string', 'max:2000'],
        ]);
        $membro = $this->acesso->membro($plano, $user);

        PlanoAlimentar::query()->create([
            'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'paciente_id' => $plano->paciente_id,
            'vigente_desde' => $dados['vigente_desde'], 'refeicoes' => array_values($dados['refeicoes']),
            'orientacao' => $dados['orientacao'] ?? null, 'autor_id' => (int) $user->getAuthIdentifier(),
            'crn_registro' => (string) $membro?->registro, 'crn_uf' => (string) $membro?->uf,
        ]);

        return back()->with('success', 'Plano alimentar prescrito.');
    }
}
