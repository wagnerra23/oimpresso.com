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
        'rascunhos' => ['draft.view_all', 'draft.view_own'],
        'orcamentos' => ['quotation.view_all', 'quotation.view_own'],
        // Papel e link da venda: abrem para quem tem qualquer tela de venda, entrega, devolução ou reparo.
        'vendas' => ['sell.view', 'sell.create', 'sell.update', 'sell.payments', 'direct_sell.view', 'direct_sell.access', 'direct_sell.update',
            'view_own_sell_only', 'view_commission_agent_sell', 'draft.view_all', 'draft.view_own', 'quotation.view_all', 'quotation.view_own',
            'so.view_all', 'so.view_own', 'access_shipping', 'access_own_shipping', 'access_commission_agent_shipping',
            'access_sell_return', 'access_own_sell_return', 'repair.view', 'repair.view_own', 'repair.create', 'repair.update'],
        // Quanto o contato deve, comprou e pagou. Ver o cadastro dele não basta: é o que separa o atendimento de quem vende ou cobra.
        'devido' => ['sell.view', 'sell.create', 'sell.update', 'sell.payments', 'direct_sell.view', 'direct_sell.access', 'direct_sell.update',
            'view_own_sell_only', 'view_commission_agent_sell', 'purchase.view', 'view_own_purchase', 'purchase.create', 'purchase.update',
            'purchase.payments', 'account.access'],
    ];

    public function handle(Request $request, Closure $next, string $leitura): mixed
    {
        self::exigir($request->user(), $leitura);

        return $next($request);
    }

    /** Para o endereço que serve duas listas e só sabe qual depois de ler o pedido. */
    public static function exigir(mixed $pessoa, string $leitura): void
    {
        abort_unless(self::le($pessoa, $leitura), 403, 'Unauthorized action.');
    }

    /** Para a tela que abre do mesmo jeito e só deixa o valor de fora. */
    public static function le(mixed $pessoa, string $leitura): bool
    {
        return ! $pessoa instanceof User || ! self::vale($pessoa) || $pessoa->canAny(self::LEITURAS[$leitura]);
    }

    /** A regra está ligada para esta pessoa? O usuário central do programa de mesa atende todas as empresas e fica de fora. */
    public static function vale(User $pessoa): bool
    {
        return app(RegrasDaEmpresa::class)->vale('conferir_leituras', (int) $pessoa->business_id)
            && ! in_array((int) $pessoa->id, array_map('intval', (array) config('connector.delphi_master_user_ids', [])), true);
    }
}
