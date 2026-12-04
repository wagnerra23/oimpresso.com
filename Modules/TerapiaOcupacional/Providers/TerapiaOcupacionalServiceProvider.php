<?php

namespace Modules\TerapiaOcupacional\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\TerapiaOcupacional\Services\Portal\CartaoDiarioDePacing;

class TerapiaOcupacionalServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'terapiaocupacional');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'terapiaocupacional');
        // ADR 0461 lote 8: tabelas to_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        // US-TO-004: cartão do diário de pacing no app do paciente (contrato do NucleoPaciente, ADR 0485 D4).
        $this->app->booted(static function () {
            $lista = (array) config('nucleopaciente.portal_extensoes', []);
            if (! in_array(CartaoDiarioDePacing::class, $lista, true)) {
                config(['nucleopaciente.portal_extensoes' => array_merge($lista, [CartaoDiarioDePacing::class])]);
            }
        });
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}