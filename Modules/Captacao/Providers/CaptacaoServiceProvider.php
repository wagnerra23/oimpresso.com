<?php

namespace Modules\Captacao\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Captacao\Events\AporteLancado;
use Modules\Captacao\Listeners\AporteViraTitulo;

class CaptacaoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'captacao');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'captacao');
        // ADR 0452 onda 1: tabelas captacao_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        // US-CAPT-005: aporte em dinheiro vira título no Financeiro, atrás de flag (captacao.titulo_no_financeiro).
        Event::listen(AporteLancado::class, AporteViraTitulo::class);
        // ADR 0504 D4: robô de editais (agendado no app/Console/Kernel.php).
        $this->commands([\Modules\Captacao\Console\LerEditaisCommand::class]);
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        // E1-08 (ADR 0478): a rubrica de tecnologia só usa a tabela de preços aprovada.
        $this->app->bind(\Modules\Captacao\Contracts\TabelaDePrecosAprovada::class, \Modules\Captacao\Services\PrecosDaVivaFibro::class);
        // A associação lê projetos e emendas por contrato do núcleo (D5 · ADR 0485): dependência num sentido só.
        $this->app->bind(\App\Contracts\Rede\ProjetosDaCaptacao::class, \Modules\Captacao\Services\ProjetosParaAssociacao::class);
    }
}
