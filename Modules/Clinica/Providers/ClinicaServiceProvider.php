<?php

namespace Modules\Clinica\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Clinica\Contracts\RegistroProfissional;
use Modules\Clinica\Services\RegistroPeloConselho;

class ClinicaServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/config.php', 'clinica');
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        // Conselho conferido = serviço do C3 (ADR 0472). Sem o C3, ninguém escreve (falha fechada).
        $this->app->bindIf(RegistroProfissional::class, RegistroPeloConselho::class);
    }
}