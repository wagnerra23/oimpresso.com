<?php

namespace Modules\LinhaCuidado\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\LinhaCuidado\Entities\Consentimento;
use Modules\LinhaCuidado\Services\Evolucao\PublicacaoNaLinha;
use Modules\LinhaCuidado\Services\Evolucao\PublicacaoRecusada;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\LinhaCuidado\Services\RegistroDeAcesso;

/**
 * Consentimento do paciente e evolução publicada pela tela do plano (US-LC-006 · ADR 0461 D4).
 * O consentimento é registrado por quem gere a equipe (presencial); a publicação usa a mesma
 * porta que os módulos de profissão (PublicacaoNaLinha).
 */
class EvolucoesController extends Controller
{
    public function __construct(
        private readonly LinhaCuidadoAcesso $acesso,
        private readonly PublicacaoNaLinha $publicacao,
        private readonly RegistroDeAcesso $log,
    ) {}

    public function store(Request $request, int $id): RedirectResponse
    {
        $plano = $this->acesso->planoOuFalha($id, $request->user());
        $dados = $request->validate(['titulo' => ['required', 'string', 'max:160'], 'resumo' => ['required', 'string', 'max:4000']]);
        try {
            $this->publicacao->publicar($plano, $request->user(), 'linhacuidado', $dados['titulo'], $dados['resumo']);
        } catch (PublicacaoRecusada $e) {
            throw ValidationException::withMessages(['resumo' => $e->getMessage()]);
        }

        return back()->with('success', 'Evolução publicada para a equipe.');
    }

    public function consentir(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podeGerirEquipe($plano, $user), 403);
        $request->validate(['confirmo' => ['accepted']], ['confirmo.accepted' => 'Confirme que o paciente consentiu.']);
        if ($this->publicacao->consentimentoVigente($plano) === null) {
            $c = Consentimento::query()->create([
                'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'versao' => Consentimento::VERSAO,
                'canal' => 'presencial', 'concedido_em' => now(), 'registrado_por' => (int) $user->getAuthIdentifier(),
            ]);
            $this->log->registrar($plano, $user, 'consentimento_registrado', ['consentimento_id' => $c->id]);
        }

        return back()->with('success', 'Consentimento registrado.');
    }

    public function revogar(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podeGerirEquipe($plano, $user), 403);
        $c = $this->publicacao->consentimentoVigente($plano);
        if ($c !== null) {
            $c->revogado_em = now();
            $c->save();
            $this->log->registrar($plano, $user, 'consentimento_revogado', ['consentimento_id' => $c->id]);
        }

        return back()->with('success', 'Consentimento revogado: novas publicações ficam bloqueadas.');
    }
}
