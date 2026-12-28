<?php

declare(strict_types=1);

namespace Tests\Support;

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/**
 * Registros com todas as colunas preenchidas, inclusive as que a tela não mostra e as que outro módulo grava. Nascem por
 * INSERT, fora do código testado. Empresa fictícia 98 (ADR 0358); quem edita é o administrador, que vê todos os campos.
 */
trait RegistroCheio
{
    public int $biz;

    public int $local;

    public int $outroLocal;

    public User $eu;

    public function prepararEmpresa(): void
    {
        if (! EstoqueFixture::schemaReady()) {
            $this->markTestSkipped('Precisa do MySQL.');
        }
        [Mail::fake(), Http::fake(), Notification::fake(), Queue::fake()];
        $this->biz = (int) $this->seededTenant()->id;
        expect($this->biz)->toBe(98);
        $papel = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Admin#98', 'business_id' => 98, 'guard_name' => 'web']);
        $this->eu = User::factory()->create(['business_id' => 98]);
        $this->eu->assignRole($papel);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $rotulos = array_fill_keys(['contact', 'product', 'location', 'sell', 'purchase', 'shipping', 'user', 'types_of_service', 'payments', 'purchase_shipping'], array_fill_keys(array_map(fn ($n) => "custom_field_{$n}", range(1, 10)), 'Campo'));
        DB::table('business')->where('id', 98)->update(['custom_labels' => json_encode($rotulos), 'date_format' => 'd/m/Y', 'time_format' => 24, 'transaction_edit_days' => 30, 'enable_lot_number' => 1, 'enable_product_expiry' => 1, 'enable_racks' => 1, 'enable_row' => 1, 'enable_position' => 1, 'enable_sub_units' => 1,
            'enabled_modules' => json_encode(['purchases', 'add_sale', 'pos_sale', 'stock_transfers', 'stock_adjustment', 'expenses', 'account',
                'tables', 'service_staff', 'kitchen', 'types_of_service', 'modifiers', 'subscription', 'booking'])]);
        DB::table('currencies')->where('id', DB::table('business')->where('id', 98)->value('currency_id'))->update(['thousand_separator' => '.', 'decimal_separator' => ',']);
        $this->local = EstoqueFixture::locationId(98, '-SSM');
        $this->outroLocal = EstoqueFixture::locationId(98, '-SSM2');
        // Toda loja de verdade tem as formas de pagamento ligadas; sem isto a lista de formas abre vazia.
        $formas = array_fill_keys(['cash', 'card', 'cheque', 'bank_transfer', 'other', 'custom_pay_1', 'custom_pay_2', 'custom_pay_3'], ['is_enabled' => '1', 'account' => null]);
        DB::table('business_locations')->whereIn('id', [$this->local, $this->outroLocal])->update(['default_payment_accounts' => json_encode($formas)]);
        $this->actingAs($this->eu);
    }

    /**
     * Uma linha com valor em toda coluna que dá para inventar pelo tipo. Ligação com outra tabela (`*_id`), lista fechada
     * e JSON ficam vazios quando não vêm em $colunas: valor inventado ali seria dado que o sistema nunca grava.
     */
    public function cheia(string $tabela, array $colunas = []): int
    {
        $linha = [];
        foreach (DB::select('select column_name n, data_type t, column_type ct, character_maximum_length m, extra e, is_nullable nu from information_schema.columns where table_schema = database() and table_name = ?', [$tabela]) as $c) {
            if (str_contains($c->e, 'auto_increment') || str_contains($c->e, 'GENERATED') || in_array($c->n, ['created_at', 'updated_at', 'deleted_at', 'business_id'], true)) {
                continue;
            }
            $v = match (true) {
                $c->n === 'created_by' => $this->eu->id,
                str_ends_with($c->n, '_id') || in_array($c->t, ['json', 'enum', 'set', 'longtext'], true) => null,
                $c->ct === 'tinyint(1)' => 1,
                str_contains($c->t, 'int') => 7,
                in_array($c->t, ['decimal', 'double', 'float'], true) => 1.25,
                $c->t === 'date' => '2026-11-15',
                in_array($c->t, ['datetime', 'timestamp'], true) => '2026-11-15 10:30:00',
                in_array($c->t, ['varchar', 'char', 'text', 'mediumtext'], true) => mb_substr("SSM {$c->n}", 0, (int) min($c->m ?? 191, 191)),
                default => null,
            };
            if ($v !== null) {
                $linha[$c->n] = $v;
            }
        }

        return $this->nova($tabela, $colunas + $linha, DB::getSchemaBuilder()->hasColumn($tabela, 'business_id'));
    }

