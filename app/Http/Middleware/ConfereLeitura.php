<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Closure;
use Illuminate\Http\Request;

/**
 * Leitura de valores e cadastros pede a mesma permissão da tela correspondente.
 * Uso: `->middleware('confere.leitura:expense.view,all_expense.access')` (basta uma delas).
 *
 * Só vale com a regra `conferir_leituras` ligada pela empresa (Segurança › Regras, que mostra antes quem
 * muda) ou para todas em `config/acesso.php`.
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
        'contatos' => ['customer.view', 'customer.view_own', 'supplier.view', 'supplier.view_own'],
        'leads' => ['crm.access_all_leads', 'crm.access_own_leads'],
    ];

    public function handle(Request $request, Closure $next, string $leitura): mixed
    {
        $pessoa = $request->user();
        if ($pessoa instanceof User && self::vale($pessoa) && ! $pessoa->canAny(self::LEITURAS[$leitura])) {
            abort(403, 'Unauthorized action.');
        }

        return $next($request);
    }

    /** A regra está ligada para esta pessoa? O usuário central do programa de mesa atende todas as empresas e fica de fora. */
    public static function vale(User $pessoa): bool
    {
        return app(RegrasDaEmpresa::class)->vale('conferir_leituras', (int) $pessoa->business_id)
            && ! in_array((int) $pessoa->id, array_map('intval', (array) config('connector.delphi_master_user_ids', [])), true);
    }
}
