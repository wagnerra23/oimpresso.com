<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;

/** Só no ramo das fotos: duas lojas fictícias com dois meses de compra, venda, despesa, pagamento e caixa. Não vai ao main. */
class PreviaRelatoriosSeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(7);
        $biz = 1;
        $ag = ['created_at' => now(), 'updated_at' => now()];
        DB::table('currencies')->where('code', 'BRL')->update(['thousand_separator' => '.', 'decimal_separator' => ',']);
        DB::table('business')->where('id', $biz)->update(['name' => 'Gráfica Fictícia', 'currency_id' => DB::table('currencies')->where('code', 'BRL')->value('id'), 'date_format' => 'd/m/Y', 'time_format' => '24', 'custom_labels' => json_encode(['product' => ['custom_field_1' => 'Prateleira']])]);
        $lojas = [(int) DB::table('business_locations')->where('business_id', $biz)->orderBy('id')->value('id'), EstoqueFixture::locationId($biz, '-B')];
        DB::table('business_locations')->where('id', $lojas[0])->update(['name' => 'Loja Centro']);
        DB::table('business_locations')->where('id', $lojas[1])->update(['name' => 'Loja Praia']);
        $imp = [];
        foreach ([['ICMS 12%', 12], ['ISS 3%', 3]] as [$n, $a]) {
            $imp[] = [DB::table('tax_rates')->insertGetId(['business_id' => $biz, 'name' => $n, 'amount' => $a, 'is_tax_group' => 0, 'created_by' => 1] + $ag), $a];
        }
        $cat = fn (string $n, int $pai = 0) => DB::table('categories')->insertGetId(['business_id' => $biz, 'name' => $n, 'parent_id' => $pai, 'category_type' => 'product', 'created_by' => 1] + $ag);
        $impressos = $cat('Impressos'); $adesivos = $cat('Adesivos', $impressos); $brindes = $cat('Brindes');
        $marcas = array_map(fn ($n) => DB::table('brands')->insertGetId(['business_id' => $biz, 'name' => $n, 'created_by' => 1] + $ag), ['Papel Exemplo', 'Acrílico Modelo']);
        DB::table('business')->where('id', $biz)->update(['pos_settings' => json_encode(['cmmsn_calculation_type' => 'payment_received', 'cash_denominations' => '100,50,20,10,5,2,1,0.5,0.25,0.1,0.05'])]);
        $gente = array_map(fn ($n) => DB::table('users')->insertGetId(['surname' => '', 'first_name' => $n[0], 'last_name' => $n[1], 'username' => 'previa_'.mb_strtolower($n[0]), 'password' => bcrypt(bin2hex(random_bytes(8))), 'business_id' => $biz, 'is_cmmsn_agnt' => 0, 'cmmsn_percent' => 5] + $ag), [['Bruna', 'Exemplo'], ['Caio', 'Modelo']]);

        $produtos = [];
        $fixtures = [];
        foreach ([['Cartão de visita 300 g, 4x4 cores, verniz total frente (milheiro)', 'CV-300', 62.5, 129.9, 40, $impressos, 0], ['Adesivo vinil brilho 10x10', 'AD-VB10', 0.42, 1.2, 3500, $impressos, $adesivos],
            ['Banner lona 440 g', 'BN-440', 28, 75, 18, $impressos, 0], ['Caneca branca 325 ml', 'CN-325', 11.9, 34.9, 0, $brindes, 0], ['Panfleto A5 couchê 115 g', 'PF-A5', 0.09, 0.22, 25000, $impressos, 0],
            ['Chaveiro acrílico', 'CH-ACR', 1.8, 6.5, 320, $brindes, 0], ['Bloco de pedido 50x2', 'BL-502', 7.4, 18.9, -3, $impressos, 0], ['Placa PVC 2 mm', 'PL-PVC2', 34, 98, 12, $impressos, 0]] as [$nome, $sku, $custo, $preco, $qtd, $c, $sub]) {
            $p = EstoqueFixture::singleProduct($biz);
            $v = $p->variations[0]['variation_id'];
            DB::table('products')->where('id', $p->productId)->update(['name' => $nome, 'sku' => $sku, 'category_id' => $c, 'sub_category_id' => $sub ?: null, 'brand_id' => $sku === 'CN-325' ? null : $marcas[(int) in_array($sku, ['CH-ACR', 'PL-PVC2'], true)], 'product_custom_field1' => 'Prateleira '.mt_rand(1, 9)]);
            DB::table('variations')->where('id', $v)->update(['sub_sku' => $sku, 'default_purchase_price' => $custo, 'dpp_inc_tax' => $custo, 'default_sell_price' => $preco, 'sell_price_inc_tax' => $preco]);
            foreach ($lojas as $i => $l) {
                DB::table('product_locations')->insert(['product_id' => $p->productId, 'location_id' => $l]);
            }
            $fixtures[] = $p;
            $produtos[] = [$p->productId, $v, $custo, $preco, max(1, (int) min(20, abs($qtd) / 2))];
        }
        DB::table('units')->where('short_name', 'EST-UN')->update(['actual_name' => 'Unidade', 'short_name' => 'un']);
        $contato = fn (string $t, string $n) => DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => $t, 'name' => $n, 'mobile' => '0', 'created_by' => 1] + $ag);
        $clientes = array_map(fn ($n) => $contato('customer', $n), ['Padaria Modelo', 'Escola Aurora Fictícia', 'Mercado Bom Exemplo', 'Clínica Movimento Exemplo', 'Associação de Moradores do Bairro Fictício das Palmeiras', 'Helena Exemplo', 'Auto Peças Modelo', 'Restaurante Dona Exemplo']);
        $fornecedores = array_map(fn ($n) => $contato('supplier', $n), ['Distribuidora de Papel Exemplo', 'Tintas Modelo', 'Acrílicos Fictícios']);
        $lotes = [];
        foreach ($lojas as $l) {
            $t = DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => $l, 'type' => 'opening_stock', 'status' => 'received', 'payment_status' => 'paid', 'transaction_date' => now()->subDays(90), 'total_before_tax' => 0, 'final_total' => 0, 'created_by' => 1, 'essentials_duration' => 0] + $ag);
            foreach ($produtos as [$pid, $vid, $custo]) {
                $lotes[$vid][$l] = DB::table('purchase_lines')->insertGetId(['transaction_id' => $t, 'product_id' => $pid, 'variation_id' => $vid, 'quantity' => 400, 'purchase_price' => $custo, 'purchase_price_inc_tax' => $custo, 'item_tax' => 0] + $ag);
            }
        }
        $seq = 100;
        $mov = function (string $tipo, int $dias, int $quem) use (&$lotes, &$seq, $biz, $ag, $lojas, $imp, $produtos, $gente) {
            $quando = now()->subDays($dias)->setTime(mt_rand(8, 17), mt_rand(0, 59));
            $loja = $lojas[mt_rand(0, 3) === 0 ? 1 : 0];
            [$iid, $aliq] = $imp[mt_rand(0, 1)];
            $itens = [];
            foreach ((array) array_rand($produtos, 2) as $k) {
                [$pid, $vid, $custo, $preco, $q] = $produtos[$k];
                $itens[] = [$pid, $vid, $tipo === 'purchase' ? $custo : $preco, mt_rand(1, $q) * ($tipo === 'purchase' ? 8 : 1)];
            }
            $sub = array_sum(array_map(fn ($i) => $i[2] * $i[3], $itens));
            $total = round($sub * (1 + $aliq / 100), 2);
            $n = ++$seq;
            $sit = ['paid', 'paid', 'partial', 'due'][mt_rand(0, 3)];
            $t = DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => $loja, 'type' => $tipo, 'status' => $tipo === 'purchase' ? 'received' : 'final', 'payment_status' => $sit, 'contact_id' => $quem,
                'transaction_date' => $quando, 'total_before_tax' => $sub, 'tax_id' => $iid, 'tax_amount' => $total - $sub, 'final_total' => $total, 'created_by' => $tipo === 'sell' ? $gente[$n % 2] : 1, 'commission_agent' => $tipo === 'sell' && $n % 3 ? $gente[$n % 2] : null, 'essentials_duration' => 0,
                'ref_no' => $tipo === 'purchase' ? 'PO2026/0'.$n : null, 'invoice_no' => $tipo === 'sell' ? '0'.$n : null] + $ag);
            foreach ($itens as [$pid, $vid, $valor, $q]) {
                $l = ['transaction_id' => $t, 'product_id' => $pid, 'variation_id' => $vid, 'quantity' => $q, 'item_tax' => 0] + $ag;
                if ($tipo === 'purchase') {
                    DB::table('purchase_lines')->insert($l + ['purchase_price' => $valor, 'purchase_price_inc_tax' => $valor]);
                } else {
                    $s = DB::table('transaction_sell_lines')->insertGetId($l + ['unit_price' => $valor, 'unit_price_inc_tax' => $valor, 'unit_price_before_discount' => $valor]);
                    DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => $s, 'purchase_line_id' => $lotes[$vid][$loja], 'quantity' => $q] + $ag);
                    DB::table('purchase_lines')->where('id', $lotes[$vid][$loja])->increment('quantity_sold', $q);
                }
            }
            if ($sit !== 'due') {
                [$forma, $mais] = [['cash', []], ['card', ['card_transaction_number' => '0000'.$n, 'card_type' => 'credit']], ['cheque', ['cheque_number' => '00'.$n]], ['bank_transfer', ['bank_account_number' => 'exemplo']]][mt_rand(0, 3)];
                DB::table('transaction_payments')->insert(['transaction_id' => $t, 'business_id' => $biz, 'amount' => $sit === 'paid' ? $total : round($total / 2, 2), 'method' => $forma, 'is_return' => 0, 'paid_on' => $quando,
                    'payment_for' => $quem, 'payment_ref_no' => ($tipo === 'sell' ? 'SP' : 'PP').'2026/0'.$n, 'created_by' => 1] + $mais + $ag);
            }
        };
        for ($d = 60; $d >= 0; $d--) {
            if ($d % 3 === 0) {
                $mov('purchase', $d, $fornecedores[mt_rand(0, 2)]);
            }
            $mov('sell', $d, $clientes[mt_rand(0, 7)]);
            $mov('sell', $d, $clientes[mt_rand(0, 7)]);
            if ($d % 6 === 0) {
                $v = mt_rand(8000, 60000) / 100;
                DB::table('transactions')->insert(['business_id' => $biz, 'location_id' => $lojas[$d % 2], 'type' => 'expense', 'status' => 'final', 'payment_status' => 'due', 'transaction_date' => now()->subDays($d), 'total_before_tax' => $v,
                    'tax_id' => $imp[1][0], 'tax_amount' => round($v * .03, 2), 'final_total' => round($v * 1.03, 2), 'ref_no' => 'EP2026/0'.$d, 'expense_for' => $gente[$d % 12 ? 0 : 1], 'additional_notes' => 'Ajuda de deslocamento', 'created_by' => 1, 'essentials_duration' => 0] + $ag);
            }
            if ($d % 2 === 0) {
                $abriu = now()->subDays($d)->setTime(8, 0);
                $c = DB::table('cash_registers')->insertGetId(['business_id' => $biz, 'location_id' => $lojas[$d % 4 ? 0 : 1], 'user_id' => 1, 'status' => $d > 2 ? 'close' : 'open', 'closed_at' => $d > 2 ? $abriu->copy()->setTime(18, 10) : null,
                    'closing_amount' => $d > 2 ? 850 : 0, 'total_card_slips' => 0, 'total_cheques' => 0, 'created_at' => $abriu, 'updated_at' => now()]);
                foreach (['cash' => 350, 'card' => 900, 'cheque' => 120, 'bank_transfer' => 410] as $forma => $ate) {
                    DB::table('cash_register_transactions')->insert(['cash_register_id' => $c, 'amount' => mt_rand(1000, $ate * 100) / 100, 'pay_method' => $forma, 'type' => 'credit', 'transaction_type' => 'sell'] + $ag);
                }
            }
        }
        foreach ($fixtures as $p) {
            foreach ($lojas as $l) {
                EstoqueFixture::setStock($p, 0, $l, (float) DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
                    ->where('t.location_id', $l)->where('pl.variation_id', $p->variations[0]['variation_id'])->sum(DB::raw('pl.quantity - pl.quantity_sold')));
            }
        }
        $this->fechamentosEAtendentes($biz, $lojas, $gente, $clientes);
        // Quem tem só a permissão do relatório, sem nenhuma de venda.
        DB::table('users')->insert(['id' => 9500, 'surname' => '', 'first_name' => 'Rita', 'last_name' => 'Modelo', 'username' => 'previa_rita', 'password' => bcrypt(bin2hex(random_bytes(8))), 'business_id' => $biz, 'is_cmmsn_agnt' => 0, 'cmmsn_percent' => 0] + $ag);
        $permissoes = array_map(fn (string $p) => \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']), ['sales_representative.view', 'access_all_locations']);
        \App\User::findOrFail(9500)->givePermissionTo($permissoes);
    }

    /** Caixa com contagem, vendas com mesa, atendente e devolução, lotes com validade e baixas por ajuste. */
    private function fechamentosEAtendentes(int $biz, array $lojas, array $gente, array $clientes): void
    {
        $ag = ['created_at' => now(), 'updated_at' => now()];
        DB::table('business')->where('id', $biz)->update(['enable_product_expiry' => 1, 'enable_lot_number' => 1,
            'enabled_modules' => json_encode(['purchases', 'add_sale', 'pos_sale', 'stock_transfers', 'stock_adjustment', 'expenses', 'account', 'subscription', 'tables', 'service_staff'])]);
        $mesas = array_map(fn (string $n, int $i) => (int) DB::table('res_tables')->insertGetId(['business_id' => $biz, 'location_id' => $lojas[$i % 2], 'name' => $n, 'created_by' => 1] + $ag),
            ['Mesa 1', 'Mesa 2', 'Mesa 3', 'Mesa 4', 'Varanda 1', 'Balcão'], range(0, 5));
        foreach (DB::table('transactions')->where('business_id', $biz)->where('type', 'sell')->orderBy('id')->get(['id', 'location_id']) as $i => $v) {
            if ($i % 4 === 3) {
                continue;
            }
            $daLoja = array_values(array_filter($mesas, fn (int $m, int $k) => $lojas[$k % 2] === (int) $v->location_id, ARRAY_FILTER_USE_BOTH));
            DB::table('transactions')->where('id', $v->id)->update(['res_table_id' => $daLoja[$i % 3], 'res_waiter_id' => $gente[$i % 2], 'discount_type' => 'percentage', 'discount_amount' => $i % 5 === 0 ? 10 : 0]);
            if ($i % 5 === 0) {
                // 10% sobre a venda: o imposto, o total e o que foi pago acompanham.
                $antes = DB::table('transactions')->where('id', $v->id)->first(['total_before_tax', 'tax_id', 'final_total']);
                $liquido = round((float) $antes->total_before_tax * .9, 2);
                $imposto = round($liquido * (float) DB::table('tax_rates')->where('id', $antes->tax_id)->value('amount') / 100, 2);
                DB::table('transactions')->where('id', $v->id)->update(['tax_amount' => $imposto, 'final_total' => $liquido + $imposto]);
                foreach (DB::table('transaction_payments')->where('transaction_id', $v->id)->get(['id', 'amount']) as $pago) {
                    DB::table('transaction_payments')->where('id', $pago->id)->update(['amount' => round((float) $pago->amount * ($liquido + $imposto) / (float) $antes->final_total, 2)]);
                }
            }
            DB::table('transaction_sell_lines')->where('transaction_id', $v->id)->update(['res_service_staff_id' => $gente[$i % 2]]);
        }
        // Devolução em algumas vendas, com a peça voltando para o mesmo lote.
        foreach (DB::table('transactions')->where('business_id', $biz)->where('type', 'sell')->orderByDesc('id')->limit(24)->get() as $i => $v) {
            if ($i % 5 !== 1) {
                continue;
            }
            $l = DB::table('transaction_sell_lines')->where('transaction_id', $v->id)->first();
            DB::table('transaction_sell_lines')->where('id', $l->id)->update(['quantity_returned' => 1]);
            DB::table('transaction_sell_lines_purchase_lines')->where('sell_line_id', $l->id)->limit(1)->update(['qty_returned' => 1]);
            DB::table('transactions')->insert(['business_id' => $biz, 'location_id' => $v->location_id, 'type' => 'sell_return', 'status' => 'final', 'payment_status' => 'paid', 'contact_id' => $v->contact_id, 'return_parent_id' => $v->id,
                'transaction_date' => $v->transaction_date, 'total_before_tax' => $l->unit_price, 'final_total' => $l->unit_price, 'invoice_no' => 'DEV-'.$v->invoice_no, 'created_by' => 1, 'essentials_duration' => 0] + $ag);
        }
        $lotes = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->where('t.business_id', $biz)->orderBy('pl.id')->get(['pl.id', 'pl.product_id', 'pl.variation_id', 'pl.purchase_price', 't.location_id', 't.transaction_date']);
        foreach ($lotes as $i => $l) {
            DB::table('purchase_lines')->where('id', $l->id)->update(['lot_number' => 'L26-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'exp_date' => now()->addDays([-20, 6, 25, 60, 95, 180, 240][$i % 7])->toDateString()]);
        }
        $motivos = [['normal', 'uso_interno', 'Amostra para cliente'], ['abnormal', 'avaria', 'Caixa molhada no depósito'], ['abnormal', 'furto', 'Vitrine da frente'], ['normal', null, 'Contagem do mês'], ['abnormal', 'perda', '']];
        for ($n = 0; $n < 14; $n++) {
            $l = $lotes[($n * 3) % count($lotes)];
            [$tipo, $motivo, $nota] = $motivos[$n % 5];
            $q = 1 + $n % 6;
            $quando = now()->subDays($n * 4)->setTime(9 + $n % 8, 10 + $n);
            $total = round($q * (float) $l->purchase_price, 2);
            $t = DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => $l->location_id, 'type' => 'stock_adjustment', 'status' => 'received', 'payment_status' => null, 'adjustment_type' => $tipo, 'motivo_do_ajuste' => $motivo,
                'additional_notes' => $nota, 'total_amount_recovered' => $n % 5 === 2 ? 15 : 0, 'transaction_date' => $quando, 'total_before_tax' => $total, 'final_total' => $total, 'ref_no' => 'SA2026/0'.(41 + $n), 'created_by' => $n % 2 ? $gente[0] : 1, 'essentials_duration' => 0] + $ag);
            $la = DB::table('stock_adjustment_lines')->insertGetId(['transaction_id' => $t, 'product_id' => $l->product_id, 'variation_id' => $l->variation_id, 'quantity' => $q, 'unit_price' => $l->purchase_price] + $ag);
            DB::table('transaction_sell_lines_purchase_lines')->insert(['stock_adjustment_line_id' => $la, 'purchase_line_id' => $l->id, 'quantity' => $q, 'qty_returned' => 0] + $ag);
            DB::table('purchase_lines')->where('id', $l->id)->increment('quantity_adjusted', $q);
        }

        // Dois turnos da mesma pessoa: o de ontem, contado com falta, e o de hoje, aberto.
        DB::table('cash_registers')->where('business_id', $biz)->where('status', 'open')->update(['status' => 'close', 'closed_at' => now()->subDays(1)->setTime(7, 0), 'closing_amount' => 850]);
        foreach ([1 => 'close', 0 => 'open'] as $dias => $situacao) {
            $abriu = now()->subDays($dias)->setTime($situacao === 'open' ? 0 : 8, 5);
            $c = 9000 + $dias;
            DB::table('cash_registers')->insert(['id' => $c, 'business_id' => $biz, 'location_id' => $lojas[0], 'user_id' => 1, 'status' => $situacao, 'closed_at' => $situacao === 'open' ? null : $abriu->copy()->setTime(18, 12), 'closing_amount' => 0, 'total_card_slips' => $situacao === 'open' ? 0 : 3,
                'total_cheques' => $situacao === 'open' ? 0 : 1, 'created_at' => $abriu, 'updated_at' => $abriu]);
            $soma = 0;
            $lanca = function (string $tipo, string $forma, float $valor, ?int $venda = null) use ($c, $abriu, &$soma) {
                $sai = in_array($tipo, ['refund', 'expense'], true);
                DB::table('cash_register_transactions')->insert(['cash_register_id' => $c, 'amount' => $valor, 'pay_method' => $forma, 'type' => $sai ? 'debit' : 'credit', 'transaction_type' => $tipo, 'transaction_id' => $venda, 'created_at' => $abriu, 'updated_at' => $abriu]);
                $soma += $forma === 'cash' ? ($sai ? -$valor : $valor) : 0;
            };
            $lanca('initial', 'cash', 150);
            $doDia = DB::table('transactions')->where('business_id', $biz)->where('type', 'sell')->orderByDesc('id')->skip($dias * 9)->limit(9)->get(['id', 'final_total']);
            foreach ($doDia as $k => $v) {
                DB::table('transactions')->where('id', $v->id)->update(['created_by' => 1, 'is_direct_sale' => 0, 'transaction_date' => $abriu->copy()->addMinutes(20 + $k * 5), 'created_at' => $abriu->copy()->addMinutes(20 + $k * 5)]);
                $lanca('sell', ['cash', 'card', 'cash', 'bank_transfer', 'card', 'cash', 'cheque', 'card', 'cash'][$k], (float) $v->final_total, (int) $v->id);
            }
            $lanca('refund', 'cash', 34.9, (int) $doDia[0]->id);
            $lanca('expense', 'cash', 48.5, (int) $doDia[1]->id);
            if ($situacao === 'close') {
                $contado = round($soma - 12.35, 2);
                $cedulas = [];
                $falta = (int) round($contado * 100);
                foreach (['100', '50', '20', '10', '5', '2', '1', '0.5', '0.25', '0.1', '0.05', '0.01'] as $nota) {
                    $cedulas[$nota] = intdiv($falta, (int) round((float) $nota * 100)) ?: null;
                    $falta -= (int) $cedulas[$nota] * (int) round((float) $nota * 100);
                }
                DB::table('cash_registers')->where('id', $c)->update(['closing_amount' => $contado, 'denominations' => json_encode($cedulas), 'closing_note' => 'Faltou troco do almoço, conferido com a Bruna.']);
            }
        }
    }
}
