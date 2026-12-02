<?php

namespace Modules\Associacoes\Providers;

use Illuminate\Support\ServiceProvider;

class AssociacoesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'associacoes');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'associacoes');
        // ADR 0451 onda 2: tabelas assoc_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        // Seed da rede inicial (RUNBOOK-data-readiness-uniafibro): simulação por padrão.
        // Demonstração do lote T1 (ADR 0464): federação + 2 associações fictícias; recusa em produção.
        $this->commands([
            \Modules\Associacoes\Console\SemearRedeCommand::class,
            \Modules\Associacoes\Console\ImportarDocumentosCommand::class,
            \Modules\Associacoes\Console\DemoRedeCommand::class,
            \Modules\Associacoes\Console\VivaFibroCicloCommand::class,
        ]);

        // PR C1 (ADR 0471 D2): mensalidade VivaFibro paga → NFS-e; fim do teste e faixa antes de faturar.
        \Illuminate\Support\Facades\Event::listen(
            \Modules\RecurringBilling\Events\InvoicePaid::class,
            \Modules\Associacoes\Listeners\EmitirNfseDaMensalidadeVivaFibro::class,
        );
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function (\Illuminate\Console\Scheduling\Schedule $s) {
            $s->command('vivafibro:ciclo')->dailyAt('02:30')->timezone('America/Sao_Paulo')->withoutOverlapping();
        });
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
