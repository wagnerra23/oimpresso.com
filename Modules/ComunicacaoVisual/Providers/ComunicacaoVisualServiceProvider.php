<?php

namespace Modules\ComunicacaoVisual\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\ComunicacaoVisual\Console\Commands\ComvisHealthCommand;
use Modules\ComunicacaoVisual\Console\Commands\DemoSeedCommand;
use Modules\ComunicacaoVisual\Console\Commands\PrepararFaturamentoCommand;

/**
 * ServiceProvider Modules/ComunicacaoVisual (ADR 0121 §P7).
 *
 * Vertical gráfica rápida e comunicação visual BR (CNAE 1813). Em construção
 * — piloto previsto 2026-Q3 entre 6 saudáveis OfficeImpresso (Vargas/Extreme/
 * Gold/Zoom/Fixar/Mhundo/Produart).
 *
 * Sprint 1 scaffold: 8 peças RUNBOOK completas (InstallController + DataController
 * + lang PT-BR + config + RouteServiceProvider). Schema migrations entram Sprint 2+
 * conforme sinal qualificado [ADR 0105].
 *
 * @see memory/requisitos/Infra/RUNBOOK-criar-modulo.md
 *
 * @see memory/decisions/0121-oimpresso-modular-especializado-por-vertical.md
 * @see memory/requisitos/ComunicacaoVisual/SPEC.md
 */
class ComunicacaoVisualServiceProvider extends ServiceProvider
{
    protected $defer = false;

    public function boot(): void
    {
        $this->registerConfig();
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'comunicacao-visual');
        // Views só de documento (o protocolo da instalação em PDF); as telas são Inertia.
        $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'comunicacao-visual');
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([
                DemoSeedCommand::class,
                ComvisHealthCommand::class,
                PrepararFaturamentoCommand::class,
                \Modules\ComunicacaoVisual\Console\Commands\FuncoesCommand::class,
                \Modules\ComunicacaoVisual\Console\Commands\ManhaCommand::class,
                \Modules\ComunicacaoVisual\Console\Commands\AvisosDoDiaCommand::class,
            ]);
        }

        // UC-CVHIG-03: o health-check diário, que até aqui dizia rodar em cron e não estava agendado.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('comvis:health --notify')->dailyAt('06:40')->environments(['live'])->withoutOverlapping();
            $schedule->command('comunicacao-visual:manha')->dailyAt('06:50')->environments(['live'])->withoutOverlapping(); // US-COMVIS-077
            $schedule->command('comunicacao-visual:avisos-do-dia')->weekdays()->at('07:00')->environments(['live'])->withoutOverlapping();
        });
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);

        // US-SELL-087: a Venda V3 pergunta o preço da linha de m² ao cadastro de materiais e acabamentos.
        $this->app->bind(\App\Contracts\Grafica\PrecoPorMedida::class, \Modules\ComunicacaoVisual\Services\Venda\PrecoPorMedidaDaGrafica::class);
        $this->app->bind(\App\Contracts\Grafica\FuncoesDaGrafica::class, \Modules\ComunicacaoVisual\Services\Venda\FuncoesDaGraficaNaVenda::class); // US-SELL-081

        // Onda D do gerente (US-FORJA-014): o motor da Forja lê a instalação em risco por contrato do núcleo.
        $this->app->tag([\Modules\ComunicacaoVisual\Services\Motor\InstalacaoEmRiscoSinal::class], \App\Contracts\Motor\SinaisDoModulo::TAG);
        // ADR 0501: a OS e o orçamento da gráfica abrem ao lado da conversa da Jana.
        $this->app->tag([\Modules\ComunicacaoVisual\Services\Jana\OsAoLado::class, \Modules\ComunicacaoVisual\Services\Jana\OrcamentoAoLado::class, \Modules\ComunicacaoVisual\Services\Jana\OrcamentoNovoAoLado::class], \App\Contracts\Jana\FichaAoLado::TAG);
        // Etapa 2 da tela única: a Jana propõe a etapa da OS e a pessoa salva na ficha ao lado.
        $this->app->tag([
            \Modules\ComunicacaoVisual\Services\Jana\EtapaDaOsAoLado::class,
            \Modules\ComunicacaoVisual\Services\Jana\PrazoDoOrcamentoAoLado::class, // UC-JUNICA-34: prazo do orçamento
        ], \App\Contracts\Jana\PreencheAoLado::TAG);
        // UC-JUNICA-38: o prazo salvo do orçamento volta também pela conversa.
        $this->app->tag([\Modules\ComunicacaoVisual\Services\Jana\DesfazPrazoDoOrcamentoAoLado::class], \App\Contracts\Jana\DesfazAoLado::TAG);
        // US-COMVIS-079: "o que tem para instalar amanhã?" e "onde está o pedido?" na conversa da Jana.
        $this->app->bind(\App\Contracts\Motor\AtendenteDoCliente::class, \Modules\ComunicacaoVisual\Services\Robo\AtendenteDaGrafica::class); // US-COMVIS-080
        $this->app->bind(\App\Contracts\Motor\RuaNaConversa::class, \Modules\ComunicacaoVisual\Services\Jana\RuaNaConversaDaGrafica::class);
        // Achar a OS e o orçamento pelo pedido na conversa da Jana, para abrir ao lado (UC-JUNICA-31).
        $this->app->tag([\Modules\ComunicacaoVisual\Services\Jana\OsEncontradaAoLado::class, \Modules\ComunicacaoVisual\Services\Jana\OrcamentoEncontradoAoLado::class], \App\Contracts\Jana\EncontraAoLado::TAG);
    }

    protected function registerConfig(): void
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('comunicacao-visual.php'),
        ], 'config');

        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'comunicacao-visual');
    }
}
