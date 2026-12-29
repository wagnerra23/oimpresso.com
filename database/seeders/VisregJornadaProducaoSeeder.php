<?php

namespace Database\Seeders;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Fixture das tarefas T25 (compra → consumo na OS) e T26 (OS da gráfica → NFS-e) do e2e-gate.
 * Só tenant fictício 98 (ADR 0358); nomes com "UX98" para o teste de isolamento. Idempotente.
 * Chamado pelo VisregUsabilidadeTarefasSeeder.
 *
 * Números feitos à mão (o spec confere com eles):
 *   T25 · a fachada gasta 6 de lona por peça; a OS pede 2 peças = 12. A compra trouxe 20. A OS foi
 *         liberada ANTES de a lona chegar, então espera em "Aguardando material".
 *   T26 · painel 5,00 × 2,00 m = 10 m² × 65,00 = 650,00 (material) + instalação 350,00 (serviço) = 1.000,00.
 */
class VisregJornadaProducaoSeeder extends Seeder
{
    private const BIZ = VisregEmptyTenantSeeder::BIZ_EMPTY;

    /** Dono da empresa 98 e operador das etapas. */
    private const USER = 98;

    /** Vê compras e OS, mas não confere material, não aponta e não emite nota (QA de permissão). */
    private const USER_SO_CONSULTA = 98021;

