<?php

namespace Database\Seeders;

use App\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * Empresa fictícia 91 com contratos de mensalidade, para e2e/mensalidade-telas.spec.ts: contrato em dia, em teste,
 * em atraso, com reajuste chegando e com fim marcado. Empresa própria, para não mudar a lista dos outros testes.
 *
 * Só na lane e2e-gate, nunca em produção. Nomes e preços inventados. Idempotente pela empresa.
 */
class VisregMensalidadeSeeder extends Seeder
{
    public const BIZ = 91;

    public const USER = 91001;

    private const NOME = 'Assinaturas Modelo (fictícia)';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class.': seeder de fixture NAO roda em producao.');
        }
        if (! FuncoesDaMensalidade::esquemaPronto()) {
            return;
        }
        $nome = DB::table('business')->where('id', self::BIZ)->value('name');
        if ($nome !== null) {
            if ($nome !== self::NOME) {
                throw new RuntimeException('A empresa '.self::BIZ.' já é de outro seeder: escolha outro número.');
            }

            return;
        }
        $this->empresa();
        // Bloqueio é só da empresa que cobra as licenças; a IA fica fora das fotos.
        app(FuncoesDaMensalidade::class)->definir(self::BIZ, array_fill_keys(array_diff(array_keys(FuncoesDaMensalidade::CATALOGO), ['bloqueio', 'ia']), true));

        $agora = ['business_id' => self::BIZ, 'created_at' => now(), 'updated_at' => now()];
        $planos = [];
        foreach ([['Básico', '149.90', 'monthly'], ['Completo', '389.00', 'monthly'], ['Completo anual', '3990.00', 'yearly']] as $k => [$nome, $valor, $ciclo]) {
            $planos[] = (int) DB::table('rb_plans')->insertGetId($agora + ['name' => $nome, 'slug' => "visreg-{$k}", 'valor' => $valor, 'ciclo' => $ciclo, 'ativo' => 1]);
        }
        $dia = fn (int $d) => today()->addDays($d)->toDateString();
        $contratos = [
            ['Gráfica Exemplo', 1, ['licencas_contratadas' => 5, 'reajuste_indice' => 'ipca', 'reajuste_em' => $dia(12)], [[-40, 'paid'], [-10, 'paid'], [20, 'open']]],
            ['Oficina Amostra', 0, ['vigencia_fim' => $dia(18), 'renovacao' => 'automatica', 'vigencia_meses' => 12], [[-35, 'paid'], [-5, 'open']]],
            ['Loja Modelo', 0, [], [[-65, 'open'], [-35, 'open'], [-5, 'open']]],
            ['Clínica Fictícia', 1, ['status' => 'trialing', 'trial_ends_at' => $dia(6)], []],
            ['Padaria de Teste', 2, ['cancelar_em' => $dia(25), 'churn_reason' => 'preco'], [[-120, 'paid']]],
        ];
        foreach ($contratos as $k => [$nome, $plano, $extra, $faturas]) {
            $cliente = (int) DB::table('contacts')->insertGetId($agora + ['type' => 'customer', 'name' => $nome, 'mobile' => '', 'contact_id' => "VRM{$k}", 'created_by' => self::USER]);
            $contrato = (int) DB::table('rb_subscriptions')->insertGetId($extra + $agora + ['id' => 91101 + $k, 'contact_id' => $cliente, 'plan_id' => $planos[$plano], 'status' => 'active', 'payment_method' => 'boleto',
                'start_date' => $dia(-200), 'next_due_date' => $dia(20 + $k), 'billing_anchor_date' => $dia(-200), 'metadata' => '{}']);
            foreach ($faturas as $n => [$quando, $situacao]) {
                DB::table('rb_invoices')->insert($agora + ['subscription_id' => $contrato, 'contact_id' => $cliente, 'numero_documento' => "FIC-{$k}{$n}", 'valor' => DB::table('rb_plans')->where('id', $planos[$plano])->value('valor'),
                    'status' => $situacao, 'vencimento' => $dia($quando), 'metadata' => '{}']);
            }
        }
        DB::table('rb_lancamentos')->insert($agora + ['subscription_id' => 91101, 'tipo' => 'item', 'descricao' => 'Módulo de produção', 'valor_centavos' => 4990]);
    }

    private function empresa(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            DB::table('business')->insert(['id' => self::BIZ, 'name' => self::NOME, 'currency_id' => DB::table('currencies')->min('id') ?: 1, 'owner_id' => self::USER, 'time_zone' => 'America/Sao_Paulo']);
            DB::table('users')->insert(['id' => self::USER, 'user_type' => 'user', 'surname' => '', 'first_name' => 'Dona', 'last_name' => 'Modelo', 'username' => 'visreg_mensalidade', 'email' => 'visreg-mensalidade@example.test',
                'password' => Hash::make(bin2hex(random_bytes(12))), 'language' => 'pt', 'business_id' => self::BIZ, 'status' => 'active', 'allow_login' => 1]);
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
        \Tests\Support\EstoqueFixture::locationId(self::BIZ);
        $papel = Role::firstOrCreate(['name' => 'Admin#'.self::BIZ, 'guard_name' => 'web'], ['business_id' => self::BIZ]);
        User::findOrFail(self::USER)->assignRole($papel);
        if (! Schema::hasTable('subscriptions') || ! Schema::hasTable('packages')) {
            return;
        }
        $pacote = DB::table('packages')->insertGetId(['name' => 'Modelo mensalidade (visreg)', 'description' => 'Fictício', 'location_count' => 0, 'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0, 'interval' => 'years', 'interval_count' => 1,
            'trial_days' => 0, 'price' => 0, 'created_by' => self::USER, 'sort_order' => 999, 'is_active' => 1, 'is_private' => 1, 'custom_permissions' => '[]', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('subscriptions')->insert(['business_id' => self::BIZ, 'package_id' => $pacote, 'start_date' => today()->subMonth()->toDateString(), 'end_date' => today()->addYear()->toDateString(), 'trial_end_date' => today()->subMonth()->toDateString(),
            'package_price' => 0, 'package_details' => json_encode(['name' => 'Modelo', 'location_count' => 0, 'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0, 'recurringbilling_module' => 1]), 'created_id' => self::USER, 'paid_via' => 'offline', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
    }
}
