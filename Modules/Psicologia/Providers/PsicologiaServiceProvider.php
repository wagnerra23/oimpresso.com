<?php

namespace Modules\Psicologia\Providers;

use Illuminate\Support\ServiceProvider;

class PsicologiaServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'psicologia');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'psicologia');
        // ADR 0461 lote 3: tabelas psi_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        // US-PSI-005: documentos da Res. CFP 06/2019 assinam pelo serviço único da linha (ADR 0472).
        $this->callAfterResolving(\Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis::class, static fn (\Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis $alvos) => $alvos->registrar(\Modules\Psicologia\Services\DocumentoPsicologicoAssinavel::ALVO, \Modules\Psicologia\Services\DocumentoPsicologicoAssinavel::class));
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}