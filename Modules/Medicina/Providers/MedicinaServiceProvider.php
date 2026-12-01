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
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
