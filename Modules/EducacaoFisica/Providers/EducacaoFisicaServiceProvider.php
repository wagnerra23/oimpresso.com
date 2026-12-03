<?php

namespace Modules\EducacaoFisica\Providers;

use Illuminate\Support\ServiceProvider;

class EducacaoFisicaServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'educacaofisica');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'educacaofisica');
        // ADR 0461 lote 7: tabelas ef_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
