<?php

namespace Modules\LinhaCuidado\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\LinhaCuidado\Entities\MensagemDoMural;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\LinhaCuidado\Services\RegistroDeAcesso;

/**
 * Mural de discussão de caso (US-LC-007 · ADR 0461 D2/D4). Escreve quem está na equipe como
 * profissional; lê quem alcança o plano. O log guarda só o id da mensagem, nunca o texto.
 */
class MuralController extends Controller
{
    public function __construct(
        private readonly LinhaCuidadoAcesso $acesso,
        private readonly RegistroDeAcesso $log,
    ) {}

    public function store(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        $eu = $this->acesso->membroDoUsuario($plano, $user);
        abort_unless($eu?->tipo === 'profissional', 403);
        $dados = $request->validate(['texto' => ['required', 'string', 'max:2000']]);

        $m = MensagemDoMural::query()->create([
            'business_id' => $plano->business_id,
            'plano_id' => $plano->id,
            'membro_id' => $eu->id,
            'texto' => trim($dados['texto']),
        ]);
        $this->log->registrar($plano, $user, 'mural_mensagem', ['mensagem_id' => $m->id]);

        return back()->with('success', 'Mensagem no mural.');
    }
}
