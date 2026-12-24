<?php

namespace Modules\VozDoCliente\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\VozDoCliente\Console\Commands\HabilitarVozDoClienteCommand;
use Modules\VozDoCliente\Listeners\AcompanharTarefaDoChamado;

class VozDoClienteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerConfig();
        $this->registerTranslations();
        $this->registerViews();
        $this->registerCommands();
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        Event::listen('eloquent.updated: ' . McpTask::class, AcompanharTarefaDoChamado::class);
        \Modules\VozDoCliente\Entities\Sinal::updated([\Modules\VozDoCliente\Services\ChamadoPeloAtendimento::class, 'aoGravar']);
    }

    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                HabilitarVozDoClienteCommand::class,
            ]);
        }
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->bind(\App\Contracts\Chamados\ChamadoDoAtendimento::class, \Modules\VozDoCliente\Services\ChamadoPeloAtendimento::class);
    }

    protected function registerConfig(): void
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('vozdocliente.php'),
        ], 'config');

        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'vozdocliente');
    }

    protected function registerTranslations(): void
    {
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'vozdocliente');
    }

    protected function registerViews(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'vozdocliente');
    }
}