    /** Completa um registro que nasceu pelo sistema com o que só outra tela ou outro módulo grava. */
    public function encher(string $tabela, int $id, array $valores): void
    {
        expect(DB::table($tabela)->where('id', $id)->update($valores))->toBe(1);
    }

    /** @param  array<string, mixed>  $colunas */
    public function nova(string $tabela, array $colunas, bool $daEmpresa = true): int
    {
        $linha = $colunas + ($daEmpresa ? ['business_id' => 98] : []) + ['created_at' => '2026-12-01 09:41:27', 'updated_at' => '2026-12-01 09:41:27'];
        // Lançamento e pagamento nascem pelo modelo: é ele que cria o título no Financeiro, como no sistema.
        $modelo = ['transactions' => \App\Transaction::class, 'transaction_payments' => \App\TransactionPayment::class][$tabela] ?? null;

        return $modelo === null ? (int) DB::table($tabela)->insertGetId($linha) : (int) $modelo::unguarded(fn () => $modelo::query()->create($linha))->getKey();
    }

    public function contato(string $tipo = 'customer'): int
    {
        return $this->nova('contacts', ['type' => $tipo, 'name' => 'Contato SSM', 'supplier_business_name' => 'SSM Ltda', 'contact_id' => 'SSM-'.uniqid(), 'mobile' => '48900000000', 'created_by' => $this->eu->id]);
    }

    /** Conta (caixa ou banco) com nome próprio. */
    public function conta(string $nome = 'Conta SSM'): int
    {
        return $this->nova('accounts', ['name' => $nome, 'account_number' => '998', 'created_by' => $this->eu->id]);
    }

    /** @return array{id: int, item: int, p: EstoqueProduto} venda de 3 a 22,00 com frete, desconto e imposto, e com tudo o que a tela não mostra */
    public function venda(array $colunas = [], array $doItem = []): array
    {
        $p = EstoqueFixture::singleProduct(98);
        EstoqueFixture::setStock($p, 0, $this->local, 7);
        $lote = $this->lote($p, $this->local, 10, 3);
        $imposto = $this->nova('tax_rates', ['name' => 'Imposto SSM', 'amount' => 10, 'is_tax_group' => 0, 'for_tax_group' => 0, 'created_by' => $this->eu->id]);
        $venda = $this->nova('transactions', array_merge([
            'location_id' => $this->local, 'created_by' => $this->eu->id, 'essentials_duration' => 0, 'contact_id' => $this->contato(), 'type' => 'sell', 'status' => 'final', 'is_direct_sale' => 1,
            'payment_status' => 'due', 'invoice_no' => 'SSM-'.substr(uniqid(), -8), 'invoice_token' => 'ssm'.uniqid(), 'transaction_date' => now()->subDay()->setTime(9, 41, 27),
            // Item 3 × 22,00 = 66,00; menos 5,00 = 61,00; imposto de 10% = 6,10; frete 9,90; embalagem 5,00; montagem 12,50; acerto 0,01: 94,51.
            'discount_type' => 'fixed', 'discount_amount' => 5, 'tax_id' => $imposto, 'tax_amount' => 6.1, 'shipping_charges' => 9.9, 'total_before_tax' => 66, 'final_total' => 94.51, 'additional_notes' => "observação\nem duas linhas", 'staff_note' => 'nota da equipe',
            'custom_field_1' => 'campo um', 'custom_field_4' => 'campo quatro', 'shipping_details' => 'moto', 'shipping_address' => 'Rua das Flores, 10', 'shipping_status' => 'packed', 'delivered_to' => 'Portaria',
            'delivery_person' => $this->eu->id, 'shipping_custom_field_1' => 'placa', 'shipping_custom_field_5' => 'volume 2', 'order_addresses' => json_encode(['shipping_address' => ['shipping_name' => 'SSM']]),
            'types_of_service_id' => $this->nova('types_of_services', ['name' => 'Entrega SSM']), 'packing_charge' => 5, 'packing_charge_type' => 'fixed', 'service_custom_field_1' => 'serviço um',
            'round_off_amount' => 0.01, 'res_table_id' => $this->nova('res_tables', ['location_id' => $this->local, 'name' => 'Mesa SSM', 'created_by' => $this->eu->id]), 'res_waiter_id' => $this->eu->id, 'is_kitchen_order' => 1, 'prefer_payment_method' => 'pix_x',
            'is_export' => 1, 'export_custom_fields_info' => json_encode(['export_custom_field_1' => 'fatura']), 'exchange_rate' => 1, 'additional_expense_key_1' => 'Montagem', 'additional_expense_value_1' => 12.5,
            'commission_agent' => $this->eu->id, 'pay_term_number' => 30, 'pay_term_type' => 'days', 'source' => 'balcao', 'delivery_date' => now()->addDays(3)->setTime(14, 30),
        ], $colunas));
        $item = $this->nova('transaction_sell_lines', $doItem + ['transaction_id' => $venda, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 3, 'quantity_returned' => 0,
            'unit_price_before_discount' => 21, 'unit_price' => 20, 'unit_price_inc_tax' => 22, 'item_tax' => 2, 'tax_id' => $imposto, 'line_discount_type' => 'fixed', 'line_discount_amount' => 1,
            'sell_line_note' => 'gravar o nome', 'res_service_staff_id' => $this->eu->id, 'secondary_unit_quantity' => 1.5], false);
        $this->nova('transaction_sell_lines_purchase_lines', ['sell_line_id' => $item, 'purchase_line_id' => $lote, 'quantity' => 3, 'qty_returned' => 0], false);
        DB::table('sell_line_warranties')->insert(['sell_line_id' => $item, 'warranty_id' => $this->nova('warranties', ['name' => 'Garantia SSM', 'duration' => 3, 'duration_type' => 'months'])]);

        return ['id' => $venda, 'item' => $item, 'p' => $p];
    }

