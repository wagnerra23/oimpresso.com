<?php

namespace Modules\EducacaoFisica\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\EducacaoFisica\Entities\Bateria;
use Modules\EducacaoFisica\Services\EducacaoFisicaAcesso;

/**
 * Grava a bateria de testes (US-EF-004). Mesmo alcance do acompanhamento (fora da equipe → 404) e
 * mesma regra de escrita do plano (CREF, ou CREFITO no pilates, conferido). Ao menos um teste
 * físico preenchido; as faixas barram erro de digitação, não fazem diagnóstico.
 */
class BateriasController extends Controller
{
    public function __construct(private readonly EducacaoFisicaAcesso $acesso) {}

    public function store(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podePrescrever($plano, $user), 403, 'Só profissional com conselho conferido na equipe aplica a bateria.');
        $f = (array) config('educacaofisica.faixas_testes');
        $dados = $request->validate([
            'aplicada_em' => ['required', 'date', 'before_or_equal:today'],
            'tc6_m' => ['nullable', 'required_without_all:sentar_levantar_30s,tug_s', 'integer', "between:{$f['tc6_m'][0]},{$f['tc6_m'][1]}"],
            'sentar_levantar_30s' => ['nullable', 'integer', "between:{$f['sentar_levantar_30s'][0]},{$f['sentar_levantar_30s'][1]}"],
            'tug_s' => ['nullable', 'numeric', "between:{$f['tug_s'][0]},{$f['tug_s'][1]}"],
            'borg' => ['required', 'integer', 'between:0,10'],
            'dor_antes' => ['required', 'integer', 'between:0,10'],
            'dor_depois' => ['required', 'integer', 'between:0,10'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ], ['tc6_m.required_without_all' => 'Preencha ao menos um teste: TC6, sentar-levantar ou TUG.']);

        Bateria::query()->create($dados + [
            'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'paciente_id' => $plano->paciente_id,
            'autor_id' => (int) $user->getAuthIdentifier(),
        ]);

        return back()->with('success', 'Bateria registrada.');
    }
}
