<?php

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\PedidoDeCarteirinha;

/**
 * A associação marca a etapa do pedido da carteirinha (US-ASSOC-019). Mesmas regras da tela de
 * associadas: empresa da sessão (ADR 0093), alcance por associação (D4) e `associacoes.editar`.
 */
class CarteirinhaController extends Controller
{
    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly PedidoDeCarteirinha $pedidos,
    ) {}

    public function salvar(Request $request, int $id): RedirectResponse
    {
        $u = $request->user();
        abort_unless($u?->can(AssociacoesAcesso::PERMISSAO_EDITAR) || $u?->can('superadmin'), 403);
        $biz = (int) $request->session()->get('user.business_id');
        $query = Associada::query()->where('assoc_associadas.business_id', $biz);
        $this->acesso->restringir($query, $u);
        /** @var Associada $associada */
        $associada = $query->findOrFail($id);

        $dados = $request->validate([
            'etapa' => ['required', 'integer', 'between:1,6'],
            'recado' => ['nullable', 'string', 'max:280'],
        ], ['recado.max' => 'O recado tem no máximo 280 caracteres.']);

        $this->pedidos->registrar($biz, (int) $associada->id, (int) $dados['etapa'], $dados['recado'] ?? null);

        return back()->with('success', 'Etapa da carteirinha atualizada: '.PedidoDeCarteirinha::ETAPAS[(int) $dados['etapa']]['titulo'].'.');
    }
}
