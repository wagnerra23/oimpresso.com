<?php

namespace Database\Seeders;

use App\Services\Loja\RegrasDaLoja;
use App\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * Loja fictícia 88 com "Vender sem internet" ligada, para e2e/venda-sem-internet.spec.ts: uma peça de 80,00 com saldo 10
 * e o caixa aberto com 100,00. Empresa própria: a conta do teste (uma venda, saldo 9, caixa 180,00) não depende de outro.
 *
 * Só na lane e2e-gate, nunca em produção. Nomes e valores inventados. Idempotente pela empresa.
 */
class VisregVendaSemInternetSeeder extends Seeder
{
    public const BIZ = 88;

    public const USER = 88001;

    private const NOME = 'Loja Sem Internet (fictícia)';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class.': seeder de fixture NAO roda em producao.');
        }
        $dona = DB::table('business')->where('id', self::BIZ)->value('name');
        if ($dona === self::NOME) {
            return;
        }
        if ($dona !== null) { // calado, o teste de tela abriria a empresa de outro
            throw new RuntimeException(static::class.': a empresa '.self::BIZ.' já é de outro seeder.');
        }
        // Empresa e dono apontam um para o outro: a trava de FK sai só aqui.
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            DB::table('business')->insert(['id' => self::BIZ, 'name' => self::NOME, 'currency_id' => DB::table('currencies')->min('id') ?: 1, 'owner_id' => self::USER,
                'time_zone' => 'America/Sao_Paulo', 'date_format' => 'd/m/Y', 'time_format' => 24]);
            DB::table('users')->insert(['id' => self::USER, 'user_type' => 'user', 'surname' => '', 'first_name' => 'Caixa', 'last_name' => 'Modelo', 'username' => 'visreg_sem_internet',
                'email' => 'visreg-sem-internet@example.test', 'password' => Hash::make(bin2hex(random_bytes(12))), 'language' => 'pt', 'business_id' => self::BIZ, 'status' => 'active', 'allow_login' => 1]);
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
        $papel = Role::firstOrCreate(['name' => 'Admin#'.self::BIZ, 'guard_name' => 'web'], ['business_id' => self::BIZ]);
        User::findOrFail(self::USER)->assignRole($papel);
        DB::table('contacts')->insert(['business_id' => self::BIZ, 'type' => 'customer', 'name' => 'Consumidor final', 'contact_id' => 'VSI-0001', 'mobile' => '', 'created_by' => self::USER, 'is_default' => 1]);

        $loja = EstoqueFixture::locationId(self::BIZ);
        CaixaDaLoja::peca(self::BIZ, ['P'], 80.0, [$loja => 10.0]);
        DB::table('products')->where('business_id', self::BIZ)->update(['name' => 'Blusa Offline']);
        $agora = ['created_at' => now()->subHour(), 'updated_at' => now()->subHour()];
        $turno = DB::table('cash_registers')->insertGetId(['business_id' => self::BIZ, 'location_id' => $loja, 'user_id' => self::USER, 'status' => 'open'] + $agora);
        DB::table('cash_register_transactions')->insert(['cash_register_id' => $turno, 'amount' => 100, 'pay_method' => 'cash', 'type' => 'credit', 'transaction_type' => 'initial'] + $agora);
        app(RegrasDaLoja::class)->definir(self::BIZ, 'venda_sem_internet', true);
    }
}
