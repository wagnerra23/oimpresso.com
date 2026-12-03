<?php

namespace Modules\TerapiaOcupacional\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\TerapiaOcupacional\Entities\PacingCota;
use Modules\TerapiaOcupacional\Entities\Termo;
use Modules\TerapiaOcupacional\Services\Telessaude\TermosDeTelessaude;
use Modules\TerapiaOcupacional\Services\TerapiaOcupacionalAcesso;

/**
 * Lado da TO do termo de telessaúde (US-TO-005) e da cota de pacing (US-TO-004). Mesmos portões do
 * prontuário: só a TO ativa da equipe do plano (404 para os demais) e com CREFITO completo (403).
 */
class TelessaudePacingController extends Controller
{
    public function __construct(
        private readonly TerapiaOcupacionalAcesso $acesso,
        private readonly TermosDeTelessaude $termos,
    ) {}

    public function emitirTermo(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podeEscrever($plano, $user), 403, 'Só terapeuta ocupacional com CREFITO cadastrado na equipe emite o termo.');
        $dados = $request->validate([
            'modalidades' => ['required', 'array', 'min:1'],
            'modalidades.*' => ['string', Rule::in(Termo::MODALIDADES_TELE)],
        ], ['modalidades.required' => 'Escolha ao menos uma modalidade de telessaúde.']);
        $membro = $this->acesso->membro($plano, $user);
        abort_if($membro === null, 403);
        $this->termos->emitir($plano, $membro, array_values($dados['modalidades']));

        return back()->with('success', 'Termo de telessaúde emitido. O paciente aceita no app.');
    }

    public function definirCota(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podeEscrever($plano, $user), 403, 'Só terapeuta ocupacional com CREFITO cadastrado na equipe combina a cota.');
        $max = (int) config('terapiaocupacional.pacing.cota_maxima', 24);
        $dados = $request->validate([
            'blocos_dia' => ['required', 'integer', 'between:1,'.$max],
            'orientacao' => ['nullable', 'string', 'max:500'],
        ]);
        $membro = $this->acesso->membro($plano, $user);
        abort_if($membro === null, 403);

        PacingCota::query()->create([
            'business_id' => $plano->business_id,
            'plano_id' => $plano->id,
            'paciente_id' => $plano->paciente_id,
            'blocos_dia' => (int) $dados['blocos_dia'],
            'orientacao' => $dados['orientacao'] ?? null,
            'autor_id' => (int) $user->getAuthIdentifier(),
            'crefito_registro' => (string) $membro->registro,
            'crefito_uf' => strtoupper((string) $membro->uf),
        ]);

        return back()->with('success', 'Cota de pacing registrada.');
    }
}