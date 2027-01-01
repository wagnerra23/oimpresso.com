<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\DB;

/** Só no ramo das fotos: uma empresa fictícia por ramo, com o pacote que um cliente teria, no menu que toda empresa recebe. */
class PreviaMenuSeeder extends VisregEspacoAssociacaoSeeder
{
    private array $modulos = [];

    public function run(): void
    {
        $base = ['financeiro_module', 'fiscal_module', 'nfebrasil_module', 'compras_module', 'jana_module', 'whatsapp_module', 'crm_module'];
        $empresas = [
            301 => ['Gráfica Fictícia', [...$base, 'comunicacao_visual_module', 'producao_module']],
            302 => ['Oficina Fictícia', [...$base, 'oficina_auto_module']],
            303 => ['Loja Fictícia', [...$base, 'vestuario_module']],
            304 => ['Clínica Fictícia', ['clinica_module', 'linhacuidado_module', 'nucleopaciente_module']],
            305 => ['Escritório Fictício', [...$base, 'juridico_module', 'juridico_escritorio']],
            306 => ['Saúde Fictícia', [...$base, 'fisio_module', 'linhacuidado_module', 'nucleopaciente_module', 'direitos_module', 'clinica_module']],
        ];
        foreach ($empresas as $id => [$nome, $this->modulos]) {
            $this->empresa($id, $nome, 'previa_'.$id);
            DB::table('assoc_associacoes')->where('business_id', $id)->delete();
            DB::table('business')->where('id', $id)->update(['enabled_modules' => json_encode(['purchases', 'add_sale', 'pos_sale', 'stock_transfers', 'stock_adjustment', 'expenses', 'compras_module'])]);
        }
        \Modules\Clinica\Entities\Clinica::withoutGlobalScopes()->create(['business_id' => 304, 'nome' => 'Clínica Fictícia', 'plano' => 'gratis', 'responsavel_user_id' => 304]);
        $regras = app(\App\Services\Loja\RegrasDaLoja::class);
        foreach (\App\Services\Loja\RegrasDaLoja::REGRAS as $regra => $def) {
            try {
                $regras->definir(303, $regra, true);
            } catch (\Throwable) {
                // Regra com valor, não liga/desliga: fica no padrão.
            }
        }
        $this->lojaDeRoupa();
    }

