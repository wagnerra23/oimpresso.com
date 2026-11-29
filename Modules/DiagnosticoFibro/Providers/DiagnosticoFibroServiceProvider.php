<?php

namespace Modules\DiagnosticoFibro\Providers;

use Illuminate\Support\ServiceProvider;

class DiagnosticoFibroServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/config.php', 'diagnosticofibro');
        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'diagnosticofibro');
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
