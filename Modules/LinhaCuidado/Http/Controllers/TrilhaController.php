<?php

namespace Modules\LinhaCuidado\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\LinhaCuidado\Entities\LicaoConcluida;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\LinhaCuidado\Services\RegistroDeAcesso;

/**
 * Trilha educativa de dor (US-LC-009 · ADR 0461 D2): o profissional da equipe marca a lição vista
 * com o paciente. O progresso aparece para a equipe inteira. A lição pelo app é a US-LC-019.
 */
class TrilhaController extends Controller
{
    public function __construct(
        private readonly LinhaCuidadoAcesso $acesso,
        private readonly RegistroDeAcesso $log,
    ) {}

    public function store(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->membroDoUsuario($plano, $user)?->tipo === 'profissional', 403);
        $dados = $request->validate(['licao' => ['required', Rule::in(array_keys((array) config('linhacuidado.trilha_dor')))]]);

        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $ja = LicaoConcluida::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->where('licao', $dados['licao'])->exists();
        if (! $ja) {
            LicaoConcluida::query()->create([
                'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'licao' => $dados['licao'],
                'origem' => 'equipe', 'registrado_por' => (int) $user->getAuthIdentifier(), 'concluida_em' => now(),
            ]);
            $this->log->registrar($plano, $user, 'trilha_licao_concluida', ['licao' => $dados['licao']]);
        }

        return back()->with('success', 'Lição marcada como vista.');
    }
}
