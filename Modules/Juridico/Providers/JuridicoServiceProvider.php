<?php

namespace Modules\Juridico\Providers;

use Illuminate\Support\ServiceProvider;

class JuridicoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'juridico');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'juridico');
        // ADR 0461 lote J1: tabelas jr_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
