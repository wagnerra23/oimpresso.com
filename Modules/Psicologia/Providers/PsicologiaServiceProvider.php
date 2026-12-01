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
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}