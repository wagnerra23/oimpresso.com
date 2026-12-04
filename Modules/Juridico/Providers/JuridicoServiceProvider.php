<?php

namespace Modules\Juridico\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Juridico\Console\VerificarDadosDoCalculoCommand;

class JuridicoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'juridico');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'juridico');
        // ADR 0461 lote J1: tabelas jr_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        \Illuminate\Support\Facades\Event::listen('eloquent.updated: '.\Modules\NucleoPaciente\Entities\Recebimento::class, \Modules\Juridico\Listeners\MaterializarRecebimentoAceito::class); // US-JURIDICO-015

        // US-JURIDICO-009: vigia diário dos dados oficiais do cálculo (índice MPS, teto, mínimo, tábua IBGE).
        // A cobrança aparece no brief (HitlEscalationService), não no log do schedule.
        $this->commands([VerificarDadosDoCalculoCommand::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('juridico:calculo-dados')->dailyAt('06:20')->timezone('America/Sao_Paulo')->environments(['live'])->withoutOverlapping();
        });
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
