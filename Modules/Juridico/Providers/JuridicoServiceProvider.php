<?php

namespace Modules\Juridico\Providers;

use Illuminate\Support\ServiceProvider;

class JuridicoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'juridico');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'juridico');
        // ADR 0461 lote J1: tabelas jr_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        // US-JURIDICO-007: véspera do prazo ao associado. O comando roda, mas só envia com `juridico.avisos.ligado`,
        // o pedido do associado e o prazo marcado pelo advogado.
        $this->commands([\Modules\Juridico\Console\AvisarPrazosCommand::class]);
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function (\Illuminate\Console\Scheduling\Schedule $schedule) {
            $schedule->command('juridico:avisar-prazos')->dailyAt('09:00')->timezone('America/Sao_Paulo')->environments(['live'])->withoutOverlapping();
        });
        \Illuminate\Support\Facades\Event::listen('eloquent.updated: '.\Modules\NucleoPaciente\Entities\Recebimento::class, \Modules\Juridico\Listeners\MaterializarRecebimentoAceito::class); // US-JURIDICO-015
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
