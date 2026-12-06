<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Database\Seeders\MaterialSeeder;
use RuntimeException;

/**
 * Dados das 6 tarefas reais do teste de usabilidade (e2e/usabilidade-tarefas.spec.ts).
 *
 * TENANT FICTÍCIO 98 (ADR 0358 — nunca biz=4). A empresa, o local e o admin (user 98, papel
 * `Admin#98`) vêm do VisregEmptyTenantSeeder, chamado aqui primeiro. Este seeder só acrescenta o
 * que as tarefas precisam e que não existe num tenant vazio:
 *
 *   T1 · venda de balcão  → consumidor final + 3 produtos de vestuário sem controle de estoque
 *   T2 · baixa de recebível → cliente fictício com 1 título a receber em aberto + 1 conta bancária
 *   T4 · orçamento de banner → catálogo de materiais (MaterialSeeder, inclui "Lona Front 280g")
 *   T3/T5/T6 · nascem pela própria tela (veículo, OS, cliente; T6 lê a venda que a T1 grava)
 *
 * Só roda na lane e2e-gate. NÃO entra no visual-regression: lá o biz=98 é o tenant VAZIO das
 * baselines de estado vazio, e estes dados mudariam as fotos.
 *
 * Datas: o vencimento é o 1º dia do mês corrente, porque a Visão Unificada do Financeiro abre no
 * mês corrente. Aqui não há baseline de pixel para apodrecer (é medição de tarefa, não foto).
 *
 * IDEMPOTENTE pelas chaves de negócio (sku, contact_id, numero do título, nome da conta).
 */
class VisregUsabilidadeTarefasSeeder extends Seeder
{
    public const BIZ = VisregEmptyTenantSeeder::BIZ_EMPTY;

    public const USER = VisregEmptyTenantSeeder::USER_EMPTY;

