<?php

namespace Modules\Fisio\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Fisio\Console\LembretesCommand;
use Modules\Fisio\Contracts\CertificadoDaEmpresa;
use Modules\Fisio\Contracts\CertificadoDoProfissional;
use Modules\Fisio\Contracts\LinkDoPortal;
use Modules\Fisio\Events\CheckinRegistrado;
use Modules\Fisio\Listeners\LancarXpDoCheckin;
use Modules\Fisio\Services\Documentos\CertificadoDoNfeBrasil;
use Modules\Fisio\Services\Whatsapp\LinkDoPortalPorToken;

class FisioServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // ADR 0485 D4 (etapa 2): a Fisioterapia entra no app do paciente do núcleo como cartão, agenda e fonte de saúde.
        $this->app->booted(static function () {
            foreach ([
                'nucleopaciente.portal_extensoes' => \Modules\Fisio\Services\Portal\CartaoDaFisioterapia::class,
                'nucleopaciente.portal_agendas' => \Modules\Fisio\Services\Portal\AgendaDaFisioterapia::class,
                // US-ASSOC-040 e 043: programa, diário e histórico nas telas de saúde do app.
                'nucleopaciente.portal_saude' => \Modules\Fisio\Services\Portal\SaudeDaFisioterapia::class,
            ] as $chave => $classe) {
                $lista = (array) config($chave, []);
                if (! in_array($classe, $lista, true)) {
                    config([$chave => array_merge($lista, [$classe])]);
                }
            }
        });

        $this->registerConfig();
        $this->registerTranslations();
        // Views só para documento gerado no servidor (PDF do prontuário, UC-FPS-19). Telas são Inertia.
        $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'fisio');
        // US-FISIO-003: as 11 tabelas fisio_* (ADR 0437). Tabelas novas: sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        // US-FISIO-008: ponto de entrada único do jogo — check-in gravado lança o XP no ledger.
        Event::listen(CheckinRegistrado::class, [LancarXpDoCheckin::class, 'handle']);
        // Etapa 07 P-06: check-in de participante de estudo pode virar evento adverso (crise > 48 h, alerta de dor).
        Event::listen(CheckinRegistrado::class, [\Modules\Fisio\Listeners\RegistrarEventoAdversoDoEstudo::class, 'handle']);
        // US-FISIO-022: venda do pacote cancelada ou excluída tira do saldo as sessões que sobraram.
        \App\Transaction::observe(\Modules\Fisio\Observers\VendaDoPacoteObserver::class);
        // US-FISIO-022: venda finalizada que veio do "Renovar pacote" liga ao pacote e soma as sessões.
        Event::listen(\App\Events\SellCreatedOrModified::class, [\Modules\Fisio\Listeners\LigarVendaAoPacote::class, 'handle']);
        // E1-07 (ADR 0478): consulta realizada entra na linha do tempo e avança a etapa do laudo (contrato EtapaDoLaudo).
        Event::listen(\Modules\Fisio\Events\ConsultaRealizada::class, [\Modules\Fisio\Listeners\AvancarJornadaDaConsulta::class, 'handle']);

        // US-FISIO-009: lembrete diário por WhatsApp (pelo módulo Whatsapp). Um job por empresa com o pacote;
        // o job é idempotente (1 lembrete por paciente por dia) e respeita o horário de silêncio.
        // Auditoria d4: aviso de sinal de alerta que falhou no check-in é tentado de novo.
        // Etapa 04 A6: confirmação da consulta por WhatsApp, de hora em hora (uma mensagem por atendimento).
        $this->commands([LembretesCommand::class, \Modules\Fisio\Console\ReenviarAlertasCommand::class, \Modules\Fisio\Console\ConfirmacoesCommand::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('fisio:lembretes')->dailyAt((string) config('fisio.whatsapp.lembrete_horario', '08:30'))->environments(['live'])->withoutOverlapping();
            $schedule->command('fisio:reenviar-alertas')->everyFifteenMinutes()->environments(['live'])->withoutOverlapping();
            $schedule->command('fisio:confirmacoes')->hourly()->environments(['live'])->withoutOverlapping();
        });
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        // Ponto de integração com o portal do paciente (US-FISIO-007a): emite token + PIN e devolve a URL.
        $this->app->bind(LinkDoPortal::class, LinkDoPortalPorToken::class);
        // US-FISIO-090: o A1 da empresa vem do dono (Modules/NfeBrasil); os testes trocam por um falso.
        $this->app->bind(CertificadoDaEmpresa::class, CertificadoDoNfeBrasil::class);
        // US-FISIO-090: o e-CPF que o próprio fisioterapeuta guardou assina o que ele emite.
        $this->app->bind(CertificadoDoProfissional::class, \Modules\Fisio\Services\Documentos\CertificadosDosProfissionais::class);
    }

    protected function registerConfig(): void
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('fisio.php'),
        ], 'config');

        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'fisio');
    }

    protected function registerTranslations(): void
    {
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'fisio');
    }
}