<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\InicioDaAssociacao;

/**
 * Início da associação (PR U1 · U1-02/U1-03): a primeira tela da diretoria, no lugar da visão
 * geral de vendas. Mesmo portão das telas do módulo (pacote + `associacoes.access`).
 *
 * O superadmin na empresa da plataforma não tem associação própria: vai para o painel dela.
 */
class InicioController extends Controller
{
    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly InicioDaAssociacao $inicio,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);
        if ($this->acesso->vePlataforma($user)) {
            return redirect()->route('associacoes.plataforma');
        }
        $biz = (int) $request->session()->get('user.business_id');
        $associacao = $this->inicio->associacao($user, $biz);

        return Inertia::render('Associacoes/Inicio', [
            'associacao' => $associacao === null ? null : [
                'nome' => (string) $associacao->nome,
                'sigla' => $associacao->sigla,
                'cidade' => (string) $associacao->cidade,
            ],
            'usuario' => trim((string) $user->getAttribute('first_name')),
            'pode_editar' => (bool) ($user->can(AssociacoesAcesso::PERMISSAO_EDITAR) || $user->can('superadmin')),
            'passos' => Inertia::defer(fn () => $this->inicio->passos($user, $biz)),
            'blocos' => Inertia::defer(fn () => $this->inicio->blocos($user, $biz)),
            // US-ASSOC-008: etapas atrasadas dos processos abertos. Só aviso; nada trava.
            'processos_atrasados' => Inertia::defer(fn () => app(\Modules\Associacoes\Services\MotorDeProcessos::class)
                ->atrasados($biz, app(AssociacoesAcesso::class)->associacoesVisiveis($user))),
            // US-ASSOC-046: Plano da associação (o que o Premium inclui). Só para a associação, nunca para o associado.
            'plano' => Inertia::defer(fn () => $associacao === null ? null : app(\Modules\Associacoes\Services\PlanoDaAssociacao::class)->estado($associacao)),
        ]);
    }
}