    /** Produtos de vestuário da loja fictícia (preço de venda em reais, valores fictícios). */
    private const PRODUTOS = [
        ['sku' => 'UX-0001', 'nome' => 'Camiseta Básica Algodão', 'preco' => 59.90],
        ['sku' => 'UX-0002', 'nome' => 'Calça Jeans Reta', 'preco' => 149.90],
        ['sku' => 'UX-0003', 'nome' => 'Jaqueta Corta-Vento', 'preco' => 199.90],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class . ': seeder de fixture NAO roda em producao (APP_ENV=production).');
        }

        $this->call(VisregEmptyTenantSeeder::class);

        $this->consumidorFinal();
        $unidade = $this->unidade();
        foreach (self::PRODUTOS as $p) {
            $this->produto($p['sku'], $p['nome'], $p['preco'], $unidade);
        }
        $clienteId = $this->clienteDevedor();
        $this->tituloAReceber($clienteId);
        $this->contaBancaria();

        if (class_exists(MaterialSeeder::class) && DB::getSchemaBuilder()->hasTable('comvis_materiais')) {
            (new MaterialSeeder())->run(self::BIZ);
        }
    }

    private function consumidorFinal(): void
    {
        if (DB::table('contacts')->where('business_id', self::BIZ)->where('is_default', 1)->exists()) {
            return;
        }
        DB::table('contacts')->insert([
            'business_id' => self::BIZ,
            'type' => 'customer',
            'name' => 'Walk-In Customer',
            'contact_id' => 'UX-CO0001',
            'mobile' => '',
            'created_by' => self::USER,
            'is_default' => 1,
            'is_customer' => 1,
        ]);
    }

    private function unidade(): int
    {
        $id = DB::table('units')->where('business_id', self::BIZ)->value('id');

        return (int) ($id ?: DB::table('units')->insertGetId([
            'business_id' => self::BIZ, 'actual_name' => 'Peça', 'short_name' => 'Pç',
            'allow_decimal' => 0, 'created_by' => self::USER,
        ]));
    }

    /** Mesma estrutura do VisregTenantSeeder::ensureProduct (single, sem estoque, com local). */
    private function produto(string $sku, string $nome, float $preco, int $unidade): void
    {
        if (DB::table('products')->where('business_id', self::BIZ)->where('sku', $sku)->exists()) {
            return;
        }
        $productId = DB::table('products')->insertGetId([
            'name' => $nome, 'business_id' => self::BIZ, 'type' => 'single',
            'unit_id' => $unidade, 'sku' => $sku, 'barcode_type' => 'C128',
            'enable_stock' => 0, 'not_for_selling' => 0, 'is_inactive' => 0,
            'tax_type' => 'exclusive', 'created_by' => self::USER,
        ]);
        $pvId = DB::table('product_variations')->insertGetId([
            'product_id' => $productId, 'name' => 'DUMMY', 'is_dummy' => 1,
        ]);
        DB::table('variations')->insert([
            'name' => 'DUMMY', 'product_id' => $productId, 'product_variation_id' => $pvId,
            'sub_sku' => $sku,
            'default_purchase_price' => round($preco / 2, 2), 'dpp_inc_tax' => round($preco / 2, 2),
            'profit_percent' => 100,
            'default_sell_price' => $preco, 'sell_price_inc_tax' => $preco,
        ]);
        DB::table('product_locations')->insert([
            'product_id' => $productId, 'location_id' => VisregEmptyTenantSeeder::BIZ_EMPTY,
        ]);
    }

    private function clienteDevedor(): int
    {
        $id = DB::table('contacts')->where('business_id', self::BIZ)->where('contact_id', 'UX-CO0002')->value('id');
        if ($id) {
            return (int) $id;
        }

        return (int) DB::table('contacts')->insertGetId([
            'business_id' => self::BIZ,
            'type' => 'customer',
            'name' => 'Marina Fictícia Devedora',
            'contact_id' => 'UX-CO0002',
            'mobile' => '',
            'created_by' => self::USER,
            'is_default' => 0,
            // Papel "Cliente" (ADR 0188): sem ele a aba Clientes não lista o contato.
            'is_customer' => 1,
        ]);
    }

    private function tituloAReceber(int $clienteId): void
    {
        if (DB::table('fin_titulos')->where('business_id', self::BIZ)->where('numero', 'UX-REC-001')->exists()) {
            return;
        }
        $venc = now()->startOfMonth()->toDateString();
        DB::table('fin_titulos')->insert([
            'business_id' => self::BIZ,
            'numero' => 'UX-REC-001',
            'tipo' => 'receber',
            'status' => 'aberto',
            'cliente_id' => $clienteId,
            'cliente_descricao' => 'Marina Fictícia Devedora',
            'valor_total' => 320.00,
            'valor_aberto' => 320.00,
            'moeda' => 'BRL',
            'emissao' => $venc,
            'vencimento' => $venc,
            'competencia_mes' => substr($venc, 0, 7),
            'origem' => 'manual',
            'parcela_numero' => 1,
            'parcela_total' => 1,
            'created_by' => self::USER,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** A baixa (FinBaixaSheet) exige uma conta de destino: sem ela o botão Confirmar fica desligado. */
    private function contaBancaria(): void
    {
        if (DB::table('accounts')->where('business_id', self::BIZ)->where('name', 'Conta Loja UX')->exists()) {
            return;
        }
        $accountId = DB::table('accounts')->insertGetId([
            'business_id' => self::BIZ,
            'name' => 'Conta Loja UX',
            'account_number' => '0001-UX',
            'created_by' => self::USER,
            'is_closed' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('fin_contas_bancarias')->insert([
            'business_id' => self::BIZ,
            'account_id' => $accountId,
            'banco_codigo' => '999',
            'agencia' => '0001',
            'carteira' => '1',
            // Documento do beneficiário: zeros montados em runtime (fictício; nenhum literal de CNPJ no código).
            'beneficiario_documento' => str_repeat('0', 14),
            'beneficiario_razao_social' => 'Loja Fictícia UX',
            'ativo_para_boleto' => 0,
            'tipo_conta' => 'corrente',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
