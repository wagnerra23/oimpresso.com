<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Preparo comum dos casos de compra, ajuste e transferência pelas rotas que as telas usam.
 * Empresas fictícias 98 (própria) e 99 (vizinha), nunca 1 nem 4 (ADR 0358).
 */
final class SuprimentosFixture
{
    public const BIZ = 98;
    public const VIZINHA = 99;

    /** @param list<string> $permissoes @param list<int>|null $locais null = todos os locais */
    public static function entrar(object $test, array $permissoes, ?array $locais = null, array $empresaExtra = []): User
    {
        $user = User::factory()->create(['business_id' => self::BIZ, 'user_type' => 'user', 'allow_login' => 1]);
        $de = $locais === null ? ['access_all_locations'] : array_map(fn ($l) => 'location.'.$l, $locais);
        foreach (array_merge($permissoes, $de) as $p) {
            Permission::findOrCreate($p, 'web');
            $user->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $empresa = Business::findOrFail(self::BIZ);
        $empresa->date_format = 'd/m/Y';
        $empresa->time_format = 24;
        $empresa->accounting_method = 'fifo';
        $empresa->transaction_edit_days = 30;
        foreach ($empresaExtra as $campo => $valor) {
            $empresa->{$campo} = $valor;
        }
        $test->actingAs($user)->withSession([
            'user' => ['id' => $user->id, 'business_id' => self::BIZ],
            'business' => $empresa,
            'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
            'financial_year' => ['start' => '2026-01-01', 'end' => '2026-12-31'],
        ]);

        return $user;
    }

    public static function fornecedor(int $biz = self::BIZ): int
    {
        return (int) DB::table('contacts')->insertGetId([
            'business_id' => $biz, 'type' => 'supplier', 'name' => 'Fornecedor fictício', 'contact_id' => 'FSUP'.uniqid(),
            'contact_status' => 'active', 'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function local(int $biz = self::BIZ): int
    {
        return EstoqueFixture::locationId($biz, '-SUP-'.uniqid());
    }

    /** Linha como a tela de compra manda. */
    public static function item(EstoqueProduto $p, string $qtd, string $custo = '10', array $extra = []): array
    {
        return array_merge([
            'product_name' => 'Item', 'product_id' => $p->productId, 'variation_id' => $p->variationId(),
            'product_unit_id' => $p->unitId, 'quantity' => $qtd, 'pp_without_discount' => $custo, 'discount_percent' => '0',
            'item_tax' => '0', 'purchase_price' => $custo, 'purchase_price_inc_tax' => $custo, 'purchase_line_tax_id' => '',
        ], $extra);
    }

    /** Corpo do POST /purchases da tela React. */
    public static function compra(int $local, int $fornecedor, array $itens, string $total, array $extra = []): array
    {
        return array_merge([
            'ref_no' => 'SUP-'.uniqid(), 'status' => 'received', 'contact_id' => $fornecedor,
            'transaction_date' => now()->format('Y-m-d H:i'), 'location_id' => $local, 'discount_type' => 'fixed',
            'discount_amount' => '0', 'tax_id' => '', 'tax_amount' => '0', 'shipping_charges' => '0', 'additional_notes' => '',
            'exchange_rate' => '1', 'total_before_tax' => $total, 'final_total' => $total, 'purchases' => $itens,
        ], $extra);
    }

    public static function compraGravada(string $ref): ?object
    {
        return DB::table('transactions')->where('business_id', self::BIZ)->where('ref_no', $ref)->first();
    }

    /** Lança a compra pela rota e devolve a transação gravada. */
    public static function comprar(object $test, int $local, int $fornecedor, array $itens, string $total, array $extra = []): object
    {
        $corpo = self::compra($local, $fornecedor, $itens, $total, $extra);
        $test->post('/purchases', $corpo);
        $t = self::compraGravada($corpo['ref_no']);
        expect($t)->not->toBeNull('a compra não foi gravada: '.json_encode(session('status')));

        return $t;
    }

    /** Lote de compra gravado direto (fora do código testado); devolve o id da linha. */
    public static function lote(EstoqueProduto $p, int $local, float $qtd, float $custo = 10, array $linha = [], int $diasAtras = 1): int
    {
        $data = now()->subDays($diasAtras);
        $compra = DB::table('transactions')->insertGetId([
            'business_id' => $p->businessId, 'location_id' => $local, 'type' => 'purchase', 'status' => 'received',
            'payment_status' => 'paid', 'transaction_date' => $data, 'total_before_tax' => $qtd * $custo, 'final_total' => $qtd * $custo,
            'created_by' => EstoqueFixture::userId($p->businessId), 'essentials_duration' => 0, 'created_at' => $data, 'updated_at' => $data,
        ]);

        return (int) DB::table('purchase_lines')->insertGetId(array_merge([
            'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variationId(),
            'quantity' => $qtd, 'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
            'purchase_price' => $custo, 'purchase_price_inc_tax' => $custo, 'item_tax' => 0, 'created_at' => $data, 'updated_at' => $data,
        ], $linha));
    }

    /** Produto com saldo e lote de lastro no local. */
    public static function produtoComSaldo(int $local, float $qtd, float $custo = 10, int $biz = self::BIZ): EstoqueProduto
    {
        $p = EstoqueFixture::singleProduct($biz);
        self::lote($p, $local, $qtd, $custo);
        EstoqueFixture::setStock($p, 0, $local, $qtd);

        return $p;
    }

    public static function saldo(EstoqueProduto $p, int $local): float
    {
        return round(EstoqueFixture::currentStock($p, 0, $local), 4);
    }

    public static function ajuste(int $local, EstoqueProduto $p, string $qtd, array $extra = []): array
    {
        return array_merge([
            'location_id' => $local, 'ref_no' => '', 'transaction_date' => now()->format('Y-m-d H:i'), 'adjustment_type' => 'normal',
            'additional_notes' => '', 'total_amount_recovered' => '0', 'final_total' => '10',
            'products' => [['product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => $qtd, 'unit_price' => '10']],
        ], $extra);
    }

    public static function transferencia(int $origem, int $destino, EstoqueProduto $p, string $qtd, string $status = 'completed'): array
    {
        return [
            'transaction_date' => now()->format('Y-m-d H:i'), 'ref_no' => '', 'status' => $status, 'location_id' => $origem,
            'transfer_location_id' => $destino, 'additional_notes' => '', 'shipping_charges' => '0', 'final_total' => 10,
            'products' => [[
                'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'enable_stock' => 1, 'quantity' => $qtd,
                'base_unit_multiplier' => 1, 'product_unit_id' => $p->unitId, 'unit_price' => '10',
            ]],
        ];
    }
}
