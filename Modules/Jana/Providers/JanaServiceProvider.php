<?php

namespace Modules\Jana\Providers;

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Jana\Drivers\Sql\SqlDriver;
use Modules\Jana\Events\CopilotoDesvioDetectado;
use Modules\Jana\Listeners\NotificarDesvioListener;
use Nwidart\Modules\Facades\Module;

/**
 * ServiceProvider do módulo Jana (ex-Copiloto, renomeado em Fase 3.7 PR-2).
 *
 * Modelado conforme Modules/Ponto/Providers/PontoServiceProvider.php.
 * Rotas carregadas via start.php (ver module.json "files").
 *
 * Note: config keys, log channels, URLs, permissions e Pages React mantêm
 * prefixo `copiloto.*` por compatibilidade (rename PHP-only — ver plano §4 erratum).
 */
class JanaServiceProvider extends ServiceProvider
{
    /**
     * @var bool
     */
    protected $defer = false;

    /**
     * Boot do módulo.
     */
    public function boot(Router $router): void
    {
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');

        // Eventos do módulo
        Event::listen(CopilotoDesvioDetectado::class, NotificarDesvioListener::class);

        // ADR 0132 — observabilidade LLM global: TODA chamada via laravel/ai
        // (Agents ADR 0141 + chat blocking/streaming) emite trace+generation
        // no Langfuse. Ponto único — substitui instrumentação per-call-site.
        Event::subscribe(\Modules\Jana\Listeners\Telemetry\LangfuseAgentTelemetryListener::class);
        // Limite de IA da empresa: gasto por chamada e a parada no limite (UC-IALIM-05).
        Event::subscribe(\Modules\Jana\Listeners\LimiteDeIa\GuardaDoLimiteDeIa::class);

        // IA fora (incidente 10/12 → 14/12/2026): toda resposta HTTP dos hosts da IA alimenta o
        // MonitorDaIa, que avisa o dono da conta uma vez quando para e uma vez quando volta.
        Event::listen(\Illuminate\Http\Client\Events\ResponseReceived::class, [\Modules\Jana\Listeners\IaFora\ObservaRespostaDaIa::class, 'aoReceber']);
        Event::listen(\Illuminate\Http\Client\Events\ConnectionFailed::class, [\Modules\Jana\Listeners\IaFora\ObservaRespostaDaIa::class, 'aoFalharConexao']);

        // MEM-MCP-1.b (ADR 0053) — middleware de auth do MCP server
        $router->aliasMiddleware('mcp.auth', \Modules\Jana\Http\Middleware\McpAuthMiddleware::class);

        // Comandos artisan
        if ($this->app->runningInConsole()) {
            $this->commands([
                \Modules\Jana\Console\Commands\ApurarMetricasCommand::class,    // MEM-MET-2
                \Modules\Jana\Console\Commands\AvaliarGabaritoCommand::class,   // MEM-EVAL-1
                \Modules\Jana\Console\Commands\BackfillApuracoesCommand::class, // série do Painel
                \Modules\Jana\Console\Commands\ConfigurarFontesMetaCommand::class, // query de apuração
                \Modules\Jana\Console\Commands\ConfigurarPeriodosMetaCommand::class, // janela + alvo
                \Modules\Jana\Console\Commands\BackfillFatosCommand::class,     // MEM-EVAL-2
                \Modules\Jana\Console\Commands\McpSystemTokenCommand::class,    // MEM-MEM-MCP-1
                \Modules\Jana\Console\Commands\McpSyncMemoryCommand::class,     // MEM-MCP-1.a
                \Modules\Jana\Console\Commands\McpTokenGerarCommand::class,     // MEM-MCP-1.b
                \Modules\Jana\Console\Commands\McpRevogarAdminOnlyCommand::class, // Tier 0 #6962 — revoga admin_only concedido antes do filtro
                \Modules\Jana\Console\Commands\McpAdrMigrarFrontmatterCommand::class, // MEM-KB-3 / F1
                \Modules\Jana\Console\Commands\SeedAdrsCommand::class,          // MEM-MULTI-1
                \Modules\Jana\Console\Commands\CleanupMemoriaCommand::class,   // MEM-FASE8
                \Modules\Jana\Console\Commands\SinteseSemanalCommand::class,   // MemoriaAutonoma F1
                \Modules\Jana\Console\Commands\McpTasksSyncCommand::class,     // TaskRegistry F0
                \Modules\Jana\Console\Commands\BackfillTasksFromMarkdownCommand::class, // ADR 0070 — backfill 1× CURRENT.md/TASKS.md
                \Modules\Jana\Console\Commands\McpSkillsImportFromGitCommand::class, // ADR 0076 Fase 1
                \Modules\Jana\Console\Commands\HealthCheckCommand::class,      // sentinela operacional 5 checks
                \Modules\Jana\Console\Commands\IaForaCommand::class,          // IA fora: aviso de queda pendente (incidente 10/12/2026)
                \Modules\Jana\Console\Commands\SystemAuditCommand::class,      // ADR 0133 — 5 audits Constituição v2 (observ/evals/ADR-stale/cost/coverage)
                \Modules\Jana\Console\Commands\McpTasksHealthCheckCommand::class, // Bug #4 BUGS-MCP-SYNC-2026-05-13 — staleness detection
                \Modules\Jana\Console\Commands\McpTasksOrphansCommand::class,  // incidente US-RB-052 2026-06-20 — triagem de US-* no DB ausentes do SPEC (órfãs)
                \Modules\Jana\Console\Commands\McpTasksUnassignedCommand::class, // US-INFRA-043 — sentinela US todo sem cycle/owner (furo #2 auditoria 2026-06-21 — invisível no roadmap)
                \Modules\Jana\Console\Commands\PlanDriftCommand::class,        // ADR 0294 Onda 2 — drift status-do-plano ≠ realidade das tasks MCP (parent_plan)
                \Modules\Jana\Console\Commands\JanaBacklinksSweepCommand::class, // Gap G5 P1 auditoria 2026-05-13 — backlinks ADR↔SPEC sweep
                \Modules\Jana\Console\Commands\JanaRagasEvalCommand::class,    // ADR 0037 §GAP-2 — RAGAS gate (faithfulness/relevancy/precision/recall)
                \Modules\Jana\Console\Commands\JanaRagasCiCommand::class,      // W28-2 — RAGAS CI gate BLOQUEANTE (golden set + JSON gh pr comment)
                \Modules\Jana\Console\Commands\JanaRagasRealEvalCommand::class, // 2026-07-01 — RAGAS eval REAL (mata tautologia answer=ground_truth; roda CT 100 staging)
                \Modules\Jana\Console\Commands\JanaCyclesAutoCloseExpiredCommand::class, // Gap #5 COMPARATIVO-MCP — auto-rollover Linear-style daily 23:55 BRT
                \Modules\Jana\Console\Commands\JanaWeeklyDigestCommand::class, // Gap G8 P2 auditoria 2026-05-13 — Reflect-style weekly digest
                \Modules\Jana\Console\Commands\JanaValidateMemoryCommand::class, // S1 Onda 5 P1 — schema rígido CI (6 schemas + AJV + grace period 14d)
                \Modules\Jana\Console\Commands\FreshnessCheckCommand::class, // GAP D7 #2 auditoria 2026-05-15 — freshness pipeline (4 níveis + drift + alert + reindex)
                \Modules\Jana\Console\Commands\JanaDriftSentinelCommand::class, // Wave 23 §G2 — canary semanal drift Jana (faithfulness vs baseline)
                \Modules\Jana\Console\Commands\RetentionPurgeCommand::class, // G1 P0 AUDIT-SENIOR-2026-05-25 — D7.d LGPD purge (Art. 16 + Art. 18 §VI)
                \Modules\Jana\Console\Commands\MemoryHistoryPruneCommand::class, // incidente 2026-06-21 — poda preventiva de mcp_memory_documents_history (inflou 5 GB → cota → revogou escrita)
                \Modules\Jana\Console\Commands\IndexRegenCommand::class, // regressão 2026-05-29 — gate integridade/priorização memory/INDEX.md (Tier 0 + links + contagens)
                \Modules\Jana\Console\Commands\MeilisearchIndexSetupCommand::class, // 2026-05-29 — config-as-code dos embedders Meilisearch (Sprint 9b se perdeu)
                \Modules\Jana\Console\Commands\ReconcileCommand::class, // ADR 0237 — jana:reconcile loop único (orquestra Reconcilers index/settings/content/deploy/eval)
                \Modules\Jana\Console\Commands\UiJudgeTrendCommand::class, // parecer PR #2270 — medição do PR UI Judge (trend score/verdict/custo)
                \Modules\Jana\Console\Commands\JanaRecallEvalCommand::class, // KL-C2 SDD F1 — eval determinístico de recall (golden set expected/violations, ADR 0270 D-4/D-5 + 0274 + 0275)
                \Modules\Jana\Console\Commands\DistillModuleTruthCommand::class, // ADR 0291 — distiller-módulo-verdade (diário→manual; reescreve BRIEFING.md)
                \Modules\Jana\Console\Commands\DesignDossieCommand::class, // plano vectorized-badger PR-1 — dossiê de tela (read-view do curado, pré-aplicação)
                \Modules\Jana\Console\Commands\DesignIngestZipCommand::class, // plano vectorized-badger PR-2 — ingestão de design-zip (prepare-only)
                \Modules\Jana\Console\Commands\DesignMineRawCommand::class, // plano vectorized-badger PR-3 — minera raw→candidatos 🔍 (human-gated)
                \Modules\Jana\Console\Commands\ProfileDistillCommand::class, // COPI-26 — job que faltava: regenera jana_business_profile (distiller nunca foi agendado; L-OP-002)
                \Modules\Jana\Console\Commands\SkillScaffoldCommand::class,  // vindo do ADS 2026-07-31 — as tabelas mcp_skills* sempre foram da Jana
                \Modules\Jana\Console\Commands\AutomationsSyncCommand::class,     // ADR 0234 (aceito/ativo) especifica `jana:automations:sync`; é o ÚNICO escritor de mcp_automations, que a AutomationsListTool (viva) lê
                \Modules\Jana\Console\Commands\CacheStatsCommand::class,          // ADR 0054 (aceito/ativo) lista na cadência diária; renomeado copiloto: → jana: (sem caller possível: não existia no artisan)
                \Modules\Jana\Console\Commands\ContextualizeBackfillCommand::class, // ADR 0148 (aceito/ativo) Onda 6; config.php + IndexarMemoryGitParaDb + migration o apontam como O caminho de backfill
                \Modules\Jana\Console\Commands\MetricasReflexivasCommand::class,  // fechador nomeado da fraqueza `ev-trajectory` (memory/reguas), que estava SEM INVOCADOR; renomeado copiloto: → jana:
            ]);
        }
    }

