<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Modules\Repair\Events\RepairStatusChanged;
use Modules\Whatsapp\Console\Commands\AuditChannelAccessCommand;
use Modules\Whatsapp\Console\Commands\AutoLinkConversationContactsCommand;
use Modules\Whatsapp\Console\Commands\BackfillChannelAccessCommand;
use Modules\Whatsapp\Console\Commands\CustomerMemoryBackfillCommand;
use Modules\Whatsapp\Console\Commands\CustomerMemoryEnrichFirebirdCommand;
use Modules\Whatsapp\Console\Commands\CustomerMemoryRefreshDailyCommand;
use Modules\Whatsapp\Console\Commands\EmployeePerformanceBackfillCommand;
use Modules\Whatsapp\Console\Commands\FeedbackLinkCommand;
use Modules\Whatsapp\Console\Commands\EmployeePerformanceRefreshDailyCommand;
use Modules\Whatsapp\Console\Commands\BackfillMediaDownloadCommand;
use Modules\Whatsapp\Console\Commands\ChannelHealthSnapshotCommand;
use Modules\Whatsapp\Console\Commands\ChannelResetCommand;
use Modules\Whatsapp\Console\Commands\CleanupStaleJobsCommand;
use Modules\Whatsapp\Console\Commands\CleanupWebhookNoncesCommand;
use Modules\Whatsapp\Console\Commands\ChannelsReconcilerCommand;
use Modules\Whatsapp\Console\Commands\DaemonSourceDriftCheckCommand;
use Modules\Whatsapp\Console\Commands\WhatsappAuthStateDriftCheckCommand;
use Modules\Whatsapp\Console\Commands\WhatsappObservabilityHealthCommand;
use Modules\Whatsapp\Console\Commands\DriverHealthCheckAllCommand;
use Modules\Whatsapp\Console\Commands\ImportHistoryCommand;
use Modules\Whatsapp\Console\Commands\LidBackfillCommand;
use Modules\Whatsapp\Console\Commands\FeedbackReindexCommand;
use Modules\Whatsapp\Console\Commands\MetricsAggregateCommand;
use Modules\Whatsapp\Console\Commands\MidiaPrivadaCommand;
use Modules\Whatsapp\Console\Commands\RegisterWhatsappPermissionsCommand;
use Modules\Whatsapp\Console\Commands\ReparseMediaFromPayloadCommand;
use Modules\Whatsapp\Console\Commands\RetryRecentMediaDownloadsCommand;
use Modules\Whatsapp\Console\Commands\ScanMediaDriftCommand;
use Modules\Whatsapp\Console\Commands\SlaScanCommand;
use Modules\Whatsapp\Console\Commands\WebhookCanaryCommand;
use Modules\Whatsapp\Console\Commands\WhatsmeowHealthProbeCommand;
use Modules\Whatsapp\Console\Commands\WhatsmeowImportarHistoricoCommand;
use Modules\Whatsapp\Console\Commands\WhatsmeowResubscribeEventsCommand;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Entities\WhatsappMessage;
use Modules\Whatsapp\Events\OmnichannelMessageReceived;
use Modules\Whatsapp\Events\OmnichannelMessageSent;
use Modules\Whatsapp\Events\WhatsappMessageReceived;
use Modules\Whatsapp\Events\WhatsappMessageSent;
use Modules\Whatsapp\Http\Middleware\EnforceWebhookBackpressure;
use Modules\Whatsapp\Http\Middleware\PropagateTraceparent;
use Modules\Whatsapp\Http\Middleware\VerifyBaileysWebhookHmac;
use Modules\Whatsapp\Http\Middleware\VerifyMetaSignature;
use Modules\Whatsapp\Http\Middleware\VerifyZapiSignature;
use Modules\Whatsapp\Listeners\DispatchToJanaBot;
use Modules\ComunicacaoVisual\Events\InstalacaoAgendada;
use Modules\ComunicacaoVisual\Events\InstalacaoConcluida;
use Modules\ComunicacaoVisual\Events\OsPronta;
use Modules\Whatsapp\Listeners\NotifyInstalacaoConcluidaCvCustomer;
use Modules\Whatsapp\Listeners\NotifyInstalacaoCvCustomer;
use Modules\Whatsapp\Listeners\NotifyOsProntaCvCustomer;
use Modules\Whatsapp\Listeners\NotifyRepairCustomer;
use Modules\Whatsapp\Listeners\TouchCustomerMemoryOnMessage;
use Modules\Whatsapp\Listeners\PublishMessageReceivedToCentrifugo;
use Modules\Whatsapp\Listeners\PublishMessageSentToCentrifugo;
use Modules\Whatsapp\Listeners\PublishOmnichannelToCentrifugo;
use Modules\Whatsapp\Observers\MessageObserver;
use Modules\Whatsapp\Observers\WhatsappMessageObserver;
use Modules\Whatsapp\Services\Audio\Contracts\AudioTranscriber;
use Modules\Whatsapp\Services\Audio\WhisperTranscriber;
use Modules\Whatsapp\Services\Centrifugo\CentrifugoPublisher;
use Modules\Whatsapp\Services\Drivers\DriverInterface;
use Modules\Whatsapp\Services\Drivers\MetaCloudDriver;
use Modules\Whatsapp\Services\Drivers\NullDriver;
use Modules\Whatsapp\Services\Drivers\ZapiDriver;
use Modules\Whatsapp\Services\Notes\ConfigHandler;
use Modules\Whatsapp\Services\Notes\CorrigirHandler;
use Modules\Whatsapp\Services\Notes\LembrarHandler;
use Modules\Whatsapp\Services\Notes\LembreteHandler;
use Modules\Whatsapp\Services\Notes\SlashCommandParser;
use Modules\Whatsapp\Services\Notes\SlashCommandRegistry;

