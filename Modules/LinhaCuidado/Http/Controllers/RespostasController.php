<?php

namespace Modules\LinhaCuidado\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\LinhaCuidado\Entities\Resposta;
use Modules\LinhaCuidado\Services\Instrumentos\InstrumentosComuns;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\LinhaCuidado\Services\RegistroDeAcesso;

/**
 * Registro dos instrumentos comuns no marco (US-LC-003 · ADR 0461 D2/D8). Quem está na equipe
 * como profissional, o coordenador e quem tem `linhacuidado.editar` registram. Uma resposta por
 * instrumento e marco; o escore é calculado aqui e mostrado como "escore calculado".
 */
class RespostasController extends Controller
{
    public function __construct(
        private readonly LinhaCuidadoAcesso $acesso,
        private readonly InstrumentosComuns $instrumentos,
        private readonly RegistroDeAcesso $log,
    ) {}

    public function store(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        $eu = $this->acesso->membroDoUsuario($plano, $user);
        abort_unless($this->acesso->podeGerirEquipe($plano, $user) || $eu?->tipo === 'profissional', 403);

        $liberados = $this->instrumentos->liberados();
        $dados = $request->validate([
            'instrumento' => ['required', Rule::in(array_keys($liberados))],
            'marco' => ['required', Rule::in(array_keys($this->instrumentos->marcos()))],
            'respostas' => ['required', 'array'],
        ], ['instrumento.in' => 'Instrumento indisponível (sem licença liberada ou fora da linha).']);
        if (! in_array($dados['marco'], $liberados[$dados['instrumento']]['marcos'], true)) {
            throw ValidationException::withMessages(['marco' => 'Este instrumento não é aplicado neste marco.']);
        }
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $existe = Resposta::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
            ->where('instrumento', $dados['instrumento'])->where('marco', $dados['marco'])->exists();
        if ($existe) {
            throw ValidationException::withMessages(['marco' => 'Este marco já tem resposta deste instrumento.']);
        }
        try {
            $p = $this->instrumentos->pontuar($dados['instrumento'], $dados['respostas']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['respostas' => $e->getMessage()]);
        }

        $r = Resposta::query()->create([
            'business_id' => $plano->business_id,
            'plano_id' => $plano->id,
            'instrumento' => $dados['instrumento'],
            'marco' => $dados['marco'],
            'respostas' => $p['respostas'],
            'escore' => $p['escore'],
            'versao_regra' => $p['versao_regra'],
            'origem' => 'equipe',
            'registrado_por' => (int) $user->getAuthIdentifier(),
        ]);
        $this->log->registrar($plano, $user, 'resposta_registrada', ['resposta_id' => $r->id, 'instrumento' => $r->instrumento, 'marco' => $r->marco]);

        return back()->with('success', 'Escore calculado e registrado no marco.');
    }
}
