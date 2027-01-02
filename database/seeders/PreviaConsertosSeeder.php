<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Só no ramo das fotos: a empresa fictícia 98 vira uma gráfica de duas lojas, com vendedora sem as permissões de quem manda. */
class PreviaConsertosSeeder extends Seeder
{
    private const BIZ = 98;

    private const DONO = 98;

    public const VENDEDORA = 98051;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('Seeder de foto não roda em produção.');
        }
        DB::table('business')->where('id', self::BIZ)->update(['name' => 'Gráfica Fictícia', 'date_format' => 'd/m/Y', 'time_format' => 24, 'currency_id' => DB::table('currencies')->where('code', 'BRL')->value('id'),
            'enabled_modules' => json_encode(['purchases', 'add_sale', 'pos_sale', 'stock_transfers', 'stock_adjustment', 'expenses', 'account'])]);
        DB::table('users')->where('id', self::DONO)->update(['first_name' => 'Dona', 'last_name' => 'Fictícia']);
        DB::table('business_locations')->where('id', self::BIZ)->update(['name' => 'Loja Centro', 'location_id' => 'CENTRO']);
        $norte = (int) DB::table('business_locations')->insertGetId(['business_id' => self::BIZ, 'location_id' => 'NORTE', 'name' => 'Loja Norte', 'country' => 'Brasil', 'state' => 'SC',
            'city' => 'Cidade Fictícia', 'zip_code' => '0000000', 'invoice_scheme_id' => self::BIZ, 'invoice_layout_id' => self::BIZ, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $lona = (int) DB::table('products')->where('business_id', self::BIZ)->where('sku', 'UX-0021')->value('id');
        DB::table('products')->where('id', $lona)->update(['name' => 'Lona 440 g impressa', 'sku' => 'LONA-440']);
        DB::table('variations')->where('product_id', $lona)->update(['sub_sku' => 'LONA-440']);
        DB::table('comvis_materiais')->where('business_id', self::BIZ)->where('product_id', $lona)->update(['nome' => 'Lona 440 g', 'perda_pct' => 0]);
        $m2 = (int) DB::table('products')->where('id', $lona)->value('unit_id');
        $adesivo = (int) DB::table('products')->insertGetId(['name' => 'Adesivo vinil impresso', 'business_id' => self::BIZ, 'type' => 'single', 'unit_id' => $m2, 'sku' => 'ADES-01', 'barcode_type' => 'C128',
            'enable_stock' => 0, 'not_for_selling' => 0, 'is_inactive' => 0, 'tax_type' => 'exclusive', 'created_by' => self::DONO, 'created_at' => now(), 'updated_at' => now()]);
        $pv = DB::table('product_variations')->insertGetId(['product_id' => $adesivo, 'name' => 'DUMMY', 'is_dummy' => 1]);
        DB::table('variations')->insert(['name' => 'DUMMY', 'product_id' => $adesivo, 'product_variation_id' => $pv, 'sub_sku' => 'ADES-01', 'default_purchase_price' => 40, 'dpp_inc_tax' => 40,
            'profit_percent' => 100, 'default_sell_price' => 80, 'sell_price_inc_tax' => 80]);
        DB::table('comvis_materiais')->insert(['business_id' => self::BIZ, 'nome' => 'Adesivo vinil', 'categoria' => 'adesivo', 'unidade' => 'm2', 'preco_custo_m2' => 40, 'preco_venda_m2' => 80,
            'perda_pct' => 0, 'product_id' => $adesivo, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$lona, $adesivo] as $p) {
            foreach ([self::BIZ, $norte] as $l) {
                DB::table('product_locations')->insertOrIgnore(['product_id' => $p, 'location_id' => $l]);
            }
        }
        DB::table('contacts')->insert(['business_id' => self::BIZ, 'type' => 'customer', 'name' => 'Padaria Fictícia Ltda', 'contact_id' => 'CLI-0101', 'mobile' => '48900000000', 'city' => 'Cidade Fictícia', 'state' => 'SC',
            'created_by' => self::DONO, 'is_default' => 0, 'is_customer' => 1, 'created_at' => now(), 'updated_at' => now()]);

        // Produção: o modelo da gráfica, um roteiro padrão e o papel que envia a venda à produção.
        app(\App\Domain\Fsm\Modelos\AplicarModelo::class)->aplicar(self::BIZ, 'grafica');
        DB::table('pcp_roteiros')->where('business_id', self::BIZ)->update(['padrao' => false]);
        $r = (int) DB::table('pcp_roteiros')->insertGetId(['business_id' => self::BIZ, 'familia' => 'Comunicação visual', 'nome' => 'Impressão digital', 'ativo' => true, 'padrao' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[1, 'Impressão', 1], [2, 'Acabamento', 0.5]] as [$b, $n, $h]) {
            DB::table('pcp_roteiro_etapas')->insert(['business_id' => self::BIZ, 'roteiro_id' => $r, 'bloco' => $b, 'trilha' => 0, 'ordem' => 0, 'nome' => $n, 'horas' => $h, 'created_at' => now(), 'updated_at' => now()]);
        }

        DB::table('users')->insert(['id' => self::VENDEDORA, 'user_type' => 'user', 'surname' => '', 'first_name' => 'Vendedora', 'last_name' => 'Fictícia', 'username' => 'previa_vendedora', 'email' => 'vendedora@example.test',
            'password' => bcrypt(bin2hex(random_bytes(12))), 'language' => 'pt', 'business_id' => self::BIZ, 'status' => 'active', 'allow_login' => 1]);
        $papel = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Vendedora#'.self::BIZ, 'guard_name' => 'web', 'business_id' => self::BIZ], ['is_default' => 0]);
        foreach (['sell.view', 'sell.create', 'sell.update', 'sell.payments', 'direct_sell.access', 'direct_sell.view', 'direct_sell.update', 'list_drafts', 'list_quotations', 'customer.view', 'product.view',
            'view_cash_register', 'close_cash_register'] as $p) {
            $papel->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $enviar = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'vendas.enviar#'.self::BIZ, 'guard_name' => 'web', 'business_id' => self::BIZ], ['is_default' => 0]);
        \App\User::find(self::VENDEDORA)->assignRole($papel, $enviar);
        $gerente = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'vendas.gerente#'.self::BIZ, 'guard_name' => 'web', 'business_id' => self::BIZ], ['is_default' => 0]);
        \App\User::find(self::DONO)->assignRole($enviar, $gerente);
        // A loja é permissão da pessoa, não do papel.
        \App\User::find(self::VENDEDORA)->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'location.'.self::BIZ, 'guard_name' => 'web']));

        DB::table('nfe_naturezas_produto')->insert(['business_id' => self::BIZ, 'product_id' => $lona, 'natureza' => 'servico', 'codigo_servico' => '24.01', 'fonte' => 'exemplo', 'created_at' => now(), 'updated_at' => now()]);
        $this->comunicacaoVisual();
        $this->consertos();
        // Para a foto da faixa do suporte: quem entra na conta de outra pessoa.
        DB::table('users')->insert(['id' => 98052, 'user_type' => 'user', 'surname' => '', 'first_name' => 'Suporte', 'last_name' => 'Fictício', 'username' => 'visreg_u2_plataforma', 'email' => 'suporte@example.test',
            'password' => bcrypt(bin2hex(random_bytes(12))), 'language' => 'pt', 'business_id' => self::BIZ, 'status' => 'active', 'allow_login' => 1]);
        $cliente = (int) DB::table('contacts')->where('business_id', self::BIZ)->where('contact_id', 'CLI-0101')->value('id');
        app(\Modules\ComunicacaoVisual\Services\OrcamentoGravador::class)->gravar(self::BIZ, app(\Modules\ComunicacaoVisual\Services\OrcamentoCalculator::class)->calcular([
            'data_emissao' => now()->toDateString(), 'contato_id' => $cliente, 'itens' => [['descricao' => 'Faixa da vitrine', 'largura_m' => 2.37, 'altura_m' => 0.73, 'quantidade' => 3, 'preco_unitario_m2' => 80]]]), 'rascunho');
    }

    /** O que as fotos dos consertos precisam: caixa fechado hoje, produção começada e uma compra para editar. */
    private function consertos(): void
    {
        DB::table('cash_registers')->where('business_id', self::BIZ)->where('user_id', self::DONO)->update(['status' => 'close', 'closed_at' => now()]);

        DB::table('cash_registers')->where('business_id', self::BIZ)->where('user_id', self::VENDEDORA)->update(['created_at' => now()->subDays(2)]);
        $os = (int) DB::table('comvis_os')->where('business_id', self::BIZ)->max('id');
        DB::table('comvis_apontamentos')->insert(['business_id' => self::BIZ, 'os_id' => $os, 'operador_id' => self::DONO, 'iniciado_em' => now()->subHour(), 'm2_orcado' => 4, 'created_at' => now(), 'updated_at' => now()]);

        $vinil = DB::table('products as p')->join('variations as v', 'v.product_id', '=', 'p.id')->where('p.business_id', self::BIZ)->where('p.sku', 'UX-0004')->first(['p.id', 'v.id as variacao']);
        $compra = DB::table('transactions')->insertGetId(['business_id' => self::BIZ, 'location_id' => self::BIZ, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'due', 'ref_no' => 'COMPRA-FOTO',
            'contact_id' => DB::table('contacts')->where('business_id', self::BIZ)->where('contact_id', 'UX-FO0001')->value('id'), 'transaction_date' => now()->subDay(), 'total_before_tax' => 250, 'tax_amount' => 0,
            'discount_type' => 'fixed', 'discount_amount' => 0, 'final_total' => 250, 'exchange_rate' => 1, 'created_by' => self::DONO, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('purchase_lines')->insert(['transaction_id' => $compra, 'product_id' => $vinil->id, 'variation_id' => $vinil->variacao, 'quantity' => 5, 'pp_without_discount' => 50, 'discount_percent' => 0,
            'purchase_price' => 50, 'purchase_price_inc_tax' => 50, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('variation_location_details')->updateOrInsert(['variation_id' => $vinil->variacao, 'location_id' => self::BIZ],
            ['product_id' => $vinil->id, 'product_variation_id' => DB::table('variations')->where('id', $vinil->variacao)->value('product_variation_id'), 'qty_available' => 5, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** A ordem de entrega e o sinal da OS em dinheiro, no caixa da dona. */
    private function comunicacaoVisual(): void
    {
        $recursos = app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class);
        foreach (['faturar_os', 'ordem_de_entrega', 'saldo_da_os'] as $f) {
            $recursos->definir(self::BIZ, $f, true, null);
        }
        app(\Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::class)->definir(self::BIZ, 'gaveta_completa', true, self::DONO);
        foreach ([self::DONO, self::VENDEDORA] as $quem) {
            $caixa = DB::table('cash_registers')->insertGetId(['business_id' => self::BIZ, 'location_id' => self::BIZ, 'user_id' => $quem, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('cash_register_transactions')->insert(['cash_register_id' => $caixa, 'amount' => 100, 'pay_method' => 'cash', 'type' => 'credit', 'transaction_type' => 'initial', 'created_at' => now(), 'updated_at' => now()]);
        }
        $cliente = (int) DB::table('contacts')->where('business_id', self::BIZ)->where('contact_id', 'CLI-0101')->value('id');
        $orc = app(\Modules\ComunicacaoVisual\Services\OrcamentoGravador::class)->gravar(self::BIZ, app(\Modules\ComunicacaoVisual\Services\OrcamentoCalculator::class)->calcular([
            'data_emissao' => now()->toDateString(), 'contato_id' => $cliente, 'itens' => [['descricao' => 'Painel da fachada', 'largura_m' => 4, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 300]]]), 'enviado');
        $os = app(\Modules\ComunicacaoVisual\Services\OrcamentoViraOs::class)->aprovar(self::BIZ, $orc->id)[0];
        auth()->onceUsingId(self::DONO); // o dinheiro entra no caixa de quem recebeu
        app(\Modules\ComunicacaoVisual\Services\SaldoDaOs::class)->receber(self::BIZ, (int) $os->id, 500, 'cash', null, self::DONO);
    }
}
