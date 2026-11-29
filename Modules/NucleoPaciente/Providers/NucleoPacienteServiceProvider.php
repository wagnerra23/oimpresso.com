<?php

namespace Modules\NucleoPaciente\Providers;

use Illuminate\Support\ServiceProvider;

class NucleoPacienteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/config.php', 'nucleopaciente');
        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'nucleopaciente');
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
