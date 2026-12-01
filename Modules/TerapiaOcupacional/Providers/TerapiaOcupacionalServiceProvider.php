<?php

namespace Modules\TerapiaOcupacional\Providers;

use Illuminate\Support\ServiceProvider;

class TerapiaOcupacionalServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'terapiaocupacional');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'terapiaocupacional');
        // ADR 0461 lote 8: tabelas to_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}