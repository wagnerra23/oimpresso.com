<?php

namespace Modules\Marketplaces\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Marketplaces\Console\CifrarPedidosCommand;
use Modules\Marketplaces\Console\RenovarTokensCommand;

class MarketplacesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'marketplaces');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'marketplaces');
        // US-MKT-001: tabelas mkt_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');

        // US-MKT-003: o access token do ML vale ~6 h — renovação de hora em hora com folga de 1 h.
        // UC-VLOJ-437: saldo mudou no ERP → agenda o envio para o anúncio (chave `saldo_no_mercado_livre`).
        \App\VariationLocationDetails::created([\Modules\Marketplaces\Listeners\EstoqueMudouParaMercadoLivre::class, 'aoSalvar']);
        \App\VariationLocationDetails::updated([\Modules\Marketplaces\Listeners\EstoqueMudouParaMercadoLivre::class, 'aoSalvar']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\SaldoLivreMudou::class, [\Modules\Marketplaces\Listeners\EstoqueMudouParaMercadoLivre::class, 'aoReservar']);

        // Só em `live`: o refresh token do ML é de uso único, e um staging com cópia do banco que
        // renovasse antes gastaria o refresh da produção e derrubaria a conta do vendedor.
        $this->commands([RenovarTokensCommand::class, CifrarPedidosCommand::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('marketplaces:renovar-tokens')->hourly()->withoutOverlapping()->environments(['live']);
        });
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
