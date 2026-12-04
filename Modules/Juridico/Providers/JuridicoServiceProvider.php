<?php

namespace Modules\Juridico\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Juridico\Services\Portal\CartaoAutorizarAdvogado;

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
        // US-JURIDICO-011: cartão "Advogado do meu caso" no app do paciente (contrato do NucleoPaciente, ADR 0485 D4).
        $this->app->booted(static function () {
            $lista = (array) config('nucleopaciente.portal_extensoes', []);
            if (! in_array(CartaoAutorizarAdvogado::class, $lista, true)) {
                config(['nucleopaciente.portal_extensoes' => array_merge($lista, [CartaoAutorizarAdvogado::class])]);
            }
        });
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
