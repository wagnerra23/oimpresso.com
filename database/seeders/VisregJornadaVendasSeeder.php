<?php

namespace Database\Seeders;

use App\Transaction;
use App\TransactionPayment;
use App\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Fixture das tarefas T23 (cliente novo → venda) e T24 (troca/devolução) do e2e-gate.
 * Só tenant fictício 98 (ADR 0358); nomes com "UX98" para o teste de isolamento. Idempotente.
 * Chamado pelo VisregUsabilidadeTarefasSeeder.
 *
 * CONTA À MÃO da venda da T24 (valores fictícios): 5 polos × 80,00 + 1 boné × 40,00 = 440,00;
 * desconto de 10% = 44,00; total 396,00, pago em dinheiro. Estoque da polo: 20 − 5 = 15.
 */
class VisregJornadaVendasSeeder extends Seeder
{
    private const BIZ = VisregEmptyTenantSeeder::BIZ_EMPTY;

    private const USER = VisregEmptyTenantSeeder::USER_EMPTY;

    /** Vende e vê vendas, mas não cadastra cliente nem registra devolução (QA de permissão). */
    public const USER_SEM_PERMISSAO = 98011;

    public const VENDA = 'UX98-TROCA';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class . ': seeder de fixture NAO roda em producao (APP_ENV=production).');
        }

        $this->vendedorSemPermissao();
        $polo = $this->produtoComEstoque('UX98-POLO', 'Camisa Polo UX98', 80.00, 5);
        $bone = $this->produtoComEstoque('UX98-BONE', 'Boné UX98', 40.00, 1);
        $this->vendaDaTroca($polo, $bone);
    }

    private function vendedorSemPermissao(): void
    {
        if (! DB::table('users')->where('id', self::USER_SEM_PERMISSAO)->exists()) {
            DB::table('users')->insert([
                'id' => self::USER_SEM_PERMISSAO, 'user_type' => 'user', 'surname' => 'Sr.',
                'first_name' => 'Vicente', 'last_name' => 'Vendedor UX98', 'username' => 'ux98_vendedor',
                'email' => 'ux98-vendedor@example.test', 'password' => bcrypt(bin2hex(random_bytes(12))),
                'language' => 'pt', 'business_id' => self::BIZ, 'status' => 'active', 'allow_login' => 1,
            ]);
        }
        $papel = 'Vendedor UX98#' . self::BIZ;
        $roleId = DB::table('roles')->where('name', $papel)->where('guard_name', 'web')->value('id')
            ?: DB::table('roles')->insertGetId(['name' => $papel, 'guard_name' => 'web', 'business_id' => self::BIZ]);
        foreach (['sell.view', 'sell.create', 'direct_sell.access', 'direct_sell.view', 'customer.view', 'access_all_locations'] as $nome) {
            $permId = DB::table('permissions')->where('name', $nome)->where('guard_name', 'web')->value('id')
                ?: DB::table('permissions')->insertGetId(['name' => $nome, 'guard_name' => 'web']);
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permId, 'role_id' => $roleId]);
        }
        DB::table('model_has_roles')->insertOrIgnore([
            'role_id' => $roleId, 'model_type' => User::class, 'model_id' => self::USER_SEM_PERMISSAO,
        ]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Produto com 20 un de estoque inicial, das quais $vendidas saíram na venda da T24: a baixa fica
     * ligada ao lote (purchase_line), para a devolução voltar pelo caminho real.
     *
     * @return array{produto:int, variacao:int, lote:int, preco:float, vendidas:int}
     */
    private function produtoComEstoque(string $sku, string $nome, float $preco, int $vendidas): array
    {
        $produtoId = DB::table('products')->where('business_id', self::BIZ)->where('sku', $sku)->value('id');
        if ($produtoId) {
            return [
                'produto' => (int) $produtoId,
                'variacao' => (int) DB::table('variations')->where('product_id', $produtoId)->value('id'),
                'lote' => (int) DB::table('purchase_lines')->where('product_id', $produtoId)->orderBy('id')->value('id'),
                'preco' => $preco, 'vendidas' => $vendidas,
            ];
        }
        $custo = round($preco / 2, 2);
        $produtoId = (int) DB::table('products')->insertGetId([
            'name' => $nome, 'business_id' => self::BIZ, 'type' => 'single',
            'unit_id' => DB::table('units')->where('business_id', self::BIZ)->value('id'),
            'sku' => $sku, 'barcode_type' => 'C128', 'enable_stock' => 1, 'not_for_selling' => 0,
            'is_inactive' => 0, 'tax_type' => 'exclusive', 'created_by' => self::USER,
        ]);
        $pvId = DB::table('product_variations')->insertGetId(['product_id' => $produtoId, 'name' => 'DUMMY', 'is_dummy' => 1]);
        $variacaoId = (int) DB::table('variations')->insertGetId([
            'name' => 'DUMMY', 'product_id' => $produtoId, 'product_variation_id' => $pvId, 'sub_sku' => $sku,
            'default_purchase_price' => $custo, 'dpp_inc_tax' => $custo, 'profit_percent' => 100,
            'default_sell_price' => $preco, 'sell_price_inc_tax' => $preco,
        ]);
        DB::table('product_locations')->insert(['product_id' => $produtoId, 'location_id' => self::BIZ]);
        $entradaId = DB::table('transactions')->insertGetId([
            'business_id' => self::BIZ, 'location_id' => self::BIZ, 'type' => 'opening_stock', 'status' => 'received',
            'payment_status' => 'paid', 'opening_stock_product_id' => $produtoId, 'transaction_date' => now()->subMonth(),
            'total_before_tax' => 20 * $custo, 'final_total' => 20 * $custo, 'created_by' => self::USER,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $loteId = (int) DB::table('purchase_lines')->insertGetId([
            'transaction_id' => $entradaId, 'product_id' => $produtoId, 'variation_id' => $variacaoId,
            'quantity' => 20, 'pp_without_discount' => $custo, 'purchase_price' => $custo,
            'purchase_price_inc_tax' => $custo, 'item_tax' => 0, 'quantity_sold' => $vendidas,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('variation_location_details')->insert([
            'product_id' => $produtoId, 'product_variation_id' => $pvId, 'variation_id' => $variacaoId,
            'location_id' => self::BIZ, 'qty_available' => 20 - $vendidas,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['produto' => $produtoId, 'variacao' => $variacaoId, 'lote' => $loteId, 'preco' => $preco, 'vendidas' => $vendidas];
    }

    /** @param  array{produto:int, variacao:int, lote:int, preco:float, vendidas:int}  ...$itens */
    private function vendaDaTroca(array ...$itens): void
    {
        if (DB::table('transactions')->where('business_id', self::BIZ)->where('invoice_no', self::VENDA)->exists()) {
            return;
        }
        $clienteId = DB::table('contacts')->where('business_id', self::BIZ)->where('contact_id', 'UX-CO0021')->value('id')
            ?: DB::table('contacts')->insertGetId([
                'business_id' => self::BIZ, 'type' => 'customer', 'name' => 'Cliente da Troca UX98',
                'contact_id' => 'UX-CO0021', 'mobile' => '', 'created_by' => self::USER,
                'is_default' => 0, 'is_customer' => 1,
            ]);
        $antes = array_sum(array_map(fn (array $i) => $i['preco'] * $i['vendidas'], $itens));
        $total = round($antes * 0.9, 2);
        // Sempre hoje: a lista abre em "Hoje", e 5 minutos atrás, logo depois da meia-noite, já é ontem.
        $quando = max(now()->subMinutes(5), now()->startOfDay())->toDateTimeString();
        // Pelo Model: os observers do Financeiro reagem como numa venda de verdade.
        $venda = Transaction::create([
            'business_id' => self::BIZ, 'location_id' => self::BIZ, 'type' => 'sell', 'status' => 'final',
            'payment_status' => 'due', 'contact_id' => $clienteId, 'invoice_no' => self::VENDA,
            'transaction_date' => $quando, 'total_before_tax' => $antes,
            'discount_type' => 'percentage', 'discount_amount' => 10, 'tax_amount' => 0, 'final_total' => $total,
            'is_direct_sale' => 1, 'exchange_rate' => 1, 'created_by' => self::USER,
        ]);
        foreach ($itens as $i) {
            $linhaId = DB::table('transaction_sell_lines')->insertGetId([
                'transaction_id' => $venda->id, 'product_id' => $i['produto'], 'variation_id' => $i['variacao'],
                'quantity' => $i['vendidas'], 'unit_price_before_discount' => $i['preco'], 'unit_price' => $i['preco'],
                'unit_price_inc_tax' => $i['preco'], 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('transaction_sell_lines_purchase_lines')->insert([
                'sell_line_id' => $linhaId, 'purchase_line_id' => $i['lote'], 'quantity' => $i['vendidas'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        TransactionPayment::create([
            'transaction_id' => $venda->id, 'business_id' => self::BIZ, 'amount' => $total, 'method' => 'cash',
            'paid_on' => $quando, 'created_by' => self::USER, 'payment_for' => $clienteId,
            'payment_ref_no' => 'UX98-PG-TROCA',
        ]);
        $venda->payment_status = 'paid';
        $venda->save();
    }
}
