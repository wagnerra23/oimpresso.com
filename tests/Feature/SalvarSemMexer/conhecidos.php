<?php

// O que a edição já muda sozinha hoje, medido em 28/12/2026, com a mudança exata: outra mudança na mesma coluna fica
// vermelha. Consertou um destes? O teste fica vermelho e pede para tirar a linha daqui.
//
// `salvar`: o que muda quando a pessoa abre e salva sem mexer, e a regra que diz se é essa mudança mesmo.
// `sem_o_campo`: campo do envio que, quando não vem, é apagado em vez de ficar como estava, e como cada coluna fica.
// As telas de hoje mandam todos esses campos: a perda aparece se uma tela, ou outro sistema, deixar de mandar um.

$cada = fn (Closure $eEssa): Closure => fn (array $ds): bool => array_filter($ds, fn (array $d): bool => $d['tipo'] !== 'mudou' || ! $eEssa($d['de'], $d['para'])) === [];
$vira = fn (mixed $de, mixed $para): Closure => $cada(fn (mixed $a, mixed $d): bool => $a == $de && $d === $para);
$novas = fn (array $ds): array => array_column(array_filter($ds, fn (array $d): bool => $d['tipo'] === 'nova'), 'para');

// 09:41:27 volta 09:41:00; o dia, a hora e o minuto ficam.
$segundos = ['transactions.transaction_date' => $cada(fn (string $de, string $para): bool => $de !== $para && $para === substr($de, 0, 17).'00')];

// O valor igual é lido como valor novo ("30.25" e "30.2500"): estorna a baixa e lança outra igual. Uma de cada, 30,25, na mesma conta.
$pagamento = ['salvar' => [
    'fin_titulo_baixas' => function (array $ds) use ($novas): bool {
        [$volta, $nova] = [...$novas($ds), [], []];

        return count($ds) === 2 && $volta['valor_baixa'] === '-30.2500' && $nova['valor_baixa'] === '30.2500' && $volta['estorno_de_id'] !== null && $nova['estorno_de_id'] === null
            && [$volta['titulo_id'], $volta['conta_bancaria_id'], $volta['meio_pagamento']] === [$nova['titulo_id'], $nova['conta_bancaria_id'], $nova['meio_pagamento']]
            && $nova['data_baixa'] === now()->subDay()->toDateString();
    },
    'fin_caixa_movimentos' => function (array $ds) use ($novas): bool {
        [$volta, $nova] = [...$novas($ds), [], []];

        return count($ds) === 2 && [$volta['tipo'], $volta['valor'], $nova['tipo'], $nova['valor']] === ['ajuste', '30.2500', 'entrada', '30.2500']
            && $volta['conta_bancaria_id'] === $nova['conta_bancaria_id'] && $nova['data'] === now()->subDay()->toDateString();
    },
]];

$lancamento = ['sem_o_campo' => [
    'categoria_id' => ['fin_titulos.categoria_id' => 'vazio'], 'cliente_descricao' => ['fin_titulos.cliente_descricao' => 'vazio'],
    'conta_bancaria_id' => ['fin_titulos.conta_bancaria_id' => 'vazio'], 'forma_pagamento' => ['fin_titulos.forma_pagamento' => 'vazio'],
    'observacoes' => ['fin_titulos.observacoes' => 'vazio'], 'plano_conta_id' => ['fin_titulos.plano_conta_id' => 'vazio'],
]];

return [
    'lançamento de venda' => $lancamento,
    'lançamento de compra' => $lancamento,
    'lançamento de despesa' => $lancamento,
    'lançamento de manual' => $lancamento,
    'venda' => ['salvar' => $segundos, 'sem_o_campo' => [
        'pay_term_number' => ['transactions.pay_term_number' => 'vazio', 'transactions.pay_term_type' => 'vazio', 'fin_titulos.vencimento' => 'data', 'fin_titulos.metadata' => 'outro json'],
        'pay_term_type' => ['transactions.pay_term_number' => 'vazio', 'transactions.pay_term_type' => 'vazio', 'fin_titulos.vencimento' => 'data', 'fin_titulos.metadata' => 'outro json'],
    ]],
    'transferência' => ['salvar' => $segundos],
    'compra na tela antiga' => ['salvar' => $segundos],
    'pedido de compra' => ['salvar' => $segundos, 'sem_o_campo' => [
        'additional_expense_key_1' => ['transactions.additional_expense_key_1' => 'vazio'], 'delivery_date' => ['transactions.delivery_date' => 'vazio'],
        'shipping_custom_field_1' => ['transactions.shipping_custom_field_1' => 'vazio'], 'shipping_custom_field_5' => ['transactions.shipping_custom_field_5' => 'vazio'],
    ]],
    // Orçamento da tela antiga aberto na venda nova: imposto, embalagem, despesa extra e arredondamento saem do total, e ele cai.
    // Com imposto por item é pior: a linha perde o imposto também.
    'orçamento na venda nova' => ['salvar' => [
        'transactions.final_total' => $vira('87.9100', '64.9000'),
        'transactions.total_before_tax' => $vira('60.0000', '63.0000'),
        'transactions.tax_amount' => $vira('5.5000', '5.8000'),
        'transactions.round_off_amount' => $vira('0.0100', '0.0000'),
        'transactions.is_kitchen_order' => $vira(1, 0),
        'transaction_sell_lines.unit_price_inc_tax' => $vira('20.0000000000', '21.0000000000'),
        'transaction_sell_lines.secondary_unit_quantity' => $vira('1.5000', '0.0000'),
        'transaction_sell_lines.res_service_staff_id' => $cada(fn (mixed $de, mixed $para): bool => $de > 0 && $para === null),
        'sell_line_warranties' => fn (array $ds): bool => array_column($ds, 'tipo') === ['apagada'],
    ], 'sem_o_campo' => [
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
    // Com a garantia desligada na empresa.
    'produto na tela antiga' => ['salvar' => ['products.warranty_id' => $cada(fn (mixed $de, mixed $para): bool => $de > 0 && $para === null)], 'sem_o_campo' => [
        'expiry_period' => ['products.expiry_period' => 'vazio', 'products.expiry_period_type' => 'vazio'],
        'expiry_period_type' => ['products.expiry_period' => 'vazio', 'products.expiry_period_type' => 'vazio'],
        'product_custom_field1' => ['products.product_custom_field1' => 'vazio'], 'product_custom_field4' => ['products.product_custom_field4' => 'vazio'],
        'product_locations' => ['product_locations' => 'linha apagada'],
    ]],
    'pagamento em dinheiro' => $pagamento,
    'pagamento em cartão' => $pagamento,
    'pagamento na janela antiga' => $pagamento,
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
        'product_locations' => ['product_locations' => 'linha apagada'], 'warranty_id' => ['products.warranty_id' => 'vazio'],
    ]],
];
