<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Permission\Models\Permission;

/**
 * Fixture do E2E C1-12 (cadastro VivaFibro, PR C1 · ADR 0476). Só fora de produção.
 *
 * Garante o pacote Associações (preço 0: a cobrança é no RecurringBilling) e as permissões que o
 * cadastro padrão de empresa dá ao papel Caixa. A empresa vendedora vem do .env do job
 * (VIVAFIBRO_EMPRESA_VENDEDORA=1, o tenant do E2E). Nenhuma cobrança real: sem credencial de
 * gateway, a assinatura só nasce em teste.
 */
class VisregVivaFibroCadastroSeeder extends Seeder
{
    public function run(): void
    {
        // ALLOWLIST (como o bloco de rotas de teste de routes/web.php): produção é APP_ENV=live, e
        // isProduction() só reconhece 'production' — denylist deixaria a fixture rodar em produção.
        if (! app()->environment(['local', 'testing', 'staging'])) {
            throw new RuntimeException(static::class.': seeder de fixture so roda em local/testing/staging (APP_ENV='.app()->environment().').');
        }
        if (! Schema::hasTable('vivafibro_aceites')) {
            $this->command?->info('Cadastro VivaFibro ausente: sem fixture.');

            return;
        }
        foreach (['sell.view', 'sell.create', 'sell.update', 'sell.delete', 'access_all_locations', 'view_cash_register', 'close_cash_register'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $existe = DB::table('packages')->where('is_active', 1)->whereNull('deleted_at')->get(['custom_permissions'])
            ->contains(fn ($p) => ! empty((json_decode((string) $p->custom_permissions, true) ?: [])['associacoes_module']));
        if (! $existe) {
            DB::table('packages')->insert([
                'name' => 'VivaFibro Associações (E2E)', 'description' => 'fixture E2E', 'location_count' => 0,
                'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0, 'interval' => 'years',
                'interval_count' => 99, 'trial_days' => 0, 'price' => 0, 'created_by' => 1, 'is_active' => 1,
                'custom_permissions' => json_encode(['associacoes_module' => '1']),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->command?->info('Fixture VivaFibro cadastro pronta.');
    }
}