    protected function assinatura(int $biz): void
    {
        $detalhes = ['name' => 'Prévia', 'location_count' => 0, 'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0] + array_fill_keys($this->modulos, '1');
        $pacote = DB::table('packages')->insertGetId([
            'name' => 'Prévia '.$biz, 'description' => 'fotos', 'location_count' => 0, 'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0,
            'interval' => 'years', 'interval_count' => 10, 'trial_days' => 0, 'price' => 0, 'custom_permissions' => json_encode(array_fill_keys($this->modulos, '1')),
            'created_by' => 1, 'is_active' => 1, 'is_private' => 1,
        ]);
        DB::table('subscriptions')->insert([
            'business_id' => $biz, 'package_id' => $pacote, 'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addYears(10)->toDateString(),
            'package_price' => 0, 'package_details' => json_encode($detalhes), 'created_id' => 1, 'paid_via' => 'offline', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * A loja de roupa (303) com gente que não é administradora: gerente, vendas e estoque. Produtos com cor e tamanho,
     * clientes, fornecedor, vendas, uma compra e o caixa aberto. Tudo fictício.
     */
    private function lojaDeRoupa(): void
    {
        $biz = 303;
        DB::table('business')->where('id', $biz)->update(['enabled_modules' => json_encode(['purchases', 'add_sale', 'pos_sale', 'stock_transfers', 'stock_adjustment', 'expenses', 'account', 'compras_module']), 'enable_brand' => 1, 'enable_category' => 1]);
        $todas = array_filter(array_merge(
            DB::table('permissions')->where('guard_name', 'web')->pluck('name')->all(),
            ['access.spreadsheet', 'access_all_locations', 'access_default_selling_price', 'access_own_sell_return', 'access_printers', 'access_sell_return', 'access_tables', 'access_types_of_service', 'account.access', 'all_expense.access', 'api.access', 'arquivos.access', 'auditoria.export', 'auditoria.note.write', 'auditoria.revert', 'auditoria.revert.any', 'auditoria.revert.own', 'auditoria.revert.unlimited', 'auditoria.view', 'backup', 'barcode_settings.access', 'brand.create', 'brand.delete', 'brand.update', 'brand.view', 'brief.access', 'brief.history.view', 'brief.purge', 'business_settings.access', 'category.create', 'category.delete', 'category.update', 'category.view', 'close_cash_register', 'commission_agent.manage', 'commission_agent.view', 'compras.view', 'comvis.apontamento.create', 'comvis.campo', 'comvis.material.manage', 'comvis.orcamento.create', 'comvis.orcamento.view', 'comvis.os.update_status', 'comvis.os.view', 'configure_dashboard', 'consultaos.access', 'contacts_report.view', 'create.spreadsheet', 'crm.access_all_campaigns', 'crm.access_all_leads', 'crm.access_all_schedule', 'crm.access_contact_login', 'crm.access_life_stage', 'crm.access_own_campaigns', 'crm.access_own_leads', 'crm.access_own_schedule', 'crm.access_proposal', 'crm.access_sources', 'crm.add_proposal_template', 'crm.delete_campaign', 'crm.funil.editar', 'crm.funil.ver', 'crm.implantacao.editar', 'crm.implantacao.ver', 'crm.proposal.delete', 'crm.vendas.gerir', 'crm.view_all_call_log', 'crud_all_bookings', 'crud_own_bookings', 'customer.create', 'customer.delete', 'customer.update', 'customer.view', 'customer_irrespective_of_sell', 'customer_with_no_sell_one_month', 'customer_with_no_sell_one_year', 'customer_with_no_sell_six_month', 'customer_with_no_sell_three_month', 'dashboard.data', 'delete_account_transaction', 'delete_purchase_payment', 'delete_sell_payment', 'direct_sell.access', 'direct_sell.delete', 'direct_sell.update', 'direct_sell.view', 'discount.manage', 'discount.view', 'draft.delete', 'draft.update', 'draft.view_all', 'edit_account_transaction', 'edit_pos_payment', 'edit_product_discount_from_pos_screen', 'edit_product_discount_from_sale_screen', 'edit_product_price_from_pos_screen', 'edit_product_price_from_sale_screen', 'edit_purchase_payment', 'edit_purchase_price', 'edit_sell_payment', 'essentials.access_sales_target', 'essentials.add_allowance_and_deduction', 'essentials.add_todos', 'essentials.approve_leave', 'essentials.assign_todos', 'essentials.create_message', 'essentials.create_payroll', 'essentials.crud_all_leave', 'essentials.crud_leave_type', 'essentials.crud_own_leave', 'essentials.delete_payroll', 'essentials.delete_todos', 'essentials.edit_todos', 'essentials.update_payroll', 'essentials.view_all_payroll', 'essentials.view_allowance_and_deduction', 'essentials.view_message', 'estoque.fechar_mes', 'estoque.reabrir_mes', 'expense.add', 'expense.delete', 'expense.edit', 'expense_report.view', 'financeiro.access', 'financeiro.advisor.grant', 'financeiro.conciliacao.manage', 'financeiro.contas_bancarias.manage', 'financeiro.contas_pagar.pagar', 'financeiro.contas_pagar.view', 'financeiro.contas_receber.baixar', 'financeiro.contas_receber.create', 'financeiro.contas_receber.view', 'financeiro.dashboard.view', 'financeiro.extrato.view', 'financeiro.lancamentos.create', 'financeiro.relatorios.view', 'financeiro.titulo.agrupar', 'financeiro.titulo.aprovar', 'fiscal.access', 'fiscal.config.ambiente', 'fiscal.config.edit', 'fiscal.dfe.manage', 'fiscal.inutilizar', 'fiscal.nfe.acoes', 'fiscal.nfe.view', 'fiscal.nfse.view', 'fiscal.sped.export', 'fluxos.configurar', 'fluxos.ver', 'invoice_settings.access', 'jana.access', 'jana.acoes.aprovar', 'jana.admin.custos.view', 'jana.cc.curate', 'jana.cc.ingest.self', 'jana.cc.read.all', 'jana.cc.read.team', 'jana.chat', 'jana.metas.manage', 'job_sheet.create', 'job_sheet.delete', 'job_sheet.edit', 'job_sheet.view_all', 'job_sheet.view_assigned', 'manage_modules', 'nfe.configuracao.manage', 'nfe.contingencia.manage', 'nfe.manifestacao.manage', 'nfe.manifestacao.view', 'nfe.tributacao.aceitar', 'nfe.tributacao.manage', 'nfebrasil.access', 'nfebrasil.consult.view', 'nfebrasil.emit.manage', 'nfse.cancel', 'nfse.emit', 'nfse.view', 'print_invoice', 'print_labels.access', 'product.armazenagem', 'product.create', 'product.delete', 'product.opening_stock', 'product.update', 'product.view', 'profit_loss_report.view', 'purchase.create', 'purchase.delete', 'purchase.payments', 'purchase.update', 'purchase.update_status', 'purchase.view', 'purchase_n_sell_report.view', 'purchase_order.create', 'purchase_order.delete', 'purchase_order.update', 'purchase_order.view_all', 'purchase_requisition.create', 'purchase_requisition.delete', 'purchase_requisition.view_all', 'quotation.delete', 'quotation.update', 'quotation.view_all', 'recurringbilling.access', 'recurringbilling.invoices.cancel', 'recurringbilling.invoices.charge', 'recurringbilling.subscriptions.manage', 'register_report.view', 'report.stock_details', 'roles.create', 'roles.delete', 'roles.update', 'roles.view', 'sale.history.view', 'sales_representative.view', 'sell.create', 'sell.delete', 'sell.payments', 'sell.update', 'sell.view', 'send_notification', 'so.create', 'so.delete', 'so.update', 'so.view_all', 'stock.adjust_mismatch', 'stock_report.view', 'subscribe', 'supplier.create', 'supplier.delete', 'supplier.update', 'supplier.view', 'tax_rate.create', 'tax_rate.delete', 'tax_rate.update', 'tax_rate.view', 'tax_report.view', 'trending_product_report.view', 'unit.create', 'unit.delete', 'unit.update', 'unit.view', 'user.create', 'user.delete', 'user.update', 'user.view', 'variation.create', 'variation.delete', 'variation.update', 'variation.view', 'vestuario.access', 'vestuario.etiqueta.view', 'view_cash_register', 'view_commission_agent_sell', 'view_due_sells_only', 'view_export_buttons', 'view_overdue_sells_only', 'view_paid_sells_only', 'view_partial_sells_only', 'view_product_stock_value', 'view_purchase_price', 'vozdocliente.triar', 'warranty.create', 'warranty.delete', 'warranty.update', 'warranty.view', 'whatsapp.access', 'whatsapp.assign', 'whatsapp.metricas.view', 'whatsapp.send', 'whatsapp.settings.manage', 'whatsapp.templates.manage', 'whatsapp.view-all-phones'],
        ), fn (string $p) => preg_match('~^location\.|superadmin|view_own|_own$|only|mcp|governance|forja|plataforma|connector|cms|officeimpresso|backup|manage_modules|suporte\.~', $p) !== 1);
        $papeis = [
            3031 => ['Gerente', 'Gerente', array_values($todas)],
            3032 => ['Vendas', 'Vendedora', ['sell.view', 'sell.create', 'sell.update', 'sell.payments', 'direct_sell.access', 'direct_sell.view', 'list_drafts', 'list_quotations', 'customer.view', 'customer.create', 'product.view', 'view_cash_register', 'close_cash_register', 'dashboard.data', 'access_sell_return', 'vestuario.access', 'access_all_locations']],
            3033 => ['Estoque', 'Estoquista', ['product.view', 'product.create', 'product.update', 'product.opening_stock', 'purchase.view', 'purchase.create', 'purchase.update', 'supplier.view', 'supplier.create', 'stock_report.view', 'brand.view', 'unit.view', 'category.view', 'vestuario.access', 'vestuario.etiqueta.view', 'access_all_locations']],
        ];
        foreach ($papeis as $id => [$nome, $papel, $pode]) {
            DB::table('users')->insertOrIgnore(['id' => $id, 'user_type' => 'user', 'surname' => '', 'first_name' => $nome, 'last_name' => 'Fictícia', 'username' => 'previa_'.$id, 'email' => 'previa'.$id.'@example.test',
                'password' => bcrypt(bin2hex(random_bytes(12))), 'language' => 'pt', 'business_id' => $biz, 'status' => 'active', 'allow_login' => 1]);
            $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => $papel.'#'.$biz, 'guard_name' => 'web', 'business_id' => $biz], ['is_default' => 0]);
            foreach ($pode as $p) {
                \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            }
            $role->givePermissionTo(...$pode);
            \App\User::find($id)->assignRole($role);
        }

        $agora = ['created_at' => now(), 'updated_at' => now()];
        $un = DB::table('units')->insertGetId(['business_id' => $biz, 'actual_name' => 'Peça', 'short_name' => 'pç', 'allow_decimal' => 0, 'created_by' => $biz] + $agora);
        $cat = DB::table('categories')->insertGetId(['business_id' => $biz, 'name' => 'Vestidos', 'category_type' => 'product', 'parent_id' => 0, 'created_by' => $biz] + $agora);
        $marca = DB::table('brands')->insertGetId(['business_id' => $biz, 'name' => 'Marca Fictícia', 'created_by' => $biz] + $agora);
        $pecas = [];
        foreach ([['VEST-01', 'Vestido midi', 189.9, ['Azul' => ['P', 'M', 'G'], 'Preto' => ['P', 'M', 'G']]], ['BLUS-02', 'Blusa de linho', 119.9, ['Branca' => ['P', 'M', 'G'], 'Verde' => ['P', 'M']]], ['CALC-03', 'Calça jeans reta', 159.9, ['Azul' => ['36', '38', '40', '42']]]] as $n => [$sku, $nome, $preco, $grade]) {
            $prod = DB::table('products')->insertGetId(['name' => $nome, 'business_id' => $biz, 'type' => 'variable', 'unit_id' => $un, 'category_id' => $cat, 'brand_id' => $marca, 'tax_type' => 'exclusive', 'enable_stock' => 1, 'alert_quantity' => 2, 'sku' => $sku, 'barcode_type' => 'C128', 'created_by' => $biz] + $agora);
            DB::table('product_locations')->insertOrIgnore(['product_id' => $prod, 'location_id' => $biz]);
            $k = 0;
            foreach ($grade as $cor => $tamanhos) {
                $pv = DB::table('product_variations')->insertGetId(['product_id' => $prod, 'name' => $cor, 'is_dummy' => 0] + $agora);
                foreach ($tamanhos as $tam) {
                    $v = DB::table('variations')->insertGetId(['product_id' => $prod, 'product_variation_id' => $pv, 'name' => $tam, 'sub_sku' => $sku.'-'.(++$k), 'default_purchase_price' => $preco / 2, 'dpp_inc_tax' => $preco / 2, 'profit_percent' => 100, 'default_sell_price' => $preco, 'sell_price_inc_tax' => $preco] + $agora);
                    DB::table('variation_location_details')->insert(['product_id' => $prod, 'variation_id' => $v, 'product_variation_id' => $pv, 'location_id' => $biz, 'qty_available' => 3 + ($k + $n) % 5] + $agora);
                    $pecas[] = [$prod, $v, $preco];
                }
            }
        }
        $pessoas = [];
        foreach ([['customer', 'Cliente de Balcão', 1], ['customer', 'Ana Fictícia', 0], ['customer', 'Bruna Fictícia', 0], ['customer', 'Carla Fictícia', 0], ['supplier', 'Confecção Fictícia', 0]] as $i => [$tipo, $nome, $padrao]) {
            $pessoas[] = DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => $tipo, 'name' => $nome, 'contact_id' => 'LJ-'.($i + 1), 'mobile' => '', 'created_by' => $biz, 'is_default' => $padrao, 'is_supplier' => $tipo === 'supplier' ? 1 : 0, 'is_customer' => $tipo === 'customer' ? 1 : 0] + $agora);
        }
        foreach ([[1, 0, 1], [2, 4, 70], [3, 9, 1], [1, 12, 1], [2, 7, 1]] as $i => [$quem, $peca, $qtd]) {
            [$prod, $v, $preco] = $pecas[$peca];
            $venda = \App\Transaction::create(['business_id' => $biz, 'location_id' => $biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => $i % 3 === 2 ? 'due' : 'paid', 'contact_id' => $pessoas[$quem], 'invoice_no' => (string) (1001 + $i),
                'transaction_date' => max(now()->subMinutes(10 * ($i + 1)), now()->startOfDay())->toDateTimeString(), 'total_before_tax' => $preco * $qtd, 'discount_type' => 'fixed', 'discount_amount' => 0, 'tax_amount' => 0, 'final_total' => $preco * $qtd, 'is_direct_sale' => $i % 2, 'exchange_rate' => 1, 'created_by' => 3032]);
            DB::table('transaction_sell_lines')->insert(['transaction_id' => $venda->id, 'product_id' => $prod, 'variation_id' => $v, 'quantity' => $qtd, 'unit_price_before_discount' => $preco, 'unit_price' => $preco, 'unit_price_inc_tax' => $preco, 'item_tax' => 0] + $agora);
            if ($i % 3 !== 2) {
                \App\TransactionPayment::create(['transaction_id' => $venda->id, 'business_id' => $biz, 'amount' => $preco * $qtd, 'method' => ['cash', 'bank_transfer', 'cash', 'card', 'cheque'][$i], 'paid_on' => now()->toDateTimeString(), 'created_by' => 3032, 'payment_for' => $pessoas[$quem], 'payment_ref_no' => 'LJ-PG-'.$i]);
            }
        }
        // Mais vendas do que cabem numa página, com prazo e nota, para os cartões "A receber" e "Notas fiscais".
        for ($i = 0; $i < 70; $i++) {
            [$prod, $v, $preco] = $pecas[$i % count($pecas)];
            $aberta = $i % 5 === 0;
            $venda = \App\Transaction::create(['business_id' => $biz, 'location_id' => $biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => $aberta ? 'due' : 'paid', 'contact_id' => $pessoas[1 + $i % 3], 'invoice_no' => (string) (901 + $i),
                'transaction_date' => now()->subDays(100 - $i)->setTime(14, $i % 60)->toDateTimeString(), 'total_before_tax' => $preco, 'final_total' => $preco, 'is_direct_sale' => 1, 'exchange_rate' => 1, 'created_by' => 3032, 'pay_term_number' => 30, 'pay_term_type' => 'days']);
            DB::table('transaction_sell_lines')->insert(['transaction_id' => $venda->id, 'product_id' => $prod, 'variation_id' => $v, 'quantity' => 1, 'unit_price_before_discount' => $preco, 'unit_price' => $preco, 'unit_price_inc_tax' => $preco, 'item_tax' => 0] + $agora);
            if (! $aberta) {
                \App\TransactionPayment::create(['transaction_id' => $venda->id, 'business_id' => $biz, 'amount' => $preco, 'method' => 'cash', 'paid_on' => $venda->transaction_date, 'created_by' => 3032, 'payment_for' => $pessoas[1 + $i % 3], 'payment_ref_no' => 'LJ-PA-'.$i]);
            }
            DB::table('nfe_emissoes')->insert(['business_id' => $biz, 'transaction_id' => $venda->id, 'modelo' => '65', 'serie' => '1', 'numero' => 901 + $i, 'status' => [0 => 'rejeitada', 7 => 'pendente'][$i % 20] ?? 'autorizada', 'valor_total' => $preco] + $agora);
        }
        $compra = \App\Transaction::create(['business_id' => $biz, 'location_id' => $biz, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'due', 'contact_id' => $pessoas[4], 'ref_no' => 'CP-0001', 'transaction_date' => now()->startOfDay()->toDateTimeString(), 'total_before_tax' => 900, 'tax_amount' => 0, 'final_total' => 900, 'exchange_rate' => 1, 'created_by' => 3033]);
        DB::table('purchase_lines')->insert(['transaction_id' => $compra->id, 'product_id' => $pecas[0][0], 'variation_id' => $pecas[0][1], 'quantity' => 10, 'pp_without_discount' => 90, 'purchase_price' => 90, 'purchase_price_inc_tax' => 90, 'item_tax' => 0] + $agora);
        $caixa = DB::table('cash_registers')->insertGetId(['business_id' => $biz, 'location_id' => $biz, 'user_id' => 3032, 'status' => 'open'] + $agora);
        $deHoje = DB::table('transactions')->where('business_id', $biz)->where('type', 'sell')->whereIn('invoice_no', ['1001', '1002', '1004', '1005'])->orderBy('invoice_no')->pluck('id')->all();
        foreach ([['cash', 'credit', 'initial', 200, null], ['cash', 'credit', 'sell', 189.9, 0], ['bank_transfer', 'credit', 'sell', 13293, 1], ['card', 'credit', 'sell', 159.9, 2], ['cheque', 'credit', 'sell', 119.9, 3],
            ['cash', 'debit', 'refund', 34.9, 0], ['cash', 'debit', 'expense', 48.5, null], ['bank_transfer', 'debit', 'refund', 1189.9, 1], ['cash', 'credit', 'sell', 50, null]] as [$forma, $sentido, $tipo, $valor, $qual]) {
            DB::table('cash_register_transactions')->insert(['cash_register_id' => $caixa, 'amount' => $valor, 'pay_method' => $forma, 'type' => $sentido, 'transaction_type' => $tipo, 'transaction_id' => $qual === null ? null : $deHoje[$qual]] + $agora);
        }
        app(\Modules\Crm\Services\Vendas\RecursosDeVendas::class)->definir($biz, 'negocio_completo', true, 303);
        DB::table('crm_deals')->insert(['id' => 3001, 'business_id' => $biz, 'contact_id' => $pessoas[1], 'titulo' => 'Uniforme da equipe', 'stage' => 'proposta', 'valor_estimado' => 1200, 'owner_user_id' => 3031] + $agora);
    }
}
