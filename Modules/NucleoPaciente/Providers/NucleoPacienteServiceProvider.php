<?php

namespace Modules\NucleoPaciente\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\NucleoPaciente\Console\AcessoRevisorCommand;
use Modules\NucleoPaciente\Console\LembretesDoAppCommand;

class NucleoPacienteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/config.php', 'nucleopaciente');
        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'nucleopaciente');
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        // US-ASSOC-047: lembretes do app (diário e remédio) só para quem ligou. Um job por empresa; o job é
        // idempotente (um envio por pessoa e dia) e não faz nada com `nucleopaciente.lembretes.ligado` falso.
        $this->commands([LembretesDoAppCommand::class, AcessoRevisorCommand::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('nucleopaciente:lembretes')->dailyAt((string) config('nucleopaciente.lembretes.horario', '19:30'))->environments(['live'])->withoutOverlapping();
        });
        // Só documento gerado no servidor (relatório de contagens do app, US-ASSOC-043). Telas são Inertia.
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'nucleopaciente');
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
