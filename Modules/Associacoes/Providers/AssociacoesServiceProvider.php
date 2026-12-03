<?php

namespace Modules\Associacoes\Providers;

use Illuminate\Support\ServiceProvider;

class AssociacoesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'associacoes');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'associacoes');
        // ADR 0470: a ata da assembleia em PDF (DomPDF) usa a view associacoes::pdf.ata-assembleia.
        $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'associacoes');
        // ADR 0451 onda 2: tabelas assoc_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        // Seed da rede inicial (RUNBOOK-data-readiness-uniafibro): simulação por padrão.
        // Demonstração do lote T1 (ADR 0464): federação + 2 associações fictícias; recusa em produção.
        $this->commands([
            \Modules\Associacoes\Console\SemearRedeCommand::class,
            \Modules\Associacoes\Console\ImportarDocumentosCommand::class,
            \Modules\Associacoes\Console\DemoRedeCommand::class,
        ]);
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        // ADR 0474 D4: o associado libera ao profissional dele etapas e documentos, pelo NucleoPaciente.
        if (interface_exists(\Modules\NucleoPaciente\Contracts\FonteDoPaciente::class)) {
            $this->app->bind(\Modules\NucleoPaciente\Contracts\FonteDoPaciente::class, \Modules\Associacoes\Services\FonteDoAssociado::class);
        }
    }
}
