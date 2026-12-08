<?php

namespace Modules\Direitos\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Direitos\Console\LembretesCommand;
use Modules\Direitos\Services\SecaoDireitosDoDossie;

class DireitosServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'direitos');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'direitos');
        $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'direitos');
        // ADR 0461 lote D1: tabelas dr_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        // US-DIREITOS-008: lembretes de perícia e de prazo de recurso, uma vez por dia.
        $this->commands([LembretesCommand::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('direitos:lembretes')->dailyAt((string) config('direitos.lembretes.horario', '09:00'))->environments(['live'])->withoutOverlapping();
        });
        // US-DIREITOS-009: a autorização para exportar o dossiê aparece na tela de autorizações do app do paciente.
        $this->app->booted(static function () {
            $lista = (array) config('nucleopaciente.portal_autorizacoes', []);
            if (! in_array(\Modules\Direitos\Services\Portal\AutorizacaoDoDossie::class, $lista, true)) {
                config(['nucleopaciente.portal_autorizacoes' => array_merge($lista, [\Modules\Direitos\Services\Portal\AutorizacaoDoDossie::class])]);
            }
        });
        // ADR 0485 D2: os pedidos e prazos entram como seção do Dossiê do paciente (contrato do LinhaCuidado).
        $this->app->booted(static function () {
            $lista = (array) config('linhacuidado.dossie_secoes', []);
            if (! in_array(SecaoDireitosDoDossie::class, $lista, true)) {
                config(['linhacuidado.dossie_secoes' => array_merge($lista, [SecaoDireitosDoDossie::class])]);
            }
        });
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
