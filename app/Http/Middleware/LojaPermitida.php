<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Com a regra `conferir_loja`, quem é de uma loja não abre nem grava venda, compra, despesa, ajuste,
 * transferência, devolução ou pagamento de outra, também pelo endereço direto. As listas já filtram
 * por loja sem a regra; o que ela fecha é o registro aberto ou enviado pelo número.
 */
final class LojaPermitida
{
    /** Telas de lançamento => o número no endereço é de `transactions` ou de `transaction_payments`. */
    private const TELAS = [
        \App\Http\Controllers\SellController::class => 'transactions', \App\Http\Controllers\SellPosController::class => 'transactions',
        \App\Http\Controllers\SellReturnController::class => 'transactions', \App\Http\Controllers\PurchaseController::class => 'transactions',
        \App\Http\Controllers\PurchaseReturnController::class => 'transactions', \App\Http\Controllers\ExpenseController::class => 'transactions',
        \App\Http\Controllers\StockAdjustmentController::class => 'transactions', \App\Http\Controllers\StockTransferController::class => 'transactions',
        \App\Http\Controllers\TransactionPaymentController::class => 'transaction_payments',
        \App\Http\Controllers\PurchaseOrderController::class => 'transactions', \App\Http\Controllers\SalesOrderController::class => 'transactions',
    ];

    /** Nomes no endereço que são o número do lançamento; variação, contato e loja não entram. */
    private const NUMERO = ['id', 'transaction_id', 'vendaId', 'sell', 'po', 'expense', 'purchase', 'purchase_order', 'purchase_order_id', 'sales_order', 'purchase_return',
        'sell_return', 'stock_adjustment', 'stock_transfer', 'payment', 'payment_id'];

    /** Lançamento que vem no corpo do pedido, e não no endereço. */
    private const NO_CORPO = ['transaction_id', 'purchase_id', 'sell_id'];

    private const CAMPOS = ['location_id', 'transfer_location_id', 'select_location_id'];

    public function __construct(private readonly RegrasDaEmpresa $regras) {}

    /** `$tabela` vem da rota, na API; nas telas, do controlador. `$corpo` é um campo a mais com o número do lançamento. */
    public function handle(Request $request, Closure $next, ?string $tabela = null, string $corpo = ''): Response
    {
        $u = $request->user();
        $tabela ??= self::TELAS[ltrim((string) $request->route()?->getControllerClass(), '\\')] ?? null;
        if ($tabela === null || ! $u instanceof User || $this->regras->vale('conferir_loja', (int) $u->business_id) === false) {
            return $next($request);
        }
        $lojas = $u->permitted_locations((int) $u->business_id);
        if ($lojas === 'all' || $this->pode($request, array_map(intval(...), (array) $lojas), $tabela, (int) $u->business_id, $corpo)) {
            return $next($request);
        }

        $aviso = 'Este lançamento é de uma loja que você não acessa.';

        return $request->expectsJson() || $request->ajax() && ! $request->header('X-Inertia')
            ? response()->json(['success' => false, 'msg' => $aviso, 'message' => $aviso], 403) : abort(403, $aviso);
    }

    /** @param  array<int, int>  $lojas */
    private function pode(Request $request, array $lojas, string $tabela, int $businessId, string $corpo): bool
    {
        if (! $request->isMethod('GET')) {
            foreach (array_filter([...self::NO_CORPO, $corpo]) as $campo) {
                if (! $this->alcanca($request->input($campo), 'transactions', $lojas, $businessId)) {
                    return false;
                }
            }
            foreach (self::CAMPOS as $campo) {
                $loja = $request->input($campo);
                if (is_numeric($loja) && ! in_array((int) $loja, $lojas, true) && ! $this->destinoDeTransferencia($request, $campo)) {
                    return false;
                }
            }
        }
        $noEndereco = array_intersect_key($request->route()?->parameters() ?? [], array_flip(self::NUMERO));
        // `payments/{payment}` com GET mostra os pagamentos da venda: ali o número é o da venda.
        $daVenda = $tabela === 'transactions' || array_key_exists('transaction_id', $noEndereco) || $request->route()?->getActionMethod() === 'show';

        return $this->alcanca(reset($noEndereco), $daVenda ? 'transactions' : 'transaction_payments', $lojas, $businessId);
    }

    /**
     * Todos os lançamentos do valor ("7", ou "7,8" na API) são de loja da pessoa?
     *
     * @param  array<int, int>  $lojas
     */
    private function alcanca(mixed $valor, string $tabela, array $lojas, int $businessId): bool
    {
        foreach (is_scalar($valor) ? explode(',', (string) $valor) : [] as $id) {
            // "7abc" também vale 7 para o banco, então a conta é a mesma dele.
            if ((int) $id > 0 && ! $this->umAlcanca((int) $id, $tabela, $lojas, $businessId)) {
                return false;
            }
        }

        return true;
    }

    /** @param  array<int, int>  $lojas */
    private function umAlcanca(int $id, string $tabela, array $lojas, int $businessId): bool
    {
        $transacao = $tabela === 'transactions' ? $id : (int) DB::table('transaction_payments')->where('business_id', $businessId)->where('id', $id)->value('transaction_id');
        $t = DB::table('transactions')->where('business_id', $businessId)->where('id', $transacao)->first(['id', 'location_id', 'type', 'transfer_parent_id']);
        if ($t === null || $t->location_id === null) {
            return true; // não existe ou não é de loja: quem decide é a própria tela
        }
        // Transferência tem dois lados: quem é de qualquer um deles vê.
        $outro = in_array($t->type, ['sell_transfer', 'purchase_transfer'], true) ? DB::table('transactions')->where('business_id', $businessId)
            ->where(fn ($q) => $q->where('transfer_parent_id', $t->id)->orWhere('id', (int) $t->transfer_parent_id))->value('location_id') : null;

        return in_array((int) $t->location_id, $lojas, true) || ($outro !== null && in_array((int) $outro, $lojas, true));
    }

    /** Mandar mercadoria para outra loja é o normal da transferência: só a origem precisa ser a da pessoa. */
    private function destinoDeTransferencia(Request $request, string $campo): bool
    {
        return $campo === 'transfer_location_id' && is_numeric($request->input('location_id'));
    }
}
