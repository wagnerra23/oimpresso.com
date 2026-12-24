<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\User;
use Closure;
use Illuminate\Http\Request;

/**
 * Leitura de valores e cadastros pede a mesma permissão da tela correspondente.
 * Uso: `->middleware('confere.leitura:expense.view,all_expense.access')` (basta uma delas).
 *
 * Só vale com `acesso.conferir_leituras` ligado; antes, `php artisan acesso:conferir` mostra quem muda.
 */
final class ConfereLeitura
{
    /** Rotas cobertas e a permissão de cada uma; as rotas e o comando de conferência leem daqui. */
    public const LEITURAS = [
        'home' => ['dashboard.data'],
        'itens' => ['purchase_n_sell_report.view'],
        'lucro' => ['profit_loss_report.view'],
        'contas' => ['account.access'],
        'despesas' => ['all_expense.access', 'view_own_expense'],
        'caixa' => ['view_cash_register'],
        'estoque' => ['stock_report.view'],
        'produtos' => ['product.view', 'product.create', 'sell.create', 'direct_sell.access', 'purchase.create'],
    ];

    public function handle(Request $request, Closure $next, string $leitura): mixed
    {
        $pessoa = $request->user();
        if (config('acesso.conferir_leituras') && $pessoa instanceof User
            && ! $pessoa->canAny(self::LEITURAS[$leitura])
            && ! in_array((int) $pessoa->id, array_map('intval', (array) config('connector.delphi_master_user_ids', [])), true)) {
            abort(403, 'Unauthorized action.');
        }

        return $next($request);
    }
}
