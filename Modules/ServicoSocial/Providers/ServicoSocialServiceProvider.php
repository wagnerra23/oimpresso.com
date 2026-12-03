<?php

namespace Modules\ServicoSocial\Providers;

use Illuminate\Support\ServiceProvider;

class ServicoSocialServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'servicosocial');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'servicosocial');
        // ADR 0461 lote 5: tabelas ss_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        // ADR 0472 (US-LC-018): documento deste módulo assinado pelo serviço único da linha de cuidado.
        $this->callAfterResolving(\Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis::class, static fn (\Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis $alvos) => $alvos->registrar('servicosocial-laudo', \Modules\ServicoSocial\Services\LaudoAssinavel::class));
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
