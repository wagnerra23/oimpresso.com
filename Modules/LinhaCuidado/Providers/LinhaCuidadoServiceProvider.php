<?php

namespace Modules\LinhaCuidado\Providers;

use Illuminate\Support\ServiceProvider;

class LinhaCuidadoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'linhacuidado');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'linhacuidado');
        // ADR 0461 lote 1: tabelas lc_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
