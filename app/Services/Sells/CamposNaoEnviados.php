<?php

declare(strict_types=1);

namespace App\Services\Sells;

/**
 * UC-SEDIT-24 · na edição da venda, o que o pedido não traz fica como está gravado.
 *
 * O `updateSellTransaction` nasceu para o form Blade, que manda tudo: chave ausente virava null ou zero. A tela React, a
 * API e a loja virtual mandam só parte, e salvar sem mexer apagava entrega, atendente, despesa extra e observação do item.
 * Aqui a coluna cuja chave não veio sai do que vai ser gravado, e o valor no banco não é tocado: nada é lido, convertido
 * nem arredondado. Chave que veio vazia continua apagando, porque aí a pessoa apagou.
 *
 * O form Blade segue sem esta regra: nele, caixa desmarcada é chave ausente, e ausente quer dizer "não".
 */
final class CamposNaoEnviados
{
    /** Colunas da venda => chaves do pedido que as gravam, quando o nome não é o mesmo. */
    private const OUTRO_NOME = [
        'additional_notes' => ['sale_note', 'additional_notes'],
        'selling_price_group_id' => ['selling_price_group_id', 'price_group', 'types_of_service_price_group'],
        'export_custom_fields_info' => ['is_export', 'export_custom_fields_info'],
        'tax_id' => ['tax_rate_id'],
        'pay_term_number' => ['pay_term_number', 'pay_term_type'],
        'pay_term_type' => ['pay_term_number', 'pay_term_type'],
    ];

    private const MESMO_NOME = [
        'staff_note', 'custom_field_1', 'custom_field_2', 'custom_field_3', 'custom_field_4', 'commission_agent',
        'shipping_details', 'customer_secondary_address', 'shipping_address', 'shipping_status', 'delivered_to', 'delivery_person',
        'shipping_custom_field_1', 'shipping_custom_field_2', 'shipping_custom_field_3', 'shipping_custom_field_4', 'shipping_custom_field_5',
        'is_suspend', 'is_recurring', 'recur_interval', 'recur_interval_type', 'subscription_repeat_on', 'recur_repetitions',
        'order_addresses', 'types_of_service_id', 'vehicle_id', 'service_custom_field_1', 'service_custom_field_2',
        'service_custom_field_3', 'service_custom_field_4', 'service_custom_field_5', 'service_custom_field_6',
        'res_table_id', 'res_waiter_id', 'sales_order_ids', 'prefer_payment_method', 'prefer_payment_account', 'is_export',
        'additional_expense_key_1', 'additional_expense_key_2', 'additional_expense_key_3', 'additional_expense_key_4', 'is_kitchen_order',
    ];

    /**
     * Colunas que entram no total. Só ficam quando quem chama calcula o total por diferença, que já as carrega
     * (a tela React e a API). A loja virtual manda o total pronto do pedido e continua gravando as suas.
     */
    public const DE_VALOR = [
        'shipping_charges', 'exchange_rate', 'packing_charge', 'packing_charge_type', 'round_off_amount', 'rp_redeemed', 'rp_redeemed_amount',
        'additional_expense_value_1', 'additional_expense_value_2', 'additional_expense_value_3', 'additional_expense_value_4',
    ];

    /** Colunas do item que a edição zerava quando o pedido não as trazia. */
    private const DO_ITEM = ['sell_line_note', 'res_service_staff_id', 'secondary_unit_quantity'];

    /**
     * @param  array<string, mixed>  $colunas  o que seria gravado na venda
     * @param  list<string>  $recebidas  chaves que o pedido trouxe
     * @return array<string, mixed>
     */
    public static function daVenda(array $colunas, array $recebidas): array
    {
        $veio = array_flip($recebidas);
        foreach ([...self::MESMO_NOME, ...self::DE_VALOR] as $coluna) {
            if (! isset($veio[$coluna])) {
                unset($colunas[$coluna]);
            }
        }
        foreach (self::OUTRO_NOME as $coluna => $chaves) {
            if (array_intersect($chaves, $recebidas) === []) {
                unset($colunas[$coluna]);
            }
        }

        return $colunas;
    }

    /**
     * @param  array<string, mixed>  $colunas  o que seria gravado no item
     * @param  array<string, mixed>  $item  o item como veio no pedido
     * @return array<string, mixed>
     */
    public static function doItem(array $colunas, array $item): array
    {
        return array_diff_key($colunas, array_flip(array_filter(self::DO_ITEM, fn (string $c) => ! array_key_exists($c, $item))));
    }

    /** @return list<string> as colunas da venda que a tela React de edição não mostra nem manda. */
    public static function foraDaTelaReact(): array
    {
        $naTela = ['staff_note', 'commission_agent', 'shipping_details', 'customer_secondary_address', 'shipping_address',
            'shipping_status', 'is_recurring', 'shipping_charges'];

        return array_values(array_diff([...self::MESMO_NOME, ...self::DE_VALOR, 'selling_price_group_id', 'export_custom_fields_info'], $naTela));
    }
}