    /**
     * Register the service provider — binds + singletons.
     */
    public function register(): void
    {
        // Chat com a Jana do app das lojas (tela 25): implementa o contrato do núcleo.
        $this->app->bind(\App\Contracts\Ia\LimiteDeIa::class, \Modules\Jana\Services\LimiteDeIa\LimiteDeIaDaJana::class); // limite de IA da empresa (UC-IALIM-01)
        $this->app->bind(\App\Contracts\Chat\ChatAssistente::class, \Modules\Jana\Services\ChatDoApp::class);
        $this->app->tag(\Modules\Jana\Services\Lgpd\ApagaDadosNaJana::class, [\App\Contracts\Privacidade\ApagaDadosDaPessoa::ETIQUETA, \App\Contracts\Privacidade\ApagaPessoasDaEmpresa::DA_EMPRESA]); // UC-VLOJ-381
        // O que o dono pergunta na tela do motor fica na conversa dele com a Jana (UC-MOTOR-417).
        $this->app->bind(\App\Contracts\Motor\HistoricoDaConversa::class, \Modules\Jana\Services\HistoricoNaConversaDaJana::class);
        $this->app->singleton(\Modules\Jana\Services\SuggestionEngine::class);
        $this->app->singleton(\Modules\Jana\Services\ApuracaoService::class);
        $this->app->singleton(\Modules\Jana\Services\ContextSnapshotService::class);
        $this->app->singleton(\Modules\Jana\Services\AlertaService::class);
        // Vindos do Modules/ADS em 2026-07-31 (incorporação): o service estava do lado
        // errado da fronteira desde sempre — as 5 tabelas mcp_skills* já eram da Jana.
        $this->app->singleton(\Modules\Jana\Services\ScaffoldSkillFromMissionService::class);

        // Freshness (GAP D7 #2 · revisão adversarial 2026-05-29 finding #2):
        // StalenessDetectorService é STATEFUL (repoBasePath). Sem singleton, o
        // FreshnessCheckCommand configurava `comRepoBasePath(base_path())` na SUA
        // instância injetada, mas o ReindexJobDispatcher recebia OUTRA instância
        // (repoBasePath=null) → detectDrift() no dispatcher sempre vazio → drift
        // git-SHA detectado no relatório mas NUNCA reindexado (anulava o BUG-1 fix).
        // Singleton já com base_path() → command e dispatcher compartilham a config.
        $this->app->singleton(
            \Modules\Jana\Services\Memoria\Freshness\StalenessDetectorService::class,
            fn () => new \Modules\Jana\Services\Memoria\Freshness\StalenessDetectorService(base_path()),
        );

        // L1 Onda 4 (P0 GAP-ANALYSIS-91-100-2026-05-13) — Langfuse v3 self-host
        // CT 100 + batch ingestion REST. Multiplicador exponencial: instrumenta
        // TODOS os tools LLM (kb-answer, handoff-summarized, handoff-diff,
        // weekly-digest, RAGAS, brief, Jana chat). % IA observability 40%→95%.
        $this->app->singleton(\Modules\Jana\Services\Telemetry\LangfuseClient::class);

        // A1 Onda 5 (P1 ONDA-5-DOSSIER-2026-05-13) — Auto-summary docs longos
        // via map-reduce gpt-4o-mini + cache MySQL 24h + Anthropic prompt
        // caching sentinels. Cap mensal R$ [redacted Tier 0] Threshold ativação 8KB.
        // Wrappa decisions-fetch + tasks-detail + kb-answer.
        $this->app->singleton(\Modules\Jana\Services\Summarizer\AutoSummarizerService::class);

        // Drivers de apuração — ver adr/tech/0001
        $this->app->tag([SqlDriver::class], 'copiloto.drivers');

        // Adapter IA — verdade canônica em ADRs 0031/0032/0033/0034/0035
        $this->app->bind(
            \Modules\Jana\Contracts\AiAdapter::class,
            function () {
                $adapterMode = config('copiloto.ai_adapter', 'auto');

                // 'laravel_ai_sdk' (CANÔNICO) — pacote oficial laravel/ai (fev/2026)
                if ($adapterMode === 'laravel_ai_sdk' || ($adapterMode === 'auto' && $this->laravelAiSdkAvailable())) {
                    return $this->app->make(\Modules\Jana\Services\Ai\LaravelAiSdkDriver::class);
                }

                // 'openai_direct' (LEGADO/deprecated) — depende de openai-php/laravel não instalado
                return $this->app->make(\Modules\Jana\Services\Ai\OpenAiDirectDriver::class);
            }
        );

        // MemoriaContrato — verdade canônica ADR 0036 (Meilisearch first, Mem0 último)
        //
        // D8 gap #3 (2026-05-15, +2pp 86→88) — quando
        // config('copiloto.telemetry.retrieval_spans_enabled') = true, o driver
        // resolvido é wrappado por RetrievalTelemetryDecorator (OTel GenAI spans
        // canônicos + audit log mcp_audit_log linha por query).
        $this->app->bind(
            \Modules\Jana\Contracts\MemoriaContrato::class,
            function () {
                $driver = config('copiloto.memoria.driver', 'auto');

                $inner = match (true) {
                    // 'null' — dev / dry_run / CI (não chama rede)
                    $driver === 'null' || (bool) config('copiloto.dry_run')
                        => $this->app->make(\Modules\Jana\Services\Memoria\NullMemoriaDriver::class),

                    // 'meilisearch' (CANÔNICO até abr/2026) — Scout + Meilisearch self-hosted
                    $driver === 'meilisearch' || $driver === 'auto'
                        => $this->app->make(\Modules\Jana\Services\Memoria\MeilisearchDriver::class),

                    // 'mcp' (NOVO ADR 0056) — Copiloto chat consome MCP server.
                    // Fallback automático: se MCP indisponível, usa MeilisearchDriver direto.
                    $driver === 'mcp'
                        => new \Modules\Jana\Services\Memoria\McpMemoriaDriver(
                            $this->app->make(\Modules\Jana\Services\Memoria\MeilisearchDriver::class)
                        ),

                    // 'mem0_rest' (CONDICIONAL sprint 8+) — placeholder, não implementado
                    default => throw new \RuntimeException(
                        "Driver de memória '{$driver}' não implementado. ".
                        'Drivers válidos: meilisearch (default), mcp (ADR 0056), null (dev), mem0_rest (futuro).'
                    ),
                };

                // Wrap com OTel GenAI retrieval spans quando feature flag ligada.
                // Default DESLIGADO — Wagner liga JANA_RETRIEVAL_SPANS=true após
                // validar overhead (~5-15ms/query) em homolog.
                if ((bool) config('copiloto.telemetry.retrieval_spans_enabled', false)) {
                    return new \Modules\Jana\Services\Memoria\Telemetry\RetrievalTelemetryDecorator(
                        $inner,
                        $this->app->make(\Modules\Jana\Services\Memoria\Telemetry\RetrievalSpanBuilder::class),
                    );
                }

                return $inner;
            }
        );

        // RetrievalSpanBuilder (D8 gap #3) — singleton com LangfuseClient injetado.
        // Container resolve LangfuseClient automaticamente (já registrado linha ~87).
        $this->app->singleton(
            \Modules\Jana\Services\Memoria\Telemetry\RetrievalSpanBuilder::class,
            function ($app) {
                return new \Modules\Jana\Services\Memoria\Telemetry\RetrievalSpanBuilder(
                    $app->make(\Modules\Jana\Services\Telemetry\LangfuseClient::class),
                );
            }
        );

        // Reranker canônico (GAP-A — AUDITORIA 2026-05-13 §5 G3)
        // Drivers: rrf (default), llm (LLM-as-judge), null (passthrough).
        $this->app->bind(
            \Modules\Jana\Services\Retrieval\Reranker::class,
            function () {
                $enabled = (bool) config('copiloto.reranker.enabled', true);
                $driver  = (string) config('copiloto.reranker.driver', 'rrf');

                if (! $enabled || $driver === 'null') {
                    return $this->app->make(\Modules\Jana\Services\Retrieval\NullReranker::class);
                }

                if ($driver === 'llm') {
                    return new \Modules\Jana\Services\Retrieval\LlmRerankerAdapter(
                        $this->app->make(\Modules\Jana\Services\Memoria\LlmReranker::class)
                    );
                }

                // bge — cross-encoder BGE-v2-m3 self-host CT 100 (R1 Onda 4, +6pp NDCG@10 vs RRF)
                if ($driver === 'bge') {
                    return new \Modules\Jana\Services\Retrieval\BgeReranker(
                        endpoint: (string) config('copiloto.reranker.bge.endpoint'),
                        timeout: (int) config('copiloto.reranker.bge.timeout', 5),
                        fallback: $this->app->make(\Modules\Jana\Services\Retrieval\RrfReranker::class)
                    );
                }

                // rrf (default MVP)
                return $this->app->make(\Modules\Jana\Services\Retrieval\RrfReranker::class);
            }
        );
    }

