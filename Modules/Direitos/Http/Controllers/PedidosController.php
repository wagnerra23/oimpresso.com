<?php

namespace Modules\Direitos\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Direitos\Entities\Pedido;
use Modules\Direitos\Services\AcompanhamentoDePedido;
use Modules\Direitos\Services\DireitosAcesso;

/**
 * Pedidos do dossiê (US-DIREITOS-006/007): abrir e mudar a situação. Plano fora do alcance (ou de outra
 * empresa) → 404, pela regra do LinhaCuidado.
 */
class PedidosController extends Controller
{
    public function __construct(
        private readonly DireitosAcesso $acesso,
        private readonly AcompanhamentoDePedido $acompanhamento,
    ) {}

    public function store(Request $request, int $id): RedirectResponse
    {
        $plano = $this->acesso->planoOuFalha($id, $request->user());
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(Pedido::tipos())],
            'orgao' => ['nullable', 'string', 'max:60'],
            'avisar_whatsapp' => ['nullable', 'boolean'],
            'observacao' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->acompanhamento->criar($plano, $request->user(), $dados);

        return back()->with('success', 'Pedido aberto no dossiê.');
    }

    public function situacao(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $pedido = Pedido::query()->where('business_id', (int) $request->session()->get('user.business_id'))->findOrFail($id);
        $this->acesso->planoOuFalha((int) $pedido->plano_id, $user);
        $dados = $request->validate([
            'situacao' => ['required', Rule::in(Pedido::situacoes())],
            'protocolo' => ['nullable', 'string', 'max:60'],
            'protocolado_em' => ['nullable', 'date'],
            'pericia_em' => ['nullable', 'date'],
            'pericia_local' => ['nullable', 'string', 'max:160'],
            'resultado' => ['nullable', Rule::in(Pedido::RESULTADOS)],
            'decidido_em' => ['nullable', 'date'],
        ]);

        $aviso = $this->acompanhamento->mudar($pedido, $user, $dados['situacao'], $dados);
        $msg = 'Situação atualizada: '.Pedido::rotuloDaSituacao($dados['situacao']).'.';
        if ($aviso !== null) {
            $msg .= $aviso['enviado'] ? ' Aviso enviado para a fila do WhatsApp.' : ' O aviso pelo WhatsApp não saiu ('.($aviso['motivo'] ?? 'sem motivo').').';
        }

        return back()->with('success', $msg);
    }
}
