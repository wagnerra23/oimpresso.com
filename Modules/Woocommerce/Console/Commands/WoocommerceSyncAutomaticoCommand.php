<?php

declare(strict_types=1);

namespace Modules\Woocommerce\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Mostra ou desliga a sincronização automática da loja de uma empresa (`enable_auto_sync`).
 *
 * É o mesmo campo do interruptor da tela de configuração, para quando não há login na empresa.
 * Só ele muda: endereço, chaves e segredos dos webhooks ficam como estão, e religar pela tela volta
 * ao que era. Sem --desligar, só mostra. Ligar não existe aqui: isso é da empresa, na tela dela.
 */
class WoocommerceSyncAutomaticoCommand extends Command
{
    protected $signature = 'woocommerce:sync-automatico
        {empresa : id da empresa}
        {--desligar : Desliga a sincronização automática}';

    protected $description = 'Mostra ou desliga a sincronização automática da loja WooCommerce de uma empresa';

    public function handle(): int
    {
        $id = (int) $this->argument('empresa');

        return DB::transaction(function () use ($id): int {
            $empresa = DB::table('business')->where('id', $id)->lockForUpdate()->first(['woocommerce_api_settings']);
            if ($empresa === null) {
                $this->error('Empresa não encontrada.');

                return self::FAILURE;
            }
            $config = json_decode((string) $empresa->woocommerce_api_settings, true);
            if (! is_array($config)) {
                $this->info("Empresa {$id}: sem integração configurada. Nada a mudar.");

                return self::SUCCESS;
            }
            $antes = ! empty($config['enable_auto_sync']);

            if ($antes && $this->option('desligar')) {
                // A tela também tira o campo quando o interruptor fica desligado.
                unset($config['enable_auto_sync']);
                DB::table('business')->where('id', $id)->update(['woocommerce_api_settings' => json_encode($config)]);
                Log::info('[woocommerce.sync_automatico] desligado', ['business_id' => $id]);
                $this->info("Empresa {$id}: sincronização automática ligada → desligada.");

                return self::SUCCESS;
            }
            $this->info("Empresa {$id}: sincronização automática ".($antes ? 'ligada' : 'desligada').'.');

            return self::SUCCESS;
        });
    }
}
