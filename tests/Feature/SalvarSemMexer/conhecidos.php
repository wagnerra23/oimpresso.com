<?php

// O que a edição já muda sozinha hoje, medido em 28/12/2026. Serve para o teste avisar só do que é NOVO.
// `salvar`: coluna (ou tabela) que muda quando a pessoa abre e salva sem mexer.
// `sem_o_campo`: campo do envio que, quando não vem, é apagado em vez de ficar como estava.
// Consertou um destes? O teste fica vermelho e pede para tirar a linha daqui.

$lancamento = ['sem_o_campo' => ['cliente_descricao', 'observacoes', 'categoria_id', 'plano_conta_id', 'forma_pagamento', 'conta_bancaria_id']];
$segundos = ['transactions.transaction_date']; // 09:41:27 volta 09:41:00
// O valor igual é lido como valor novo ("30.25" e "30.2500"): estorna a baixa e lança outra.
$pagamento = ['salvar' => ['fin_caixa_movimentos', 'fin_titulo_baixas']];

return [
    'lançamento de venda' => $lancamento,
    'lançamento de compra' => $lancamento,
    'lançamento de despesa' => $lancamento,
    'lançamento de manual' => $lancamento,
    'venda' => ['salvar' => $segundos],
    'transferência' => ['salvar' => $segundos],
    'compra na tela antiga' => ['salvar' => $segundos],
    'pedido de compra' => ['salvar' => $segundos, 'sem_o_campo' => ['delivery_date', 'shipping_custom_field_1', 'shipping_custom_field_5', 'additional_expense_key_1']],
    // Orçamento da tela antiga aberto na venda nova: embalagem, despesa extra e arredondamento saem, e o total cai.
    'orçamento na venda nova' => ['salvar' => ['transactions.final_total', 'transactions.round_off_amount', 'transactions.is_kitchen_order', 'sell_line_warranties',
        'transaction_sell_lines.secondary_unit_quantity', 'transaction_sell_lines.res_service_staff_id'],
        'sem_o_campo' => ['res_table_id', 'res_waiter_id', 'shipping_details', 'shipping_address', 'shipping_status', 'delivered_to', 'delivery_person', 'shipping_custom_field_1',
            'shipping_custom_field_5', 'staff_note', 'is_export', 'export_custom_fields_info', 'additional_expense_key_1', 'additional_expense_value_1', 'commission_agent', 'prefer_payment_method',
            'custom_field_1', 'custom_field_4', 'types_of_service_id', 'packing_charge', 'packing_charge_type', 'service_custom_field_1', 'order_addresses', 'pay_term_number', 'pay_term_type']],
    'produto na tela antiga' => ['salvar' => ['products.warranty_id'], // com a garantia desligada na empresa
        'sem_o_campo' => ['product_locations', 'expiry_period', 'expiry_period_type', 'product_custom_field1', 'product_custom_field4']],
    'despesa' => ['sem_o_campo' => ['recur_interval']],
    'cliente' => ['sem_o_campo' => ['contact_type_radio', 'first_name', 'credit_limit']],
    'grupo de clientes' => ['sem_o_campo' => ['amount']],
    'conta no Financeiro' => ['sem_o_campo' => ['account_details']],
    'desconto' => ['sem_o_campo' => ['starts_at', 'ends_at', 'applicable_in_cg', 'is_active']],
    'plano de cobrança' => ['sem_o_campo' => ['slug', 'ativo', 'fiscal_type']],
    'tipo de serviço' => ['sem_o_campo' => ['location_price_group', 'packing_charge']],
    'categoria de produto' => ['sem_o_campo' => ['short_code', 'parent_id']],
    'grupo de impostos' => ['sem_o_campo' => ['name']],
    'pagamento em dinheiro' => $pagamento,
    'pagamento em cartão' => $pagamento,
    'pagamento na janela antiga' => $pagamento,
];
