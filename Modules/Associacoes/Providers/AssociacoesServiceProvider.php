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
            \Modules\Associacoes\Console\AcertarMensalidadesCommand::class,
        ]);
        // Desconto que acabou, doação prevista do mês: só para quem ligou as funções. Não avisa ninguém.
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, static function (\Illuminate\Console\Scheduling\Schedule $s) {
            $s->command('associacoes:acertar')->dailyAt('01:40')->environments(['live'])->withoutOverlapping();
        });
        // Trilha: quem mudou associado, valor ou documento, com o antes e o depois.
        foreach ([\Modules\Associacoes\Entities\Associada::class, \Modules\Associacoes\Entities\Associacao::class, \Modules\Associacoes\Entities\DocumentoAssociacao::class] as $model) {
            $model::created(static fn ($m) => \Modules\Associacoes\Services\Trilha::doModel($m, 'criou'));
            $model::updated(static fn ($m) => \Modules\Associacoes\Services\Trilha::doModel($m, 'mudou'));
        }
        // C2 (US-ASSOC-027): avisos do dia ao associado. O comando roda, mas só envia com
        // `associacoes.avisos.ligado` e o aceite `whatsapp` de cada associado.
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function (\Illuminate\Console\Scheduling\Schedule $schedule) {
            $schedule->command('associacoes:avisos-whatsapp')->dailyAt('09:10')->environments(['live'])->withoutOverlapping();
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
        // ADR 0488 D1 (US-NP-018 passo a): o pacote da associação também libera o app do paciente do núcleo,
        // porque a associada entra por ele. Só vale para quem recebeu link emitido pelo núcleo.
        $this->app->booted(static function () {
            $pacotes = (array) config('nucleopaciente.portal.pacotes', ['fisio_module']);
            if (! in_array(\Modules\Associacoes\Services\AssociacoesAcesso::PACOTE, $pacotes, true)) {
                config(['nucleopaciente.portal.pacotes' => array_merge($pacotes, [\Modules\Associacoes\Services\AssociacoesAcesso::PACOTE])]);
            }
            // ADR 0488 D2 (passo b): o cartão da associação no início do app do paciente.
            $cartoes = (array) config('nucleopaciente.portal_extensoes', []);
            if (! in_array(\Modules\Associacoes\Services\Portal\CartaoDaAssociacao::class, $cartoes, true)) {
                config(['nucleopaciente.portal_extensoes' => array_merge($cartoes, [\Modules\Associacoes\Services\Portal\CartaoDaAssociacao::class])]);
            }
            // ADR 0488 D4 (passo d): as autorizações da associação na mesma tela de autorizações do app.
            $autorizacoes = (array) config('nucleopaciente.portal_autorizacoes', []);
            if (! in_array(\Modules\Associacoes\Services\Portal\AutorizacoesDaAssociacao::class, $autorizacoes, true)) {
                config(['nucleopaciente.portal_autorizacoes' => array_merge($autorizacoes, [\Modules\Associacoes\Services\Portal\AutorizacoesDaAssociacao::class])]);
            }
        });
        // E1-07 (ADR 0478): a etapa do laudo (pedido da carteirinha) anda sozinha, pelo contrato do núcleo.
        $this->app->bind(\App\Contracts\Saude\EtapaDoLaudo::class, \Modules\Associacoes\Services\EtapaDoLaudoDaAssociada::class);
    }
}
