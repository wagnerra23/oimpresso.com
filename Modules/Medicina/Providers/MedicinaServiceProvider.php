<?php

namespace Modules\Medicina\Providers;

use Illuminate\Support\ServiceProvider;

class MedicinaServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'medicina');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'medicina');
        // ADR 0461 lote 2: tabelas med_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        // ADR 0472 (US-LC-018): documento deste módulo assinado pelo serviço único da linha de cuidado.
        $this->callAfterResolving(\Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis::class, static fn (\Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis $alvos) => $alvos->registrar('medicina-registro', \Modules\Medicina\Services\RegistroAssinavel::class));
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
