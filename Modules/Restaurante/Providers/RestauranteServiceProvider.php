<?php

namespace Modules\Restaurante\Providers;

use App\Contracts\Jana\ModuloConectado;
use Illuminate\Support\ServiceProvider;
use Modules\Restaurante\Services\Jana\RestauranteNaJana;

class RestauranteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'restaurante');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'restaurante');
        // Sem migrations: as tabelas do restaurante (res_tables, bookings, ...) são do núcleo e não mudam (ADR 0503).
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        // ADR 0501: todo módulo se conecta à Jana.
        $this->app->tag([RestauranteNaJana::class], ModuloConectado::TAG);
    }
}
