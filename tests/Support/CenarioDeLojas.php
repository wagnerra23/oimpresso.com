<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Peças comuns dos testes de rede de lojas (UC-VLOJ-20 a 39): sessão, vendedora de uma loja só, grade com
 * lote de compra e os pedidos que as telas de venda, compra e transferência mandam. Só dado fictício.
 */
final class CenarioDeLojas
{
    /** Entra como a pessoa, com a sessão que o login monta para uma empresa brasileira. */
    public static function entrar(object $t, User $user): void
    {
        $business = Business::findOrFail($user->business_id);
        $business->date_format = 'd/m/Y';
        $business->time_format = 24;
        $t->flushHeaders();
        $t->actingAs($user);
        session([
            'user' => ['id' => (int) $user->id, 'business_id' => (int) $user->business_id], 'business' => $business,
            'currency' => ['id' => (int) $business->currency_id, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
        ]);
    }

    /**
     * Usuário que só trabalha nas `$lojas` (a permissão `location.X` é direta no usuário, como a tela de Usuários grava).
     *
     * @param  list<int>  $lojas
     */
    public static function daLoja(User $user, array $lojas): User
    {
        foreach ($lojas as $loja) {
            Permission::findOrCreate('location.'.$loja, 'web');
            $user->givePermissionTo('location.'.$loja);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return User::findOrFail($user->id);
    }

    public static function contato(int $biz, int $criador, string $tipo): int
    {
        return (int) DB::table('contacts')->insertGetId([
            'business_id' => $biz, 'type' => $tipo, 'name' => 'Pessoa Teste '.$tipo, 'mobile' => '48900000000', 'contact_id' => 'VLOJ-'.uniqid(),
            'created_by' => $criador, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Saldo e lote de compra recebida (sem o lote a venda não acha de onde sair). Custo 10,00. */
    public static function abastecer(EstoqueProduto $p, int $indice, int $loja, float $qtd): int
    {
        EstoqueFixture::setStock($p, $indice, $loja, $qtd);
        $compra = (int) DB::table('transactions')->insertGetId([
            'business_id' => $p->businessId, 'location_id' => $loja, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'paid',
            'transaction_date' => now()->subDay(), 'final_total' => $qtd * 10, 'total_before_tax' => $qtd * 10, 'ref_no' => 'VLOJ-'.uniqid(),
            'created_by' => EstoqueFixture::userId($p->businessId), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return (int) DB::table('purchase_lines')->insertGetId([
            'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variations[$indice]['variation_id'],
            'quantity' => $qtd, 'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0, 'purchase_price' => 10,
            'purchase_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Pedido de venda que a tela Sells/Create manda: `$qtd` peças a 20,00. */
    public static function venda(EstoqueProduto $p, int $indice, int $loja, int $cliente, float $qtd = 1, array $extra = []): array
    {
        return array_merge([
            'location_id' => $loja, 'contact_id' => $cliente, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final',
            'invoice_scheme_id' => null, 'invoice_no' => '', 'pay_term_number' => '', 'pay_term_type' => 'days', 'tax_rate_id' => null,
            'products' => [[
                'product_id' => $p->productId, 'variation_id' => $p->variations[$indice]['variation_id'], 'name' => 'Peça', 'quantity' => $qtd,
                'unit_price' => 20, 'discount' => 0, 'discount_type' => 'fixed', 'unit_price_inc_tax' => 20, 'item_tax' => 0, 'tax_id' => null,
                'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'imei_number' => '', 'enable_stock' => 1, 'product_type' => 'single',
            ]],
            'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => 0,
            'payment' => [['method' => 'cash', 'amount' => $qtd * 20, 'paid_on' => '', 'account_id' => null, 'note' => '']],
            'is_direct_sale' => 1, 'is_recurring' => 0, 'is_save_and_print' => 0, 'commission_agent' => null, 'sale_note' => '', 'staff_note' => '',
            'shipping_details' => '', 'shipping_address' => '', 'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '',
            'final_total' => $qtd * 20,
        ], $extra);
    }

    /** Pedido de compra recebida pela tela Purchase/Create: `$qtd` peças a 10,00. */
    public static function compra(EstoqueProduto $p, int $indice, int $loja, int $fornecedor, float $qtd = 1, array $extra = []): array
    {
        $total = (string) ($qtd * 10);

        return array_merge([
            'ref_no' => 'VLOJ-'.uniqid(), 'status' => 'received', 'contact_id' => $fornecedor, 'transaction_date' => now()->format('Y-m-d H:i'),
            'location_id' => $loja, 'discount_type' => 'fixed', 'discount_amount' => '0', 'tax_id' => '', 'tax_amount' => '0',
            'shipping_charges' => '0', 'additional_notes' => '', 'exchange_rate' => '1', 'total_before_tax' => $total, 'final_total' => $total,
            'purchases' => [[
                'product_id' => $p->productId, 'variation_id' => $p->variations[$indice]['variation_id'], 'quantity' => (string) $qtd,
                'pp_without_discount' => '10', 'discount_percent' => '0', 'item_tax' => '0', 'tax_id' => '', 'purchase_price' => '10',
                'purchase_price_inc_tax' => '10', 'purchase_line_tax_id' => '',
            ]],
        ], $extra);
    }

    /** Pedido de transferência da tela StockTransfer/Create. `$itens`: índice da variação => quantidade. */
    public static function transferencia(EstoqueProduto $p, array $itens, int $origem, int $destino, string $status, array $extra = []): array
    {
        $linhas = [];
        foreach ($itens as $indice => $qtd) {
            $linhas[] = [
                'product_id' => $p->productId, 'variation_id' => $p->variations[$indice]['variation_id'], 'enable_stock' => 1,
                'quantity' => (string) $qtd, 'base_unit_multiplier' => 1, 'product_unit_id' => $p->unitId, 'unit_price' => '10',
            ];
        }

        return array_merge([
            'transaction_date' => now()->format('Y-m-d H:i'), 'ref_no' => '', 'status' => $status, 'location_id' => $origem,
            'transfer_location_id' => $destino, 'additional_notes' => '', 'shipping_charges' => '0', 'final_total' => array_sum($itens) * 10,
            'products' => $linhas,
        ], $extra);
    }
}
