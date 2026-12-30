<?php

// O que a edição já muda sozinha hoje, medido em 28/12/2026 e revisto em 30/12/2026, com a mudança exata: outra mudança na mesma coluna fica
// vermelha. Consertou um destes? O teste fica vermelho e pede para tirar a linha daqui.
//
// `salvar`: o que muda quando a pessoa abre e salva sem mexer, e a regra que diz se é essa mudança mesmo.
// `sem_o_campo`: campo do envio que, quando não vem, é apagado em vez de ficar como estava, e como cada coluna fica.
// As telas de hoje mandam todos esses campos: a perda aparece se uma tela, ou outro sistema, deixar de mandar um.

$lancamento = ['sem_o_campo' => [
    'categoria_id' => ['fin_titulos.categoria_id' => 'vazio'], 'cliente_descricao' => ['fin_titulos.cliente_descricao' => 'vazio'],
    'conta_bancaria_id' => ['fin_titulos.conta_bancaria_id' => 'vazio'],
    'observacoes' => ['fin_titulos.observacoes' => 'vazio'], 'plano_conta_id' => ['fin_titulos.plano_conta_id' => 'vazio'],
]];

return [
    'lançamento de venda' => $lancamento,
    'lançamento de compra' => $lancamento,
    'lançamento de despesa' => $lancamento,
    'lançamento de manual' => $lancamento,
    'venda' => ['sem_o_campo' => [
        'pay_term_number' => ['transactions.pay_term_number' => 'vazio', 'transactions.pay_term_type' => 'vazio', 'fin_titulos.vencimento' => 'data', 'fin_titulos.metadata' => 'outro json'],
        'pay_term_type' => ['transactions.pay_term_number' => 'vazio', 'transactions.pay_term_type' => 'vazio', 'fin_titulos.vencimento' => 'data', 'fin_titulos.metadata' => 'outro json'],
    ]],
    'pedido de compra' => ['sem_o_campo' => [
        'additional_expense_key_1' => ['transactions.additional_expense_key_1' => 'vazio'], 'delivery_date' => ['transactions.delivery_date' => 'vazio'],
        'shipping_custom_field_1' => ['transactions.shipping_custom_field_1' => 'vazio'], 'shipping_custom_field_5' => ['transactions.shipping_custom_field_5' => 'vazio'],
    ]],
    'orçamento na venda nova' => ['sem_o_campo' => [
        'additional_expense_key_1' => ['transactions.additional_expense_key_1' => 'vazio'],
        'additional_expense_value_1' => ['transactions.additional_expense_value_1' => '0.0000'], 'commission_agent' => ['transactions.commission_agent' => 'vazio'],
        'custom_field_1' => ['transactions.custom_field_1' => 'vazio'], 'custom_field_4' => ['transactions.custom_field_4' => 'vazio'],
        'delivered_to' => ['transactions.delivered_to' => 'vazio'], 'delivery_person' => ['transactions.delivery_person' => 'vazio'],
        'export_custom_fields_info' => ['transactions.export_custom_fields_info' => 'vazio'],
        'is_export' => ['transactions.is_export' => '0', 'transactions.export_custom_fields_info' => 'vazio'], 'order_addresses' => ['transactions.order_addresses' => 'vazio'],
        'packing_charge' => ['transactions.packing_charge' => '0.0000'], 'packing_charge_type' => ['transactions.packing_charge_type' => 'vazio'],
        'pay_term_number' => ['transactions.pay_term_number' => 'vazio', 'transactions.pay_term_type' => 'vazio'],
        'pay_term_type' => ['transactions.pay_term_number' => 'vazio', 'transactions.pay_term_type' => 'vazio'],
        'prefer_payment_method' => ['transactions.prefer_payment_method' => 'vazio'], 'res_table_id' => ['transactions.res_table_id' => 'vazio'],
        'res_waiter_id' => ['transactions.res_waiter_id' => 'vazio'], 'service_custom_field_1' => ['transactions.service_custom_field_1' => 'vazio'],
        'shipping_address' => ['transactions.shipping_address' => 'vazio'], 'shipping_charges' => ['transactions.shipping_charges' => '0.0000'],
        'shipping_custom_field_1' => ['transactions.shipping_custom_field_1' => 'vazio'], 'shipping_custom_field_5' => ['transactions.shipping_custom_field_5' => 'vazio'],
        'shipping_details' => ['transactions.shipping_details' => 'vazio'], 'shipping_status' => ['transactions.shipping_status' => 'vazio'],
        'staff_note' => ['transactions.staff_note' => 'vazio'], 'types_of_service_id' => ['transactions.types_of_service_id' => 'vazio'],
    ]],
    'produto na tela antiga' => ['sem_o_campo' => [
        'expiry_period' => ['products.expiry_period' => 'vazio', 'products.expiry_period_type' => 'vazio'],
        'expiry_period_type' => ['products.expiry_period' => 'vazio', 'products.expiry_period_type' => 'vazio'],
        'product_custom_field1' => ['products.product_custom_field1' => 'vazio'], 'product_custom_field4' => ['products.product_custom_field4' => 'vazio'],
        'product_locations' => ['product_locations' => 'linha apagada'],
    ]],
    'categoria de produto' => ['sem_o_campo' => [
        'parent_id' => ['categories.parent_id' => '0'], 'short_code' => ['categories.short_code' => 'vazio'],
    ]],
    'grupo de impostos' => ['sem_o_campo' => [
        'name' => ['tax_rates.name' => 'vazio'],
    ]],
    'tipo de serviço' => ['sem_o_campo' => [
        'location_price_group' => ['types_of_services.location_price_group' => 'vazio'], 'packing_charge' => ['types_of_services.packing_charge' => '0.0000'],
    ]],
    'grupo de clientes' => ['sem_o_campo' => [
        'amount' => ['customer_groups.amount' => '0'],
    ]],
    'desconto' => ['sem_o_campo' => [
        'applicable_in_cg' => ['discounts.applicable_in_cg' => '0'], 'ends_at' => ['discounts.ends_at' => 'vazio'], 'is_active' => ['discounts.is_active' => '0'],
        'starts_at' => ['discounts.starts_at' => 'vazio'],
    ]],
    'conta no Financeiro' => ['sem_o_campo' => [
        'account_details' => ['accounts.account_details' => '[]'],
    ]],
    'plano de cobrança' => ['sem_o_campo' => [
        'ativo' => ['rb_plans.ativo' => '0'], 'fiscal_type' => ['rb_plans.fiscal_type' => 'none', 'rb_plans.fiscal_cfop' => 'vazio'], 'slug' => ['rb_plans.slug' => 'ssm-plano'],
    ]],
    'cliente' => ['sem_o_campo' => [
        'contact_type_radio' => ['contacts.contact_type' => 'vazio'], 'credit_limit' => ['contacts.credit_limit' => 'vazio'], 'first_name' => ['contacts.name' => 'vazio'],
    ]],
    'despesa' => ['sem_o_campo' => [
        'recur_interval' => ['transactions.recur_interval' => '0'],
    ]],
    'produto' => ['sem_o_campo' => [
        'expiry_period' => ['products.expiry_period' => 'vazio', 'products.expiry_period_type' => 'vazio'],
        'expiry_period_type' => ['products.expiry_period' => 'vazio', 'products.expiry_period_type' => 'vazio'],
        'product_custom_field1' => ['products.product_custom_field1' => 'vazio'], 'product_custom_field4' => ['products.product_custom_field4' => 'vazio'],
        'product_locations' => ['product_locations' => 'linha apagada'],
    ]],
];