    /**
     * Pacote laravel/ai (Laravel AI SDK oficial) está instalado?
     * Detecta via class_exists no autoload, sem exigir publish de config.
     */
    protected function laravelAiSdkAvailable(): bool
    {
        return class_exists(\Laravel\Ai\AiManager::class);
    }

    /**
     * Módulo LaravelAI interno instalado e ativo? (legado, ainda referenciado por config)
     */
    protected function laravelAiAvailable(): bool
    {
        try {
            $module = Module::find('LaravelAI');
            return $module && $module->isEnabled();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Publica e merge do arquivo de config.
     */
    protected function registerConfig(): void
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('copiloto.php'),
        ], 'config');

        $this->mergeConfigFrom(
            __DIR__ . '/../Config/config.php',
            'copiloto'
        );

        // G1 P0 AUDIT-SENIOR-2026-05-25 — D7 LGPD retention.php sob namespace jana.retention.
        // Permite config('jana.retention.entities.conversa') consumível por
        // RetentionPurgeCommand + RetentionPurgeService (Modules/Jana/Services/Privacy).
        $this->mergeConfigFrom(
            __DIR__ . '/../Config/retention.php',
            'jana.retention',
        );

        // ADR 0295 slice 3 — namespace jana.memoria.* (chaves novas no nome final).
        // Habilita config('jana.memoria.supersede_detection.enabled', false) —
        // flag OFF por default (SupersedeDetector / ExtrairFatosDaConversaJob).
        $this->mergeConfigFrom(
            __DIR__ . '/../Config/memoria.php',
            'jana.memoria',
        );
    }

    /**
     * Publica e registra as views.
     */
    public function registerViews(): void
    {
        $viewPath = resource_path('views/modules/copiloto');
        $sourcePath = __DIR__ . '/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath,
        ], 'views');

        $this->loadViewsFrom(
            array_merge(array_map(function ($path) {
                return $path . '/modules/copiloto';
            }, \Config::get('view.paths')), [$sourcePath]),
            'copiloto'
        );
    }

    /**
     * Registra as traduções.
     */
    public function registerTranslations(): void
    {
        $langPath = resource_path('lang/modules/copiloto');

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, 'copiloto');
        } else {
            $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'copiloto');
        }
    }

    public function provides(): array
    {
        return [];
    }
}
