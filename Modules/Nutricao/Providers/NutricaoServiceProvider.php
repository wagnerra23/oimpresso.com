<?php

namespace Modules\Nutricao\Providers;

use Illuminate\Support\ServiceProvider;

class NutricaoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'nutricao');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'nutricao');
        // ADR 0461 lote 4: tabelas nut_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        // ADR 0472 (US-LC-018): documento deste módulo assinado pelo serviço único da linha de cuidado.
        $this->callAfterResolving(\Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis::class, static fn (\Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis $alvos) => $alvos->registrar('nutricao-registro', \Modules\Nutricao\Services\RegistroAssinavel::class));
        // US-NUT-006: prescrição de suplementos (Res. CFN 656/2020) pelo mesmo serviço.
        $this->callAfterResolving(\Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis::class, static fn (\Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis $alvos) => $alvos->registrar(\Modules\Nutricao\Services\PrescricaoAssinavel::ALVO, \Modules\Nutricao\Services\PrescricaoAssinavel::class));
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}