/**
 * ServiceProvider do módulo Whatsapp.
 *
 * Decisão arquitetural mãe: ADR 0096 (memory/decisions/0096-modulo-whatsapp-meta-cloud-api-direto.md)
 * Atualizada por: ADR 0202 (memory/decisions/0202-whatsapp-profissionalizacao-baileys-out.md)
 * - Meta Cloud = driver default universal (ADR 0202, supersede 0096 emenda 4)
 * - Z-API = opcional fallback per-tenant
 * - BaileysDriver = DESCONTINUADO 2026-05-27 (ADR 0202)
 * - Evolution API = PROIBIDO permanente
 *
 * @see memory/requisitos/Whatsapp/SPEC.md
 * @see memory/requisitos/Whatsapp/ARCHITECTURE.md
 */
class WhatsappServiceProvider extends ServiceProvider
{
    /**
     * Conexão única de tempo real do layout: toda tela recebe em `tempo_real` o endereço e o token com os
     * canais da pessoa, e cada notificação gravada no sino avisa o canal dela.
     */
    private function ligarTempoRealDoLayout(): void
    {
        \Inertia\Inertia::share('tempo_real', function () {
            try {
                $pessoa = auth()->user();

                return $pessoa instanceof \App\User
                    ? app(\Modules\Whatsapp\Services\Centrifugo\TempoRealDoLayout::class)
                        ->paraATela($pessoa, (int) session('user.business_id'))
                    : null;
            } catch (\Throwable $e) {
                return null; // sem tempo real a tela segue conferindo sozinha
            }
        });

        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Notifications\Events\NotificationSent::class,
            function (\Illuminate\Notifications\Events\NotificationSent $evento): void {
                $pessoa = $evento->notifiable;
                if ($evento->channel === 'database' && $pessoa instanceof \App\User) {
                    app(\Modules\Whatsapp\Services\Centrifugo\TempoRealDoLayout::class)
                        ->avisarSino((int) $pessoa->business_id, (int) $pessoa->id);
                }
            },
        );
    }

    public function boot(): void
    {
        $this->registerConfig();
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'whatsapp');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'whatsapp');
        $this->registerMiddleware();
        $this->ligarTempoRealDoLayout();

        // Webhook do daemon whatsmeow: teto por empresa (uuid da rota), nunca por IP — o daemon é um
        // IP só, e a empresa movimentada derrubava o recebimento das outras. A chave não usa o canal
        // porque ele vem no corpo, antes da autenticação: variar o nome furaria o teto.
        RateLimiter::for('whatsapp-webhook-whatsmeow', fn (Request $request) => Limit::perMinute(
            max(1, (int) config('whatsapp.webhook.rate_limit_per_minute', 600)),
        )->by('empresa:'.strtolower((string) $request->route('business_uuid'))));

        if ($this->app->runningInConsole()) {
            $this->commands([
                DriverHealthCheckAllCommand::class,
                WebhookCanaryCommand::class,            // Fase 1 perda-zero — canário webhook <5min (incidente #2726)
                BackfillChannelAccessCommand::class,
                AuditChannelAccessCommand::class,       // Wagner 2026-06-13 — auditor flip-flop revoke/reativação ACL canal
                RegisterWhatsappPermissionsCommand::class,
                // US-INFRA-002 — gera o link assinado do canal público de feedback
                // (o órgão sensor da ADR 0334; sem ele o [W] não tem o que mandar ao cliente).
                FeedbackLinkCommand::class,
                // US-WA-326 — régua de relacionamento (aniversário e recompra), 1×/dia.
                \Modules\Whatsapp\Console\Commands\ReguaRelacionamentoCommand::class,
                // Guardião 6 camadas anti-mídia-perdida
                ScanMediaDriftCommand::class,           // Camada 5 — scan drift daily
                BackfillMediaDownloadCommand::class,    // Bonus — backfill one-shot
                ReparseMediaFromPayloadCommand::class,  // Bonus — extrai meta de payload pré-PR #664
                MidiaPrivadaCommand::class,             // US-WA-072 — move mídia antiga do disco público pro privado (manual)
                RetryRecentMediaDownloadsCommand::class, // PR #882 — cron horário retry mídia recente (cron em app/Console/Kernel.php:657)
                AutoLinkConversationContactsCommand::class, // US-WA-078 — backfill auto-link Contact CRM
                ImportHistoryCommand::class,            // US-WA-080 — import histórico Baileys 90d
                LidBackfillCommand::class,              // US-WA-093 P1 — backfill LID→phone de messages.payload histórico
                \Modules\Whatsapp\Console\Commands\RotinaDoAtendimentoCommand::class, // US-WA-335 — cron 1 min
                SlaScanCommand::class,                  // CYCLE-07 PR-2 — scan SLA policies + alertas escalation
                MetricsAggregateCommand::class,         // US-WA-021/041 — snapshot diário métricas (CYCLE-07 PR-3)
                ChannelsReconcilerCommand::class,       // 2026-05-13 — auto-fix drift channels↔daemon (cron 5min)
                WhatsmeowHealthProbeCommand::class,      // US-WA-308 — detecta queda sessão whatsmeow (cron 3min, incidente 2026-06-18)
                WhatsmeowImportarHistoricoCommand::class, // importa o histórico que ficou só no WuzAPI (incidente 2026-12-10)
                WhatsmeowResubscribeEventsCommand::class, // Fase B — re-assina LoggedOut em canais já provisionados (one-off, mecanismo D)
                \Modules\Whatsapp\Console\Commands\WhatsmeowSegredoWebhookCommand::class, // US-WA-338 — troca a chave do webhook (manual, só simula por padrão)
                ChannelHealthSnapshotCommand::class,    // ADR 0288 — snapshot channel_health + alerta canal-down > N min (cron 5min, observabilidade)
                ChannelResetCommand::class,             // 2026-05-13 — reset 1-comando channel travado
                CleanupWebhookNoncesCommand::class,     // US-WA-082 — purga nonces >24h (replay protection cleanup)
                CleanupStaleJobsCommand::class,         // US-WA-084 — purga jobs presos da fila whatsapp-history (>6h)
                DaemonSourceDriftCheckCommand::class,   // 2026-05-13 — alerta drift main↔daemon CT 100 (cron weekly)
                WhatsappAuthStateDriftCheckCommand::class, // 2026-05-15 — alerta drift auth_state↔channels pós incident Baileys 7.x deploy (cron daily 03h BRT)
                WhatsappObservabilityHealthCommand::class,  // Wave 16 D9 — snapshot observabilidade (phones + msgs 24h + fail-rate)
                // US-WA-VOZ-001 — Customer Memory foundation (2026-05-15)
                CustomerMemoryBackfillCommand::class,
                CustomerMemoryRefreshDailyCommand::class,
                // US-WA-VOZ-002 — Enrichment Firebird OfficeImpresso (2026-05-15)
                CustomerMemoryEnrichFirebirdCommand::class,
                // US-WA-VOZ-003 — Employee Performance scorecard (2026-05-15)
                EmployeePerformanceBackfillCommand::class,
                EmployeePerformanceRefreshDailyCommand::class,
                // ADR 0195 Fase B (2026-05-27) — Feedback reindex (signature + score + INDEX.md + archive)
                FeedbackReindexCommand::class,
            ]);
        }

        // Append-only enforcement em WhatsappMessage (Tier 0 — ADR 0093 + ADR 0096)
        // Bloqueia UPDATE em IMMUTABLE_COLUMNS + DELETE direto
        WhatsappMessage::observe(WhatsappMessageObserver::class);

        // Observer da entidade Message (schema novo omnichannel — ADR 0135)
        // Dispara OmnichannelMessageReceived/Sent para o listener Centrifugo
        // publicar em `omnichannel:business:{id}:channel:{canal}` (US-WA-059).
        Message::observe(MessageObserver::class);
        // US-WA-335: situação, fila ou responsável mudou → registro do atendimento, avisos e distribuição.
        \Modules\Whatsapp\Entities\Conversation::updated(fn ($c) => app(\Modules\Whatsapp\Services\Atendimento\CicloDoAtendimento::class)->conversaMudou($c));

        // Observer da entidade Channel (sync Laravel→daemon Baileys)
        // Quando status transita pra banned/disconnected/removed/setup OU
        // channel é deletado, purga instance no daemon CT 100 (fecha Gap A
        // do post-mortem 2026-05-13).
        \Modules\Whatsapp\Entities\Channel::observe(\Modules\Whatsapp\Observers\ChannelObserver::class);

        // Observer ClientFeedback — auto-compute signature/relevance_score em creating/updating.
        // Ref: ADR 0195 + FeedbackRelevanceService.
        // Wagner 2026-05-27 HOTFIX: guard class_exists() em volta — incidente prod onde
        // dump-autoload --classmap-authoritative regenerou OK (19523 classes) mas autoloader
        // não resolvia Modules\Whatsapp\Entities\ClientFeedback, derrubando boot() de TODA
        // request autenticada (/ia/dashboard 500, Larissa @ Rota Livre travada). Defesa em
        // profundidade: se classe estiver indisponível, skip observer ao invés de quebrar app.
        // Voice of Customer dedup/scoring degrada graciosamente (HOT/WARM/COLD calculado on-demand
        // via FeedbackRelevanceService) até causa-raiz do classmap ser corrigida.
        if (class_exists(\Modules\Whatsapp\Entities\ClientFeedback::class)) {
            \Modules\Whatsapp\Entities\ClientFeedback::observe(\Modules\Whatsapp\Observers\ClientFeedbackObserver::class);
        }

        // Observer LidPhoneMap — wave-protocol-stack PR2 (sessão 2026-05-15).
        // Quando LID resolve pra phone (NULL→valor em phone_e164), dispara
        // BackfillLidConversationsJob que re-linka conversations órfãs
        // criadas ANTES do phone ser descoberto. Fecha gap "1ª msg @lid sem
        // senderPn cria conv órfã pra sempre".
        \Modules\Whatsapp\Entities\LidPhoneMap::observe(\Modules\Whatsapp\Observers\LidPhoneMapObserver::class);

        // Observer ContactObserver — invalida cache `whatsapp.auto_link:*` quando
        // phone fields (mobile/landline/alternate_number) de Contact CRM mudam.
        // Fix cross-contact recorrente catalogado em smoke 2026-05-15: cache 1h
        // TTL preservava mapping Eliana-stale mesmo após operador limpar campos
        // do Contact via UI. Defesa-em-profundidade: invalida cache BOTH old+new
        // phone values. Detalhes em `Modules/Whatsapp/Observers/ContactObserver.php` docblock.
        \App\Contact::observe(\Modules\Whatsapp\Observers\ContactObserver::class);

        // Plug Repair: dispara Whatsapp em mudança de status (cumpre ADR Repair tech/0001)
        // Evento Modules\Repair\Events\RepairStatusChanged é declarado em Modules/Repair/Events/
        // — dispatch real depende de PR coordenado com Felipe/Maiara modificando JobSheetController.
        Event::listen(RepairStatusChanged::class, [NotifyRepairCustomer::class, 'handleEvent']);

        // CV: instalação agendada → aviso ao cliente com opt-in LGPD (US-COMVIS-007 · UC-FLX-21).
        // class_exists: o módulo ComunicacaoVisual pode não estar instalado nesta base.
        if (class_exists(InstalacaoAgendada::class)) {
            Event::listen(InstalacaoAgendada::class, [NotifyInstalacaoCvCustomer::class, 'handle']);
        }
        // CV: instalação concluída → link do protocolo ao cliente, mesmas travas (US-COMVIS-007 · UC-PCV-25).
        if (class_exists(InstalacaoConcluida::class)) {
            Event::listen(InstalacaoConcluida::class, [NotifyInstalacaoConcluidaCvCustomer::class, 'handle']);
        }
        // CV: OS pronta → aviso ao cliente; só com a função ligada na empresa (US-COMVIS-031).
        if (class_exists(OsPronta::class)) {
            Event::listen(OsPronta::class, [NotifyOsProntaCvCustomer::class, 'handle']);
        }

        // NF-e autorizada → DANFE por WhatsApp (US-WA-321; flag whatsapp.aviso_automatico.danfe_enabled).
        // class_exists: o NfeBrasil pode não estar instalado nesta base.
        if (class_exists(\Modules\NfeBrasil\Events\NFeAutorizada::class)) {
            Event::listen(\Modules\NfeBrasil\Events\NFeAutorizada::class, [\Modules\Whatsapp\Listeners\EnviarDanfePorWhatsapp::class, 'handle']);
        }

        // Chamado encerrado → avisa quem atende e, na empresa que ligou, o cliente (US-WA-335).
        Event::listen(\App\Events\ChamadoRespondido::class, [\Modules\Whatsapp\Services\Atendimento\ChamadoDaConversa::class, 'terminou']);

        // Centrifugo real-time UI (ADR 0058) — publica em whatsapp:business:{id} channel
        Event::listen(WhatsappMessageReceived::class, PublishMessageReceivedToCentrifugo::class);
        Event::listen(WhatsappMessageSent::class, PublishMessageSentToCentrifugo::class);

        // Centrifugo real-time UI omnichannel (US-WA-059 + ADR 0135) — channel
        // `omnichannel:business:{id}:channel:{canal}` separado do canal legacy acima.
        Event::listen(OmnichannelMessageReceived::class, PublishOmnichannelToCentrifugo::class);
        // US-WA-324 — bot de menu responde antes do humano (flag whatsapp.bot_menu.enabled, menu por canal).
        Event::listen(OmnichannelMessageReceived::class, [\Modules\Whatsapp\Listeners\ResponderMenuDeAtendimento::class, 'handle']);
        // US-FORJA-014 — o dono escreveu do celular dele (número interno): o texto vai à Forja por
        // `RecebeMensagemDoDono` (código do cartão, resumo, pergunta ou link novo; resposta só ao dono).
        Event::listen(OmnichannelMessageReceived::class, [\Modules\Whatsapp\Listeners\ResponderAoDonoComLink::class, 'handle']);
        Event::listen(OmnichannelMessageSent::class, PublishOmnichannelToCentrifugo::class);

        // US-WA-VOZ-001 — Customer Memory (perfil persistente do cliente final).
        // Listener síncrono: cheap path UPSERT last_interaction_at + dispatch
        // RebuildCustomerMemoryJob assíncrono se memória stale (>6h default).
        Event::listen(OmnichannelMessageReceived::class, TouchCustomerMemoryOnMessage::class);
        Event::listen(OmnichannelMessageSent::class, TouchCustomerMemoryOnMessage::class);

        // Bot Jana — Sprint 3 prep (default disabled via config('whatsapp.bot.enabled'))
        Event::listen(WhatsappMessageReceived::class, DispatchToJanaBot::class);
    }

    protected function registerMiddleware(): void
    {
        /** @var Router $router */
        $router = $this->app['router'];
        $router->aliasMiddleware('whatsapp.meta.signature', VerifyMetaSignature::class);
        $router->aliasMiddleware('whatsapp.zapi.signature', VerifyZapiSignature::class);
        // ADR 0204 (2026-05-27) — whatsmeow Go daemon WuzAPI webhook auth.
        $router->aliasMiddleware('whatsapp.whatsmeow.signature', \Modules\Whatsapp\Http\Middleware\VerifyWhatsmeowSignature::class);
        // whatsapp.baileys.signature alias REMOVIDO 2026-05-27 (ADR 0202) — VerifyBaileysSignature deletado.
        // US-WA-082 — Replay protection HMAC + nonce no webhook receiver Baileys
        // (preservado: webhook receiver legado pode receber callbacks históricos
        // do daemon CT 100 já desligado; descomissionamento completo em Fase 4)
        $router->aliasMiddleware('whatsapp.baileys.hmac', VerifyBaileysWebhookHmac::class);
        // US-WA-084 — Backpressure protetiva (429 quando queue depth > max)
        $router->aliasMiddleware('whatsapp.baileys.backpressure', EnforceWebhookBackpressure::class);
        // US-WA-083 — Propaga `traceparent` W3C do daemon → Log context
        $router->aliasMiddleware('whatsapp.otel.propagate', PropagateTraceparent::class);
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);

        // US-WA-335: leem a configuração da empresa uma vez por pedido (scoped limpa entre jobs da fila).
        $this->app->scoped(\Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento::class);
        $this->app->scoped(\Modules\Whatsapp\Services\Atendimento\HorarioDeTrabalho::class);
        $this->app->bind(\App\Contracts\Chamados\ConversaDoChamado::class, \Modules\Whatsapp\Services\Atendimento\ChamadoDaConversa::class);
        $this->app->bind(\App\Contracts\Chamados\PrazoDoChamado::class, \Modules\Whatsapp\Services\Recursos\PrazoDoChamadoDaEmpresa::class);
        $this->app->scoped(\Modules\Whatsapp\Services\Atendimento\Filas::class);
        // O assistente de ajuda fica por cima do assistente do ramo, seja qual for o módulo que o registrou.
        $this->app->extend(\App\Contracts\Motor\AtendenteDoCliente::class, fn ($doRamo, $app) => $app->makeWith(\Modules\Whatsapp\Services\BotMenu\AtendenteComArtigos::class, ['doRamo' => $doRamo]));

        // Drivers como singletons (stateless — só lógica HTTP).
        // Resolução por business é feita em runtime via DriverFactory::make($config).
        $this->app->singleton(ZapiDriver::class);
        $this->app->singleton(MetaCloudDriver::class);
        $this->app->singleton(NullDriver::class);
        // BaileysDriver singleton REMOVIDO 2026-05-27 (ADR 0202).
        // WhatsmeowDriver registrado 2026-05-27 (ADR 0204) — substituto Baileys.
        $this->app->singleton(\Modules\Whatsapp\Services\Drivers\WhatsmeowDriver::class);

        // Centrifugo publisher singleton (stateless HTTP wrapper)
        $this->app->singleton(CentrifugoPublisher::class);

        // US-WA-319 — aviso automático ao cliente visto de fora do módulo (lembrete da oficina, prova da arte).
        $this->app->bind(\App\Contracts\Atendimento\NaoLidasDoAtendimento::class, \Modules\Whatsapp\Services\Atendimento\NaoLidasDaCaixa::class); // UC-CXU-102
        $this->app->bind(\App\Contracts\Atendimento\AssistenteNoWhatsapp::class, \Modules\Whatsapp\Services\BotMenu\RegistrosDoAssistente::class); // US-WA-333
        $this->app->bind(\App\Contracts\Atendimento\AvisaClienteWhatsapp::class, \Modules\Whatsapp\Services\Notify\AvisoAoClientePeloNotificador::class);
        // US-FIN-033 · US-RB-059: aviso de cobrança pelo canal marcado "atende cobrança" (`handles_billing`).
        $this->app->bind(\App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp::class, \Modules\Whatsapp\Services\Notify\AvisoAoClientePeloNotificador::class);
        // E1 · ADR 0478: aviso com PIN — a conversa grava o corpo mascarado, o texto real vai só no job cifrado.
        $this->app->bind(\App\Contracts\Atendimento\AvisaClienteWhatsappSigiloso::class, \Modules\Whatsapp\Services\Notify\AvisoAoClientePeloNotificador::class);
        // ADR 0474 D2: convite do paciente ao profissional, para um número que ainda não é contato.
        $this->app->bind(\App\Contracts\Atendimento\EnviaConviteWhatsapp::class, \Modules\Whatsapp\Services\Notify\ConviteAoNumeroPeloNotificador::class);
        // E1 · ADR 0478: link de confirmar + PIN para número novo (ainda não é contato), corpo mascarado.
        $this->app->bind(\App\Contracts\Atendimento\EnviaConviteWhatsappSigiloso::class, \Modules\Whatsapp\Services\Notify\ConviteAoNumeroPeloNotificador::class);

        // US-FORJA-014: aviso do motor de decisão ao DONO da empresa pelo canal de saída padrão dela, no
        // modo sigiloso (o link só no job cifrado). `bind` vence o padrão só-log da Forja (`bindIf`), em
        // qualquer ordem de registro dos providers. Nunca para cliente: só `business.owner_id`.
        $this->app->bind(\App\Contracts\Atendimento\AvisaUsuarioWhatsapp::class, \Modules\Whatsapp\Services\Notify\AvisoAoDonoPeloNotificador::class);
        $this->app->bind(\App\Contracts\Atendimento\CanalDoUsuarioWhatsapp::class, \Modules\Whatsapp\Services\Notify\AvisoAoDonoPeloNotificador::class);
        // US-FORJA-014 (onda B): mensagem do motor a FUNCIONÁRIO, só depois da aprovação do dono no cartão,
        // pelo canal de saída padrão da empresa. `bind` vence o padrão só-log do núcleo (`bindIf`).
        $this->app->bind(\App\Contracts\Atendimento\AvisaFuncionarioWhatsapp::class, \Modules\Whatsapp\Services\Notify\AvisoAoFuncionarioPeloNotificador::class);

        // Área `atendimento` do Início do app das lojas (tela 41): o núcleo pergunta pelo contrato.
        $this->app->bind(\App\Contracts\Atendimento\AtendimentoDoApp::class, \Modules\Whatsapp\Http\Controllers\Api\AppAtendimentoController::class);
        // US-SELL-071 — pesquisa de satisfação depois da entrega pelo CSAT do WhatsApp (o núcleo não importa o módulo).
        $this->app->bind(\App\Contracts\Atendimento\EnviaPesquisaSatisfacao::class, \Modules\Whatsapp\Services\Csat\PesquisaSatisfacaoWhatsapp::class);
        // Pedido de apagar dados feito na ficha do cliente (UC-VLOJ-381).
        $this->app->tag(\Modules\Whatsapp\Services\Contacts\ApagaConversasDaPessoa::class, [\App\Contracts\Privacidade\ApagaDadosDaPessoa::ETIQUETA, \App\Contracts\Privacidade\ApagaPessoasDaEmpresa::DA_EMPRESA]);
        $this->app->tag(\Modules\Whatsapp\Services\Contacts\MostraConversasDaPessoa::class, \App\Contracts\Privacidade\MostraDadosDaPessoa::ETIQUETA);
        // Onda D do gerente (US-FORJA-014): conversa de cliente sem resposta, contada ao motor da Forja.
        // Só leitura (quem e quando; nunca o texto das mensagens).
        $this->app->tag([\Modules\Whatsapp\Services\Motor\ConversaSemRespostaSinal::class], \App\Contracts\Motor\SinaisDoModulo::TAG);

        // US-WA-072 — Whisper transcription contract. WhisperTranscriber é
        // o único impl nesta fase; Ollama whisper-local vai em US separada.
        // Mock fácil em test via $this->app->bind(AudioTranscriber::class, ...).
        $this->app->bind(AudioTranscriber::class, WhisperTranscriber::class);

        // Bind default da interface — usado quando algum service injeta
        // DriverInterface diretamente (sem passar business). Aponta pro
        // driver default global (config('whatsapp.default_driver')).
        // Em produção real, sempre prefira DriverFactory::make($config) que
        // aplica fallback runtime.
        $this->app->bind(DriverInterface::class, function () {
            return match (config('whatsapp.default_driver', 'meta_cloud')) {
                'zapi' => $this->app->make(ZapiDriver::class),
                'meta_cloud' => $this->app->make(MetaCloudDriver::class),
                // 'baileys' descontinuado 2026-05-27 (ADR 0202) — cai pra NullDriver.
                'whatsmeow' => $this->app->make(\Modules\Whatsapp\Services\Drivers\WhatsmeowDriver::class),
                'null' => $this->app->make(NullDriver::class),
                default => $this->app->make(NullDriver::class),
            };
        });

        // US-WA-074 (ADR 0142) — Slash commands em notas internas.
        // Parser é stateless. Registry carrega handlers via injeção (singleton).
        // Família completa US-WA-074/075/076/077 — 4 comandos slash registrados.
        $this->app->singleton(SlashCommandParser::class);
        $this->app->singleton(CorrigirHandler::class);
        $this->app->singleton(LembrarHandler::class);
        $this->app->singleton(LembreteHandler::class);
        $this->app->singleton(ConfigHandler::class);
        $this->app->singleton(SlashCommandRegistry::class, function ($app) {
            $registry = new SlashCommandRegistry();
            // Ordem alfabética dos comandos (estável pra reduzir conflito merge).
            // US-WA-075 (ADR 0142 §3a) — training signal Jana
            $registry->register('corrigir', $app->make(CorrigirHandler::class));
            // US-WA-077 (ADR 0142 §3c) — toggle bot per-contato via /config bot=on|off
            $registry->register('config', $app->make(ConfigHandler::class));
            // US-WA-074 (ADR 0142 §3d) — grava fato em memoria_facts
            $registry->register('lembrar', $app->make(LembrarHandler::class));
            // US-WA-076 (ADR 0142 §3b) — lembrete agendado + cron hourly
            $registry->register('lembrete', $app->make(LembreteHandler::class));
            return $registry;
        });
    }

    protected function registerConfig(): void
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('whatsapp.php'),
        ], 'config');

        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'whatsapp');
    }
}
