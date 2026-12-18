<?php

declare(strict_types=1);

namespace App\Console\Commands\FeatureFlag;

use App\Services\GrowthBookAdminService;
use Illuminate\Console\Command;
use Throwable;

/**
 * `php artisan flag:default <key> --value=true|false [--clear-cache]`
 *
 * Muda o PADRÃO da feature: o valor de quem não tem regra `biz-{N}`, inclusive empresa
 * criada depois. Diferente de `flag:set` (regra de UMA empresa) e de `flag:env-toggle`
 * (mata-switch do environment). As regras por empresa continuam valendo por cima do
 * padrão: uma regra `biz-4 = false` segue desligando a empresa 4.
 *
 * Auditado em `feature_flag_audits` (action `default_value_change`).
 */
class FlagDefaultCommand extends Command
{
    protected $signature = 'flag:default
        {key : Feature key (ex: useV2ComprasPedidos)}
        {--value= : true|false — novo padrão da feature}
        {--clear-cache : Limpa cache local Laravel pós-mudança}';

    protected $description = 'Muda o padrão (defaultValue) de uma feature flag, com auditoria';

    public function handle(GrowthBookAdminService $service): int
    {
        $key = (string) $this->argument('key');
        $raw = $this->option('value');

        if ($raw === null || ! in_array(strtolower((string) $raw), ['true', 'false', '1', '0', 'on', 'off'], true)) {
            $this->error('--value=true|false é obrigatório.');
            return self::FAILURE;
        }

        if (! $service->isConfigured()) {
            $this->error('GrowthBookAdminService não configurado.');
            return self::FAILURE;
        }

        $value = in_array(strtolower((string) $raw), ['true', '1', 'on'], true);

        try {
            $service->setDefaultValue($key, $value);
        } catch (Throwable $e) {
            $this->error('Falha: ' . $e->getMessage());
            return self::FAILURE;
        }

        $this->info("✓ Padrão de '{$key}' → " . ($value ? 'true' : 'false') . '.');

        if ($this->option('clear-cache')) {
            $service->clearLocalCache();
            $this->info('✓ Cache local Laravel limpo (FeatureFlagService).');
        }

        return self::SUCCESS;
    }
}
