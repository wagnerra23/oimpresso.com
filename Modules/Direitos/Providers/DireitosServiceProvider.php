<?php

namespace Modules\Direitos\Providers;

use Illuminate\Support\ServiceProvider;

class DireitosServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'direitos');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'direitos');
        $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'direitos');
        // ADR 0461 lote D1: tabelas dr_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