    private const PERMISSOES_CONSULTA = ['compras.view', 'purchase.view', 'comvis.os.view', 'access_all_locations'];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class . ': seeder de fixture NAO roda em producao (APP_ENV=production).');
        }
        if (! DB::table('business')->where('id', self::BIZ)->exists()) {
            return;
        }
        $this->soConsulta();
        $this->osEsperandoLona();
        $this->osEntregueComInstalacao();
    }

    private function soConsulta(): void
    {
        if (! DB::table('users')->where('id', self::USER_SO_CONSULTA)->exists()) {
            DB::table('users')->insert([
                'id' => self::USER_SO_CONSULTA, 'user_type' => 'user', 'surname' => 'Sr.', 'first_name' => 'Caio',
                'last_name' => 'Consulta UX98', 'username' => 'ux98_consulta', 'email' => 'ux98-consulta@example.test',
                'password' => bcrypt(bin2hex(random_bytes(12))), 'language' => 'pt', 'business_id' => self::BIZ,
                'status' => 'active', 'allow_login' => 1,
            ]);
        }
        $papel = 'Consulta#' . self::BIZ;
        $roleId = DB::table('roles')->where('name', $papel)->where('guard_name', 'web')->value('id')
            ?: DB::table('roles')->insertGetId(['name' => $papel, 'guard_name' => 'web', 'business_id' => self::BIZ]);
        foreach (self::PERMISSOES_CONSULTA as $nome) {
            $permId = DB::table('permissions')->where('name', $nome)->where('guard_name', 'web')->value('id')
                ?: DB::table('permissions')->insertGetId(['name' => $nome, 'guard_name' => 'web']);
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permId, 'role_id' => $roleId]);
        }
        DB::table('model_has_roles')->insertOrIgnore([
            'role_id' => $roleId, 'model_type' => \App\User::class, 'model_id' => self::USER_SO_CONSULTA,
        ]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** T25: a OS foi liberada sem lona; depois a compra da lona entrou no estoque. */
    private function osEsperandoLona(): void
    {
        $processo = 'Modules\\Producao\\Services\\ProcessoDaOrdem';
        if (! class_exists($processo) || ! Schema::hasTable('pcp_consumos') || ! Schema::hasTable('mfg_recipes')
            || DB::table('products')->where('business_id', self::BIZ)->where('sku', 'UX-0024')->exists()) {
            return;
        }
        $local = (int) DB::table('business_locations')->where('business_id', self::BIZ)->orderBy('id')->value('id');
        [$lona, $vLona] = $this->produto('UX-0023', 'Lona frontlit 440 g UX98', 10.00, true, $local);
        [$fachada, $vFachada] = $this->produto('UX-0024', 'Fachada em lona UX98', 400.00, false, $local);
        $receita = DB::table('mfg_recipes')->insertGetId(['product_id' => $fachada, 'variation_id' => $vFachada,
            'total_quantity' => 1, 'final_price' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('mfg_recipe_ingredients')->insert(['mfg_recipe_id' => $receita, 'variation_id' => $vLona, 'quantity' => 6,
            'created_at' => now(), 'updated_at' => now()]);

        // A chave da empresa que segura a OS sem material (UC-PCAGM-01/02), como a gráfica liga em Fluxos.
        $ajustes = json_decode((string) DB::table('business')->where('id', self::BIZ)->value('common_settings'), true) ?: [];
        DB::table('business')->where('id', self::BIZ)->update([
            'common_settings' => json_encode([\Modules\Producao\Services\FaltaDeMaterialDaOs::CHAVE => 1] + $ajustes),
        ]);

        $cliente = $this->contato('UX-CO0023', 'Mercado Bom Preço Fictício UX98', 'customer');
        $venda = $this->transacao('sell', 'final', $local, $cliente, 800.00, ['invoice_no' => 'UX-VENDA-T25', 'dias' => 3]);
        $linha = DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $venda, 'product_id' => $fachada,
            'variation_id' => $vFachada, 'quantity' => 2, 'unit_price_before_discount' => 400, 'unit_price' => 400,
            'unit_price_inc_tax' => 400, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);

        app($processo)->garantir(self::BIZ);
        /** @var \App\User $user */
        $user = \App\User::query()->findOrFail(self::USER);
        $user->assignRole('producao.liberar#' . self::BIZ);
        $ordem = \Modules\Producao\Entities\Ordem::class;
        // SUPERADMIN: fixture do tenant 98, gravada fora de requisição (sem sessão para o escopo).
        $posto = \Modules\Producao\Entities\Posto::withoutGlobalScopes()->create(['business_id' => self::BIZ, 'codigo' => 'UX-LONA',
            'nome' => 'Impressão de lona', 'tipo_custo' => 'pessoa', 'custo_hora' => '45.00']);
        // SUPERADMIN: idem.
        $op = $ordem::withoutGlobalScopes()->create(['business_id' => self::BIZ, 'transaction_id' => $venda,
            'transaction_sell_line_id' => $linha, 'product_id' => $fachada, 'variation_id' => $vFachada, 'quantidade' => '2.0000',
            'current_stage_id' => app($processo)->etapaInicial(self::BIZ)->id]);
        // SUPERADMIN: idem.
        \Modules\Producao\Entities\Programacao::withoutGlobalScopes()->create(['business_id' => self::BIZ, 'os_tipo' => $ordem::OS_TIPO,
            'os_id' => $op->id, 'posto_id' => $posto->id, 'bloco' => 1, 'trilha' => 0, 'nome' => 'Impressão da lona',
            'user_id' => self::USER, 'inicio_previsto' => now(), 'fim_previsto' => now()->addHours(2), 'status' => 'pendente',
            'created_by' => self::USER]);
        // Sem lona no estoque: liberar leva a OS para Aguardando material pelo motor (FSM), nunca por UPDATE.
        app(\Modules\Producao\Services\SituacaoDaOrdem::class)->liberar(self::BIZ, (int) $op->id, $user);

        // A compra chega (o que a T13 mede na tela) e o saldo sobe pelo caminho do núcleo.
        $fornecedor = (int) DB::table('contacts')->where('business_id', self::BIZ)->where('contact_id', 'UX-FO0001')->value('id');
        $compra = $this->transacao('purchase', 'received', $local, $fornecedor, 200.00, ['ref_no' => 'UX-COMPRA-T25', 'dias' => 0]);
        DB::table('purchase_lines')->insert(['transaction_id' => $compra, 'product_id' => $lona, 'variation_id' => $vLona,
            'quantity' => 20, 'quantity_returned' => 0, 'pp_without_discount' => 10, 'purchase_price' => 10,
            'purchase_price_inc_tax' => 10, 'item_tax' => 0, 'lot_number' => 'ROLO-UX98', 'created_at' => now(), 'updated_at' => now()]);
        app(\App\Utils\ProductUtil::class)->updateProductQuantity($local, $lona, $vLona, 20, 0, null, false);
    }

    /** T26: OS da gráfica entregue e já faturada pelo serviço real (OsViraVenda), com a instalação como serviço. */
    private function osEntregueComInstalacao(): void
    {
        if (! class_exists(\Modules\ComunicacaoVisual\Services\OsViraVenda::class) || ! Schema::hasColumn('comvis_os', 'transaction_id')
            || ! Schema::hasTable('nfse_provider_configs') || ! Schema::hasTable('nfe_naturezas_produto')
            || DB::table('contacts')->where('business_id', self::BIZ)->where('contact_id', 'UX-CO0024')->exists()) {
            return;
        }
        /** @var \App\User $user */
        $user = \App\User::query()->findOrFail(self::USER);
        $cliente = $this->contato('UX-CO0024', 'Ótica Boa Vista Fictícia UX98', 'customer');

        // Homologação e sem certificado: o "Emitir" fica travado; a tarefa para na prévia.
        if (! DB::table('nfse_provider_configs')->where('business_id', self::BIZ)->exists()) {
            DB::table('nfse_provider_configs')->insert(['business_id' => self::BIZ, 'provider' => 'sn_nfse_federal',
                'municipio_codigo_ibge' => '4218707', 'serie_default' => 'RPS', 'lc116_codigo_default' => '24.01',
                'aliquota_iss' => 0.0300, 'ambiente' => 'homologacao', 'created_at' => now(), 'updated_at' => now()]);
        }

        // Ligado só dentro desta gravação: a empresa real decide se fatura a OS (config do módulo).
        $antes = config('comunicacao-visual.faturamento.ligado');
        config(['comunicacao-visual.faturamento.ligado' => true]);
        // O db:seed roda sem `guarded`; com ele a venda ignora campo que a tabela não tem, como na aplicação.
        Model::reguard();
        try {
            $produtos = collect(app(\Modules\ComunicacaoVisual\Services\ProdutosDoFaturamento::class)->garantir(self::BIZ))->keyBy('papel');
            $natureza = app(\Modules\NfeBrasil\Services\Tributacao\NaturezaFiscalService::class);
            $natureza->decidir(self::BIZ, (int) $produtos['material']['product_id'], 'mercadoria', null, 'Fixture UX98', $user);
            $natureza->decidir(self::BIZ, (int) $produtos['servico']['product_id'], 'servico', '24.01', 'Fixture UX98', $user);

            $calculado = app(\Modules\ComunicacaoVisual\Services\OrcamentoCalculator::class)->calcular([
                'contato_id' => $cliente, 'data_emissao' => now()->toDateString(), 'desconto' => 0, 'extras' => 0,
                'custo_instalacao' => 350, 'custo_entrega' => 0,
                'itens' => [['descricao' => 'Painel de fachada UX98', 'largura_m' => 5, 'altura_m' => 2, 'quantidade' => 1, 'preco_unitario_m2' => 65]],
            ]);
            $orc = app(\Modules\ComunicacaoVisual\Services\OrcamentoGravador::class)->gravar(self::BIZ, $calculado, 'enviado');
            [$os] = app(\Modules\ComunicacaoVisual\Services\OrcamentoViraOs::class)->aprovar(self::BIZ, (int) $orc->id, self::USER);
            $os->forceFill(['status_etapa' => 'concluida', 'data_conclusao' => now()->toDateString()])->saveQuietly();
            [$venda] = app(\Modules\ComunicacaoVisual\Services\OsViraVenda::class)->faturar(self::BIZ, (int) $os->id, self::USER);
            DB::table('transactions')->where('business_id', self::BIZ)->where('id', $venda)->update(['invoice_no' => 'UX-VENDA-T26']);
        } finally {
            Model::unguard();
            config(['comunicacao-visual.faturamento.ligado' => $antes]);
        }
    }

    /** @return array{0:int, 1:int} produto e variação */
    private function produto(string $sku, string $nome, float $preco, bool $controlaEstoque, int $local): array
    {
        $pid = (int) DB::table('products')->insertGetId(['name' => $nome, 'business_id' => self::BIZ, 'type' => 'single',
            'unit_id' => DB::table('units')->where('business_id', self::BIZ)->orderBy('id')->value('id'), 'sku' => $sku,
            'enable_stock' => $controlaEstoque ? 1 : 0, 'alert_quantity' => 0, 'tax_type' => 'exclusive', 'barcode_type' => 'C128',
            'created_by' => self::USER, 'created_at' => now(), 'updated_at' => now()]);
        $grupo = DB::table('product_variations')->insertGetId(['product_id' => $pid, 'name' => 'DUMMY', 'is_dummy' => 1,
            'created_at' => now(), 'updated_at' => now()]);
        $vid = (int) DB::table('variations')->insertGetId(['name' => 'DUMMY', 'product_id' => $pid, 'sub_sku' => $sku,
            'product_variation_id' => $grupo, 'default_purchase_price' => 10, 'dpp_inc_tax' => 10, 'profit_percent' => 0,
            'default_sell_price' => $preco, 'sell_price_inc_tax' => $preco, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_locations')->insertOrIgnore(['product_id' => $pid, 'location_id' => $local]);

        return [$pid, $vid];
    }

    private function contato(string $codigo, string $nome, string $tipo): int
    {
        return (int) (DB::table('contacts')->where('business_id', self::BIZ)->where('contact_id', $codigo)->value('id')
            ?: DB::table('contacts')->insertGetId(['business_id' => self::BIZ, 'type' => $tipo, 'name' => $nome, 'contact_id' => $codigo,
                'mobile' => '', 'created_by' => self::USER, 'created_at' => now(), 'updated_at' => now()]));
    }

    /** @param array{dias:int, invoice_no?:string, ref_no?:string} $extra */
    private function transacao(string $tipo, string $status, int $local, int $contato, float $total, array $extra): int
    {
        $data = now()->subDays($extra['dias']);
        unset($extra['dias']);

        return (int) DB::table('transactions')->insertGetId($extra + ['business_id' => self::BIZ, 'location_id' => $local, 'type' => $tipo,
            'status' => $status, 'payment_status' => 'due', 'contact_id' => $contato, 'transaction_date' => $data,
            'total_before_tax' => $total, 'final_total' => $total, 'essentials_duration' => 0, 'created_by' => self::USER,
            'created_at' => $data, 'updated_at' => $data]);
    }
}
