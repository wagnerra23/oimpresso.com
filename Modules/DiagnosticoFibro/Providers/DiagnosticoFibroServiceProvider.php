<?php

namespace Modules\DiagnosticoFibro\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\DiagnosticoFibro\Services\Crm\CrmDeclaradoManual;
use Modules\DiagnosticoFibro\Services\Crm\VerificaCrm;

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
        // US-DFIB-005: único driver é a declaração da clínica; a consulta ao CFM está pendente.
        $this->app->bind(VerificaCrm::class, CrmDeclaradoManual::class);
    }
}
