<?php

declare(strict_types=1);

namespace App\Services\Acesso;

/**
 * Pontos de partida para criar uma função. Só marcam caixas no formulário: quem cria confere e salva,
 * e o que a empresa não tem no formulário (módulo desligado) simplesmente não aparece marcado.
 */
final class ModelosDeFuncao
{
    private const VENDEDOR = ['sell.view', 'sell.create', 'direct_sell.access', 'view_own_sell_only', 'customer.view', 'customer.create', 'customer.update',
        'product.view', 'quotation.view_own', 'draft.view_own', 'so.view_own', 'so.create', 'print_invoice', 'access_default_selling_price'];

    private const CAIXA = ['sell.view', 'direct_sell.view', 'sell.create', 'sell.payments', 'customer.view', 'customer.create', 'product.view', 'view_cash_register',
        'close_cash_register', 'print_invoice', 'access_default_selling_price'];

    private const FINANCEIRO = ['account.access', 'all_expense.access', 'expense.add', 'expense.edit', 'direct_sell.view', 'sell.payments', 'edit_sell_payment',
        'purchase.view', 'purchase.payments', 'edit_purchase_payment', 'customer.view', 'supplier.view', 'dashboard.data', 'profit_loss_report.view',
        'expense_report.view', 'contacts_report.view', 'purchase_n_sell_report.view', 'register_report.view', 'tax_report.view', 'view_export_buttons'];

    /**
     * O módulo Financeiro tem permissões próprias, sem as quais nem o menu dele aparece. Ficam de fora, para marcar à mão: pagar pelo
     * banco, aprovar, dispensar juros, cancelar cobrança, cadastrar conta bancária e dar acesso ao contador.
     */
    private const MODULO_FINANCEIRO = ['financeiro.access', 'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.create',
        'financeiro.contas_receber.baixar', 'financeiro.contas_pagar.view', 'financeiro.contas_pagar.create', 'financeiro.contas_pagar.pagar',
        'financeiro.lancamentos.create', 'financeiro.extrato.view', 'financeiro.conciliacao.manage', 'financeiro.relatorios.view'];

    private const ESTOQUE = ['product.view', 'product.create', 'product.update', 'product.opening_stock', 'product.armazenagem', 'view_purchase_price',
        'purchase.view', 'purchase.create', 'purchase.update', 'purchase.update_status', 'purchase_order.view_all', 'purchase_order.create',
        'purchase_requisition.view_all', 'purchase_requisition.create', 'supplier.view', 'supplier.create', 'supplier.update', 'category.view', 'brand.view',
        'unit.view', 'variation.view', 'stock_report.view', 'print_labels.access'];

    private const GERENTE_A_MAIS = ['sell.update', 'direct_sell.update', 'quotation.view_all', 'quotation.update', 'draft.view_all', 'draft.update',
        'so.view_all', 'so.update', 'access_shipping', 'access_sell_return', 'discount.view', 'discount.manage', 'sales_representative.view',
        'trending_product_report.view', 'view_product_stock_value', 'user.view', 'sale.history.view'];

    /** "Só as próprias" e "todas" são escolhas da mesma pergunta: gerente fica só com a segunda. */
    private const SO_O_PROPRIO = ['view_own_sell_only', 'quotation.view_own', 'draft.view_own', 'so.view_own'];

    private const CONTADOR = ['direct_sell.view', 'purchase.view', 'customer.view', 'supplier.view', 'product.view', 'tax_rate.view',
        'tax_report.view', 'profit_loss_report.view', 'expense_report.view', 'purchase_n_sell_report.view', 'stock_report.view', 'view_export_buttons'];

    /** @return array<int, array{chave: string, nome: string, para: string, permissoes: array<int, string>}> */
    public static function todos(): array
    {
        $gerente = array_values(array_diff(
            array_unique([...self::VENDEDOR, ...self::CAIXA, ...self::FINANCEIRO, ...self::MODULO_FINANCEIRO, ...self::ESTOQUE, ...self::GERENTE_A_MAIS]),
            self::SO_O_PROPRIO,
        ));

        return [
            ['chave' => 'vendedor', 'nome' => 'Vendedor', 'para' => 'Vende, faz orçamento e vê só as próprias vendas. Não vê custo.', 'permissoes' => self::VENDEDOR],
            ['chave' => 'caixa', 'nome' => 'Operador de caixa', 'para' => 'Vende no balcão, recebe, abre e fecha o caixa.', 'permissoes' => self::CAIXA],
            ['chave' => 'financeiro', 'nome' => 'Financeiro', 'para' => 'Contas, pagamentos, despesas e relatórios de resultado.', 'permissoes' => [...self::FINANCEIRO, ...self::MODULO_FINANCEIRO]],
            ['chave' => 'estoque', 'nome' => 'Compras e estoque', 'para' => 'Produtos, compras, fornecedores e posição de estoque.', 'permissoes' => self::ESTOQUE],
            ['chave' => 'gerente', 'nome' => 'Gerente', 'para' => 'Opera e acompanha tudo. Não exclui, não mexe em usuários nem na configuração.', 'permissoes' => $gerente],
            ['chave' => 'contador', 'nome' => 'Contador (só consulta)', 'para' => 'Vê vendas, compras, impostos e os relatórios de despesas e resultado. Não altera nada.', 'permissoes' => self::CONTADOR],
        ];
    }
}
