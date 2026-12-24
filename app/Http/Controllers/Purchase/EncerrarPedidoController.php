<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\Controller;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Support\FiliaisDoUsuario;
use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * US-ESTOQUE-009: encerra o que falta de um pedido que o fornecedor não vai entregar, com o motivo, e reabre se ele
 * mudar de ideia. O pedido não move estoque nem dinheiro; só deixa de contar como "a chegar".
 */
class EncerrarPedidoController extends Controller
{
    public function __construct(private readonly TransactionUtil $transactionUtil) {}

    public function encerrar(Request $request, int $id): RedirectResponse
    {
        $motivo = $request->validate(['motivo' => 'required|string|max:255'], ['motivo.required' => 'Diga por que o restante não vai chegar.'])['motivo'];

        return $this->mudar($request, $id, function (Transaction $pedido) use ($motivo): string {
            if (! in_array($pedido->status, ['ordered', 'partial'], true)) {
                return 'Só o pedido que ainda tem algo a receber pode ser encerrado.';
            }
            $pedido->forceFill(['status' => 'completed', 'pedido_encerrado_em' => now()])->save();
            $this->transactionUtil->activityLog($pedido, 'po_encerrado', null, ['motivo' => $motivo]);

            return '';
        }, 'Pedido encerrado. O que faltava não conta mais como a chegar.');
    }

    public function reabrir(Request $request, int $id): RedirectResponse
    {
        return $this->mudar($request, $id, function (Transaction $pedido): string {
            if ($pedido->getAttribute('pedido_encerrado_em') === null) {
                return 'Este pedido não foi encerrado.';
            }
            $pedido->forceFill(['pedido_encerrado_em' => null])->save();
            $this->transactionUtil->updatePurchaseOrderStatus([$pedido->id]);
            $this->transactionUtil->activityLog($pedido, 'po_reaberto');

            return '';
        }, 'Pedido reaberto.');
    }

    /** @param  callable(Transaction): string  $mudanca  devolve o motivo da recusa, ou vazio */
    private function mudar(Request $request, int $id, callable $mudanca, string $feito): RedirectResponse
    {
        abort_unless(auth()->user()->can('purchase_order.update'), 403);
        $empresa = (int) $request->session()->get('user.business_id');
        abort_unless(app(RegrasDeSuprimentos::class)->ligada($empresa, 'encerrar_pedido'), 404);
        $filiais = FiliaisDoUsuario::lista($empresa);

        $recusa = DB::transaction(fn () => $mudanca(
            Transaction::where('business_id', $empresa)->where('type', 'purchase_order')
                ->when($filiais !== null, fn ($q) => $q->whereIn('location_id', $filiais))->lockForUpdate()->findOrFail($id)
        ));

        return back()->with('status', ['success' => $recusa === '' ? 1 : 0, 'msg' => $recusa === '' ? $feito : $recusa]);
    }
}
