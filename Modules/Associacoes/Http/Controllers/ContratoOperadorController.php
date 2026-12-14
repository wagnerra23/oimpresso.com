<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\ContratoDeOperador;
use Modules\Associacoes\Services\InicioDaAssociacao;

/**
 * Termo de operador LGPD na empresa da associação (US-ASSOC-006 · ADR 0463 D1 · ADR 0469).
 *
 * A associação lê o termo (MINUTA, revisão jurídica pendente) e aceita a versão atual; o aceite fica
 * com quem, quando, a versão e o hash do texto. Ler exige `associacoes.access` (o portão das telas);
 * aceitar exige `associacoes.editar`. A plataforma (superadmin fora da empresa de uma associação) não
 * aceita em nome de ninguém: ela vê a situação na tela de empresas.
 */
class ContratoOperadorController extends Controller
{
    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly InicioDaAssociacao $inicio,
        private readonly ContratoDeOperador $contrato,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        if ($this->acesso->vePlataforma($request->user())) {
            return redirect()->route('associacoes.empresas.index');
        }
        $a = $this->associacao($request);

        return Inertia::render('Associacoes/ContratoOperador', [
            'associacao' => $a === null ? null : ['id' => (int) $a->id, 'nome' => (string) $a->nome],
            'versao' => ContratoDeOperador::VERSAO,
            'texto' => ContratoDeOperador::texto(),
            'situacao' => $a === null ? null : $this->contrato->situacao((int) $a->business_id, (int) $a->id),
            'pode_aceitar' => $this->podeAceitar($request),
        ]);
    }

    public function aceitar(Request $request): RedirectResponse
    {
        abort_if($this->acesso->vePlataforma($request->user()), 403);
        // Quem aceita é a associação; o superadmin em suporte não aceita em nome dela (ADR 0469 D6).
        abort_unless($this->podeAceitar($request), 403);
        $a = $this->associacao($request);
        abort_if($a === null, 404);
        $request->validate(['versao' => ['required', 'in:'.ContratoDeOperador::VERSAO]], [
            'versao.in' => 'O termo mudou enquanto a tela estava aberta. Leia a versão nova e aceite de novo.',
        ]);
        $this->contrato->aceitar($a, $request->user());

        return back()->with('success', 'Termo de operador aceito.');
    }

    private function associacao(Request $request): ?Associacao
    {
        return $this->inicio->associacao($request->user(), (int) $request->session()->get('user.business_id'));
    }

    private function podeAceitar(Request $request): bool
    {
        $u = $request->user();

        return (bool) ($u?->can(AssociacoesAcesso::PERMISSAO_EDITAR) && ! $u->can('superadmin'));
    }
}