    public function lote(EstoqueProduto $p, int $local, float $qtd, float $vendido = 0): int
    {
        $compra = $this->nova('transactions', ['location_id' => $local, 'created_by' => $this->eu->id, 'essentials_duration' => 0, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'paid',
            'transaction_date' => now()->subDays(3), 'total_before_tax' => 0, 'final_total' => 0]);

        return $this->nova('purchase_lines', ['transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => $qtd, 'quantity_sold' => $vendido,
            'quantity_adjusted' => 0, 'quantity_returned' => 0, 'pp_without_discount' => 10, 'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0], false);
    }

    /** @return array{id: int, p: EstoqueProduto} compra recebida de 120 a 2,00 mais imposto, com lote, validade e campos próprios */
    public function compra(array $colunas = [], array $doItem = []): array
    {
        $p = EstoqueFixture::singleProduct(98);
        $compra = $this->nova('transactions', $colunas + ['location_id' => $this->local, 'created_by' => $this->eu->id, 'essentials_duration' => 0, 'contact_id' => $this->contato('supplier'), 'type' => 'purchase', 'status' => 'received',
            'payment_status' => 'due', 'ref_no' => 'SSM-'.uniqid(), 'transaction_date' => now()->subDays(2)->setTime(9, 41, 27), 'exchange_rate' => 1, 'discount_type' => 'fixed', 'discount_amount' => 10,
            'tax_amount' => 0, 'shipping_charges' => 7, 'shipping_details' => 'Retira', 'additional_notes' => "Nota\nda compra", 'additional_expense_key_1' => 'Carga', 'additional_expense_value_1' => 3,
            'total_before_tax' => 252, 'final_total' => 252, 'custom_field_1' => 'C1', 'custom_field_4' => 'C4', 'shipping_custom_field_1' => 'E1', 'shipping_custom_field_5' => 'E5', 'pay_term_number' => 30, 'pay_term_type' => 'days']);
        $this->nova('purchase_lines', $doItem + ['transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 120, 'pp_without_discount' => 2, 'purchase_price' => 2,
            'purchase_price_inc_tax' => 2.1, 'item_tax' => 0.1, 'lot_number' => 'L-77', 'mfg_date' => '2026-11-02', 'exp_date' => '2027-05-03', 'secondary_unit_quantity' => 4], false);
        EstoqueFixture::setStock($p, 0, $this->local, 120);
        DB::table('variations')->where('id', $p->variationId())->update(['default_purchase_price' => 2, 'dpp_inc_tax' => 2.1]);
        // O produto também com o que a compra não toca: loja, prateleira, textos, medidas.
        DB::table('product_locations')->insert(['product_id' => $p->productId, 'location_id' => $this->local]);
        foreach (DB::table('business_locations')->where('business_id', 98)->pluck('id') as $loja) {
            $this->nova('product_racks', ['location_id' => $loja, 'product_id' => $p->productId, 'rack' => 'A1', 'row' => '2', 'position' => '3']);
        }
        $this->encher('products', $p->productId, ['ncm' => '39269090', 'cest' => '1000100', 'origem_mercadoria' => '0', 'peso_liquido' => 1.25, 'altura_cm' => 10.5, 'largura_cm' => 20.25, 'comprimento_cm' => 30.75, 'weight' => '1,75', 'product_description' => '<p>Placa</p>', 'product_custom_field1' => 'um', 'product_custom_field4' => 'quatro', 'alert_quantity' => 3.5,
            'brand_id' => $this->cheia('brands'), 'category_id' => $this->cheia('categories', ['category_type' => 'product', 'parent_id' => 0]), 'warranty_id' => $this->cheia('warranties', ['duration_type' => 'months']),
            'expiry_period' => 6.5, 'expiry_period_type' => 'months', 'enable_sr_no' => 1, 'preparation_time_in_minutes' => 45]);

        return ['id' => $compra, 'p' => $p];
    }

    /** Recebimento feito pela rota, como na tela, e depois com cada coluna que alguma forma usa. */
    public function pagamento(int $transacao, string $valor, string $forma): int
    {
        $this->post('/payments', ['transaction_id' => $transacao, 'amount' => $valor, 'method' => $forma, 'paid_on' => now()->subDay()->setTime(16, 20)->format('d/m/Y H:i')]);
        $id = (int) DB::table('transaction_payments')->where('transaction_id', $transacao)->value('id');
        expect($id)->toBeGreaterThan(0, 'o pagamento não foi gravado: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));
        DB::table('transaction_payments')->where('id', $id)->update(['note' => 'Recebido no balcão', 'transaction_no' => 'NSU-77', 'card_transaction_number' => '000123', 'card_holder_name' => 'TITULAR SSM',
            'card_type' => 'credit', 'card_month' => '05', 'card_year' => '2030', 'cheque_number' => 'CH-9', 'bank_account_number' => '0001-9', 'gateway' => 'ssm', 'payment_ref_no' => 'SSM/'.uniqid()]);

        return $id;
    }

    /** Transferência a caminho, com 5 peças entre as duas lojas. */
    public function transferencia(): int
    {
        $p = EstoqueFixture::singleProduct(98);
        EstoqueFixture::setStock($p, 0, $this->local, 20);
        $this->lote($p, $this->local, 20);
        $base = ['created_by' => $this->eu->id, 'essentials_duration' => 0, 'payment_status' => 'paid', 'ref_no' => 'SSM-T-'.uniqid(), 'transaction_date' => now()->subDay()->setTime(9, 41, 27),
            'shipping_charges' => 4.5, 'additional_notes' => 'Levar com cuidado', 'total_before_tax' => 54.5, 'final_total' => 54.5];
        $saida = $this->nova('transactions', $base + ['type' => 'sell_transfer', 'status' => 'in_transit', 'location_id' => $this->local]);
        $entrada = $this->nova('transactions', $base + ['type' => 'purchase_transfer', 'status' => 'in_transit', 'location_id' => $this->outroLocal, 'transfer_parent_id' => $saida]);
        $linha = ['product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 5];
        $this->nova('transaction_sell_lines', $linha + ['transaction_id' => $saida, 'unit_price_before_discount' => 10, 'unit_price' => 10, 'unit_price_inc_tax' => 10, 'item_tax' => 0], false);
        $this->nova('purchase_lines', $linha + ['transaction_id' => $entrada, 'pp_without_discount' => 10, 'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0], false);

        return $saida;
    }

    /** Despesa com categoria, subcategoria, pessoa, contato e repetição. */
    public function despesa(): int
    {
        $categoria = $this->nova('expense_categories', ['name' => 'SSM Aluguel', 'code' => 'A']);

        return $this->nova('transactions', ['location_id' => $this->local, 'created_by' => $this->eu->id, 'essentials_duration' => 0, 'type' => 'expense', 'status' => 'final', 'payment_status' => 'due', 'ref_no' => 'SSM-D-'.uniqid(),
            'transaction_date' => now()->subDay()->setTime(9, 41), 'expense_category_id' => $categoria, 'expense_sub_category_id' => $this->nova('expense_categories', ['name' => 'SSM Sala', 'code' => 'S', 'parent_id' => $categoria]),
            'expense_for' => $this->eu->id, 'contact_id' => $this->contato('supplier'), 'additional_notes' => 'Aluguel de dezembro', 'total_before_tax' => 100.55, 'final_total' => 100.55, 'tax_amount' => 0,
            'is_recurring' => 1, 'recur_interval' => 1, 'recur_interval_type' => 'months', 'recur_repetitions' => 12, 'subscription_repeat_on' => '15', 'competence_date' => '2026-12-01', 'due_date' => '2027-01-10']);
    }
}
