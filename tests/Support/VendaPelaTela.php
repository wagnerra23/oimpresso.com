<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/** Vende e edita pelas rotas que a tela de venda usa, sempre a prazo, na empresa fictícia 98. */
final class VendaPelaTela
{
    public const PODE = ['purchase.view', 'purchase.create', 'purchase.update', 'sell.create', 'sell.update', 'sell.view', 'sell.delete', 'so.create', 'so.view_all', 'customer.update',
        'direct_sell.access', 'direct_sell.view', 'direct_sell.update', 'direct_sell.delete', 'quotation.update'];

    /** Nada sai para fora, e a empresa não vende sem saldo. */
    public static function preparar(object $t, array $pode = self::PODE): void
    {
        Http::fake();
        Queue::fake();
        self::semSaldo(false);
        $t->quem = SuprimentosFixture::entrar($t, $pode);
        $t->loja = SuprimentosFixture::local();
        $t->cliente = self::cliente('Ana Fictícia');
    }

    public static function semSaldo(bool $vende): void
    {
        DB::table('business')->where('id', SuprimentosFixture::BIZ)->update(['pos_settings' => json_encode(['allow_overselling' => $vende ? 1 : 0])]);
    }

    public static function cliente(string $nome, int $empresa = SuprimentosFixture::BIZ): int
    {
        return (int) DB::table('contacts')->insertGetId(['business_id' => $empresa, 'type' => 'customer', 'name' => $nome, 'mobile' => '48900000000', 'contact_id' => 'VPT-'.uniqid(),
            'created_by' => EstoqueFixture::userId($empresa), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Devolve o id, ou 0 se foi recusada. @param array<string, mixed> $item @param array<string, mixed> $venda */
    public static function vender(object $t, EstoqueProduto $p, float $qtd, array $item = [], array $venda = []): int
    {
        $antes = (int) DB::table('transactions')->max('id');
        $n = fn (float $v) => number_format($v, 4, ',', '');
        $total = $qtd * (float) ($item['base_unit_multiplier'] ?? 1) * 20;
        $t->post('/pos', $venda + ['location_id' => $t->loja, 'contact_id' => $t->cliente, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final', 'invoice_scheme_id' => null, 'invoice_no' => '',
            'pay_term_number' => '', 'pay_term_type' => 'days', 'tax_rate_id' => null,
            'products' => [$item + ['product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => $n($qtd), 'unit_price' => $n($total / $qtd), 'unit_price_inc_tax' => $n($total / $qtd), 'item_tax' => 0,
                'tax_id' => null, 'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'enable_stock' => 1, 'product_type' => 'single']],
            'payment' => [['amount' => 0, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']], 'is_credit_sale' => 1, 'discount_type' => 'fixed', 'discount_amount' => 0,
            'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00', 'is_direct_sale' => 1, 'is_recurring' => 0, 'commission_agent' => null, 'sale_note' => '', 'staff_note' => '', 'shipping_details' => '',
            'shipping_address' => '', 'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '', 'final_total' => $n($total)]);

        return (int) DB::table('transactions')->where('business_id', SuprimentosFixture::BIZ)->whereIn('type', ['sell', 'sales_order'])->where('id', '>', $antes)->value('id');
    }

    /** Salva pela tela Editar venda; 1 = salvou, 0 = recusou. */
    public static function editar(object $t, int $venda, float $qtd, ?string $situacao = null): int
    {
        $v = DB::table('transactions')->where('id', $venda)->first();
        $l = DB::table('transaction_sell_lines')->where('transaction_id', $venda)->first();
        $n = fn (float $x) => number_format($x, 4, ',', '');
        $t->put("/pos/{$venda}", ['transaction_date' => (string) $v->transaction_date, 'contact_id' => (int) $v->contact_id, 'location_id' => (int) $v->location_id, 'status' => $situacao ?? $v->status,
            'discount_type' => 'fixed', 'discount_amount' => $n(0), 'tax_rate_id' => null, 'shipping_charges' => $n(0), 'calcular_total_no_servidor' => 1,
            'products' => [['transaction_sell_lines_id' => (int) $l->id, 'product_id' => (int) $l->product_id, 'variation_id' => (int) $l->variation_id, 'quantity' => $n($qtd), 'unit_price' => $n(20),
                'unit_price_inc_tax' => $n(20), 'item_tax' => $n(0), 'tax_id' => null, 'line_discount_amount' => $n(0), 'line_discount_type' => 'fixed']]]);

        return (int) data_get(session('status'), 'success', 0);
    }

    /** O motivo que a tela mostrou. */
    public static function motivo(): string
    {
        return (string) data_get(session('status'), 'msg', '');
    }

    /** Para o teste dizer por que a venda não gravou. */
    public static function falhou(): string
    {
        return 'não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE).json_encode(session('errors')?->all(), JSON_UNESCAPED_UNICODE);
    }

    public static function quantidade(int $venda): float
    {
        return (float) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->sum('quantity');
    }

    /** Quanto já saiu de um lote por venda. */
    public static function saiuDoLote(int $lote): float
    {
        return (float) DB::table('purchase_lines')->where('id', $lote)->value('quantity_sold');
    }

    /** O que o lote diz que saiu e o que as ligações das vendas dizem: precisam bater. */
    public static function ligadoAoLote(int $lote): float
    {
        return (float) DB::table('transaction_sell_lines_purchase_lines')->where('purchase_line_id', $lote)->sum('quantity');
    }
}
