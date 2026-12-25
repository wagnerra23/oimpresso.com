<?php

namespace Modules\Juridico\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Juridico\Console\AvisarPrazosCommand;
use Modules\Juridico\Services\Portal\CartaoMeuAdvogado;
use Modules\Juridico\Console\VerificarDadosDoCalculoCommand;

class JuridicoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'juridico');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'juridico');
        $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'juridico');
        // ADR 0461 lote J1: tabelas jr_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        \Illuminate\Support\Facades\Event::listen('eloquent.updated: '.\Modules\NucleoPaciente\Entities\Recebimento::class, \Modules\Juridico\Listeners\MaterializarRecebimentoAceito::class); // US-JURIDICO-015

        // US-JURIDICO-011: cartão "Meu advogado" no app do paciente (contrato do NucleoPaciente, ADR 0485 D4).
        $this->app->booted(static function () {
            $lista = (array) config('nucleopaciente.portal_extensoes', []);
            if (! in_array(CartaoMeuAdvogado::class, $lista, true)) {
                config(['nucleopaciente.portal_extensoes' => array_merge($lista, [CartaoMeuAdvogado::class])]);
            }
        });

        // US-JURIDICO-007: aviso de prazo ao associado que pediu, uma vez por dia (idempotente por prazo).
        $this->commands([AvisarPrazosCommand::class, VerificarDadosDoCalculoCommand::class, \Modules\Juridico\Console\RotinaDoEscritorioCommand::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('juridico:avisar-prazos')->dailyAt((string) config('juridico.aviso_horario', '09:00'))->environments(['live'])->withoutOverlapping();
            // US-JURIDICO-030: só roda no escritório que ligou a função (Gestão › Funções).
            $schedule->command('juridico:escritorio')->dailyAt('06:40')->timezone('America/Sao_Paulo')->environments(['live'])->withoutOverlapping();
        });

        // US-JURIDICO-009: vigia diário dos dados oficiais do cálculo (índice MPS, teto, mínimo, tábua IBGE).
        // A cobrança aparece no brief (HitlEscalationService), não no log do schedule.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('juridico:calculo-dados')->dailyAt('06:20')->timezone('America/Sao_Paulo')->environments(['live'])->withoutOverlapping();
        });
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
