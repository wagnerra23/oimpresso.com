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
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}