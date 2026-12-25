<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/** Venda pronta no banco, para os testes de relatório da loja: o que está em teste é a conta, não o caixa. */
final class VendaDaLoja
{
    /**
     * @param  list<array{0: int, 1: float, 2: float, 3?: float}>  $itens  [variação, peças, preço da peça, devolvidas]
     * @param  array<string, mixed>  $mais  colunas de `transactions`
     */
    public static function criar(int $biz, int $loja, string $quando, array $itens, int $cliente, array $mais = []): int
    {
        $total = array_sum(array_map(fn ($i) => $i[1] * $i[2], $itens));
        $id = (int) DB::table('transactions')->insertGetId($mais + ['business_id' => $biz, 'type' => 'sell', 'status' => 'final', 'location_id' => $loja, 'payment_status' => 'paid', 'contact_id' => $cliente,
            'transaction_date' => $quando, 'total_before_tax' => $total, 'final_total' => $total, 'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0, 'created_at' => $quando, 'updated_at' => $quando]);
        foreach ($itens as $i) {
            DB::table('transaction_sell_lines')->insert(['transaction_id' => $id, 'product_id' => DB::table('variations')->where('id', $i[0])->value('product_id'), 'variation_id' => $i[0], 'quantity' => $i[1],
                'quantity_returned' => $i[3] ?? 0, 'unit_price' => $i[2], 'unit_price_inc_tax' => $i[2], 'unit_price_before_discount' => $i[2], 'item_tax' => 0, 'children_type' => '', 'created_at' => $quando, 'updated_at' => $quando]);
        }

        return $id;
    }

    /** Entrada de compra recebida, para a peça ter data de chegada. Não mexe no saldo. */
    public static function entrada(int $biz, int $loja, string $quando, int $variacao, float $pecas, float $custo = 10.0, array $mais = []): int
    {
        $id = (int) DB::table('transactions')->insertGetId($mais + ['business_id' => $biz, 'type' => 'purchase', 'status' => 'received', 'location_id' => $loja, 'payment_status' => 'paid', 'transaction_date' => $quando,
            'total_before_tax' => $pecas * $custo, 'final_total' => $pecas * $custo, 'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0, 'created_at' => $quando, 'updated_at' => $quando]);
        DB::table('purchase_lines')->insert(['transaction_id' => $id, 'product_id' => DB::table('variations')->where('id', $variacao)->value('product_id'), 'variation_id' => $variacao, 'quantity' => $pecas,
            'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0, 'purchase_price' => $custo, 'purchase_price_inc_tax' => $custo, 'item_tax' => 0, 'created_at' => $quando, 'updated_at' => $quando]);

        return $id;
    }
}
