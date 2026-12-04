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
            // Pesquisa das entidades da plataforma (ADR 0477 D6): dry-run por padrão.
            \Modules\Associacoes\Console\ImportarPesquisaScCommand::class,
            \Modules\Associacoes\Console\AvisosDoAssociadoCommand::class,
            // Dados do Gerente para os dossiês (ADR 0477): simulação por padrão, idempotente.
            \Modules\Associacoes\Console\CompletarDossiesCommand::class,
            \Modules\Associacoes\Console\VivaFibroCicloCommand::class,
        ]);
        // C2 (US-ASSOC-027): avisos do dia ao associado. O comando roda, mas só envia com
        // `associacoes.avisos.ligado` e o aceite `whatsapp` de cada associado.
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function (\Illuminate\Console\Scheduling\Schedule $schedule) {
            $schedule->command('associacoes:avisos-whatsapp')->dailyAt('09:10')->environments(['live'])->withoutOverlapping();
        });
        // ADR 0485 D4, etapa 4 (US-ASSOC-038): a área da associada é um cartão do app do paciente, e o
        // pacote da associação liga o app para a empresa dela (o link enviado é o do núcleo).
        $this->app->booted(static function () {
            if (! interface_exists(\Modules\NucleoPaciente\Contracts\CartaoDoPortal::class)) {
                return;
            }
            foreach ([
                'nucleopaciente.portal_extensoes' => \Modules\Associacoes\Services\Portal\CartaoDaAssociacao::class,
                'nucleopaciente.portal.pacotes' => \Modules\Associacoes\Services\AssociacoesAcesso::PACOTE,
                'nucleopaciente.portal.pacotes_sem_teleatendimento' => \Modules\Associacoes\Services\AssociacoesAcesso::PACOTE,
            ] as $chave => $valor) {
                $lista = (array) config($chave, []);
                if (! in_array($valor, $lista, true)) {
                    config([$chave => array_merge($lista, [$valor])]);
                }
            }
        });
        // PR C1 (ADR 0476 D2): mensalidade VivaFibro paga -> NFS-e; fim do teste e faixa antes de faturar.
        \Illuminate\Support\Facades\Event::listen(
            \Modules\RecurringBilling\Events\InvoicePaid::class,
            \Modules\Associacoes\Listeners\EmitirNfseDaMensalidadeVivaFibro::class,
        );
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function (\Illuminate\Console\Scheduling\Schedule $s) {
            $s->command('vivafibro:ciclo')->dailyAt('02:30')->timezone('America/Sao_Paulo')->environments(['live'])->withoutOverlapping();
        });
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        // ADR 0474 D4: o associado libera ao profissional dele etapas e documentos, pelo NucleoPaciente.
        if (interface_exists(\Modules\NucleoPaciente\Contracts\FonteDoPaciente::class)) {
            $this->app->bind(\Modules\NucleoPaciente\Contracts\FonteDoPaciente::class, \Modules\Associacoes\Services\FonteDoAssociado::class);
        }
        // E1-07 (ADR 0478): a etapa do laudo (pedido da carteirinha) anda sozinha, pelo contrato do núcleo.
        $this->app->bind(\App\Contracts\Saude\EtapaDoLaudo::class, \Modules\Associacoes\Services\EtapaDoLaudoDaAssociada::class);
    }
}
