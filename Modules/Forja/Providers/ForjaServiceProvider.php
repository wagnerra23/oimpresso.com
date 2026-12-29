<?php

namespace Modules\Forja\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Forja\Console\Commands\BriefHealthCommand;
use Modules\Forja\Console\Commands\RotateTokenCommand;
use Modules\Forja\Console\Commands\HandoffIngestCommand;
use Modules\Forja\Console\Commands\CcSecretSweepCommand;
use Modules\Forja\Console\Commands\TeamMcpRetentionPruneCommand;
use Modules\Forja\Console\Commands\ForjaHealthCommand;
use Modules\Forja\Console\Commands\HandoffStaleAlertCommand;
use Modules\Forja\Console\Commands\CuidarDoDesenvolvimentoCommand;
use Modules\Forja\Console\Commands\GenerateBriefCommand;
use Modules\Forja\Console\Commands\SkillTierReviewCommand;
use Modules\Forja\Console\Commands\SeedActorsCommand;
use Modules\Forja\Console\Commands\Motor\MotorAvisoCelularCommand;
use Modules\Forja\Console\Commands\Motor\MotorGerenteCommand;
use Modules\Forja\Console\Commands\Motor\MotorEmailAgendaCommand;
use Modules\Forja\Console\Commands\Motor\MotorCicloCommand;
use Modules\Forja\Console\Commands\Motor\MotorExecutarCommand;
use Modules\Forja\Console\Commands\Motor\MotorMetasCommand;
use Modules\Forja\Console\Commands\Motor\MotorPesosGlobaisCommand;
use Modules\Forja\Console\Commands\Motor\MotorRelatorioCommand;
use Modules\Forja\Console\Commands\Motor\MotorRespostasCommand;
use Modules\Forja\Console\Commands\Motor\MotorResumoCommand;
use Modules\Forja\Console\Commands\Motor\MotorSaudeCommand;
use Modules\Forja\Listeners\AplicarRegrasDaEquipe;
use Modules\Forja\Services\DecisionLinksService;
use Modules\Forja\Services\ProjectDecomposerService;
use Modules\Forja\Services\ToolRegistry;
use Modules\Forja\Services\UserScopeService;
use Modules\Jana\Entities\Mcp\McpTask;

/**
 * ServiceProvider do módulo Forja.
 *
 * Modelado conforme Modules/Forja/Providers/TeamMcpServiceProvider.php.
 * Rotas carregadas via start.php (ver module.json "files").
 */
class ForjaServiceProvider extends ServiceProvider
{
    /**
     * @var bool
     */
    protected $defer = false;

    public function boot(): void
    {
        $this->registerTranslations();
        $this->registerConfig();

        // Sem isto, NENHUMA migration de Modules/Forja/Database/Migrations é
        // conhecida pelo migrator — nem no CI, nem no deploy. O dono anterior
        // TINHA a linha (`TeamMcpServiceProvider.php:32`); o move de 2026-07-31
        // (#5111/#5122) levou os arquivos e deixou o registro pra trás, e o Forja
        // virou 1 dos 3 módulos (em 32) sem ela — por acidente, não por decisão.
        //
        // Efeito medido antes de religar (2026-08-11):
        //   prod    → NO-OP. As 5 já constam em `migrations` (batches 85/85/99/
        //             182/183), e o Laravel pula por BASENAME, não por path.
        //   baseline→ cria 2 tabelas que o CI nunca teve: `mcp_ingest_heartbeat`
        //             e `cowork_handoffs` (ausentes de database/schema/mysql-schema.sql).
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');

        Event::listen('eloquent.updated: ' . McpTask::class, AplicarRegrasDaEquipe::class);
        Event::listen(\App\Events\MensagemDoSistemaResolvida::class, \Modules\Forja\Listeners\AtualizarEnvioDaTarefa::class);

        // Sem isto o comando existe no disco mas NUNCA chega ao Artisan — medido
        // 2026-07-28: `artisan project-mgmt:health` respondia "There are no commands
        // defined in the project-mgmt namespace" desde 2026-05-16 (Wave 17).
        // Padrão canônico: Modules/Vestuario/Providers/VestuarioServiceProvider.
        if ($this->app->runningInConsole()) {
            $this->commands([
                ForjaHealthCommand::class,
                // Varredura/redacao de credencial no corpus de transcripts
                // (paga a divida do UPDATE direto em prod de 2026-09-16 - regra
                // Tier 0 mexeu-registra). Dry-run por padrao.
                CcSecretSweepCommand::class,
                // Retencao de mcp_cc_messages/mcp_cc_blobs (incidente 2026-12-22:
                // banco passou de 2 GB no Hostinger). So conta com a flag desligada.
                TeamMcpRetentionPruneCommand::class,
                // Ex-Modules/Brief (ADR 0091) — absorvido em 2026-07-30. Os dois
                // primeiros têm schedule em live (app/Console/Kernel.php):
                // brief:generate 6x/dia e skills:tier-review trimestral. A
                // signature não mudou, então o Kernel não precisou de patch.
                GenerateBriefCommand::class,
                SkillTierReviewCommand::class,
                BriefHealthCommand::class,
                // Identidade do MCP, recebida do TeamMcp em 2026-07-31
                // (mcp_actors + emissão de token — ADR 0081).
                SeedActorsCommand::class,
                RotateTokenCommand::class,
                // Loop de handoff zero-paste (ADR 0283), recebido do TeamMcp em
                // 2026-07-31. handoff:stale-alert TEM schedule daily em
                // app/Console/Kernel.php — se sair do registro, o cron morre calado.
                HandoffIngestCommand::class,
                HandoffStaleAlertCommand::class,
                // Motor de decisão (ADR 0496): ciclo diário 05:30 BRT em live
                // (app/Console/Kernel.php) + saúde agregada para o time.
                // Também agendados no Kernel: ciclo de eventos (--eventos, 15 min
                // 07h–20h), resumo da manhã 06:00 e metas da Jana 05:15.
                MotorCicloCommand::class,
                MotorSaudeCommand::class,
                MotorResumoCommand::class,
                MotorMetasCommand::class,
                MotorExecutarCommand::class,
                MotorRespostasCommand::class,
                MotorPesosGlobaisCommand::class,
                MotorRelatorioCommand::class,
                // Avisos ao dono no WhatsApp (US-FORJA-014): de 15 em 15 min; resumo da manhã na hora
                // do dono e check-in de 3 em 3 h (09h–22h, fuso da empresa). Desligado por empresa.
                MotorAvisoCelularCommand::class,
                MotorGerenteCommand::class,
                // Onda C: lê (só lê) o e-mail e a agenda que o dono conectou, de 15 em 15 min.
                MotorEmailAgendaCommand::class,
                // Empresa de software (US-FORJA-030): de 10 em 10 min, só o que estiver ligado.
                CuidarDoDesenvolvimentoCommand::class,
            ]);
        }

        // Ex-Modules/Brief — D7 LGPD (Wave 13): publica a config de retenção do
        // Daily Brief. Arquivo renomeado pra brief-retention.php porque a Forja
        // já tinha um Config/retention.php próprio; a CHAVE segue 'brief.*'.
        $this->publishes([
            __DIR__ . '/../Config/brief-retention.php' => config_path('brief.php'),
        ], 'brief-config');
    }

    public function register(): void
    {
        // Ex-Modules/Brief — merge sob o namespace 'brief.*' para que
        // config('brief.redact_pii_before_llm') e demais flags resolvam sem
        // publish. Lido por BriefGeneratorService; a chave NÃO pode virar
        // 'forja.*' sem tocar os consumidores.
        $this->mergeConfigFrom(
            __DIR__ . '/../Config/brief-retention.php',
            'brief'
        );

        // Prazo de retencao do corpus MCP (retention-mcp.php). Ate 2026-12-22 o
        // arquivo nao era carregado por ninguem: so o teste de LGPD o lia por
        // require. Lido por team-mcp:retention-prune.
        $this->mergeConfigFrom(
            __DIR__ . '/../Config/retention-mcp.php',
            'retention_mcp'
        );

        // Registro do ADS, recebido em 2026-07-31 JUNTO com as classes
        // (`AdsServiceProvider::register` deixou de registrá-las no mesmo PR).
        // Os 3 consumidores vivos são controllers desta casa:
        // Admin/ToolsController, Admin/TeamScopesController, Admin/ProjectsController.
        // `singleton` (e não bind) é o que preserva a semântica anterior — o
        // ToolRegistry monta 11 tools no construtor.
        $this->app->singleton(ToolRegistry::class);
        $this->app->singleton(UserScopeService::class);
        $this->app->singleton(ProjectDecomposerService::class);

        // Recebido na parte 6 (ADR 0363) pelo mesmo motivo: o
        // `ProjectDecomposerService` acima injeta `DecisionLinksService` no
        // construtor, então a classe veio junto em vez de morrer com o núcleo
        // do ADS — e o registro vem junto da classe, como o bloco acima ensina.
        $this->app->singleton(DecisionLinksService::class);

        // Avisos ao dono no WhatsApp (motor fase 4 + US-FORJA-014): sem o módulo Whatsapp, o padrão só
        // registra no log e o canal nunca está pronto. O Whatsapp faz `bind` dos dois no provider dele,
        // e vence em qualquer ordem de registro (aqui é `bindIf`).
        $this->app->bindIf(\App\Contracts\Atendimento\AvisaUsuarioWhatsapp::class, \App\Contracts\Atendimento\Nulo\SoRegistraAvisoAoUsuario::class);
        $this->app->bindIf(\App\Contracts\Atendimento\CanalDoUsuarioWhatsapp::class, \App\Contracts\Atendimento\Nulo\SemCanalDoUsuario::class);
        // Cartão "aprovar pagamento": sem o Financeiro, nada pendente e nada se aprova (o Financeiro faz `bind`).
        $this->app->bindIf(\App\Contracts\Financeiro\AprovacaoDePagamento::class, \App\Contracts\Financeiro\Nulo\SemAprovacaoDePagamento::class);
        // Cartão da nota rejeitada: sem o NfeBrasil, nada se retransmite (o NfeBrasil faz `bind`).
        $this->app->bindIf(\App\Contracts\Fiscal\RetransmissaoDeNota::class, \App\Contracts\Fiscal\Nulo\SemRetransmissaoDeNota::class);
        // Régua de cobrança do Financeiro: cliente com a regra do dono "não cobrar" fica fora de mensagem e tarefa.
        $this->app->bind(\App\Contracts\Tarefas\EsqueceQuemPediu::class, \Modules\Forja\Services\Desenvolvimento\LadoDoCliente::class); // a nota e o texto da tarefa também esquecem quem pediu (US-FORJA-030)
        $this->app->bind(\App\Contracts\Tarefas\LiberacaoPorEtapas::class, \Modules\Forja\Services\Desenvolvimento\Versoes::class); // a mudança que espera a versão (US-FORJA-030)
        $this->app->bind(\App\Contracts\Tarefas\FechaCiclo::class, \Modules\Forja\Services\Desenvolvimento\Ciclos::class); // a rotina da noite fecha o ciclo vencido levando a sobra (US-FORJA-030)
        $this->app->bind(\App\Contracts\Tarefas\PapeisDaEquipe::class, \Modules\Forja\Services\Desenvolvimento\PessoasDaEquipe::class); // quem vê, faz, decide e publica, cobrado na gravação (US-FORJA-030)
        $this->app->bind(\App\Contracts\Tarefas\AvisoDoSistema::class, \Modules\Forja\Services\Desenvolvimento\Novidades::class); // problema ou manutenção no alto da tela do cliente (US-FORJA-030)
        $this->app->bind(\App\Contracts\Financeiro\ClientesSemCobranca::class, \Modules\Forja\Services\Motor\ClientesSemCobrancaDoDono::class);
        // O dono escreveu do celular dele para o número da empresa: código curto do cartão (aprova ou desfaz
        // aquele cartão; cobrança e pagamento só pelo link), resumo, pergunta ou link novo.
        $this->app->bind(\App\Contracts\Atendimento\RecebeMensagemDoDono::class, \Modules\Forja\Services\Motor\Celular\RespostaDoDonoNoWhatsapp::class);
        // A Jana pergunta ao motor, só leitura e só para o dono (UC-MOTOR-179). `bind` vence o padrão
        // vazio do núcleo (`bindIf` no AppServiceProvider) em qualquer ordem de registro.
        $this->app->bind(\App\Contracts\Motor\ConversaDoMotor::class, \Modules\Forja\Services\Motor\ConversaDoMotorParaJana::class);
        // Orçamento pela conversa (etapa 7 da tela única): monta o cartão; só grava depois do sim do dono.
        $this->app->bind(\App\Contracts\Motor\OrcamentoNaConversa::class, \Modules\Forja\Services\Motor\Orcamentos\OrcamentoPedidoPeloDono::class);
        $this->app->bind(\App\Contracts\Motor\MemoriaDoDono::class, \Modules\Forja\Services\Motor\Memoria\MemoriaDoDonoParaJana::class); // uma memória só: a Jana lê a do dono e guarda palpite (UC-MEM-11)
        $this->app->bind(\App\Contracts\Motor\CartoesDoTrabalho::class, \Modules\Forja\Services\Motor\CartoesDoTrabalhoDoMotor::class); // cartão do gerente na gaveta da venda (US-SELL-083), só leitura
        $this->app->bind(\App\Contracts\Motor\TelaDoDono::class, \Modules\Forja\Services\Motor\TelaDoDonoDoMotor::class); // a parte do dono na tela única da Jana, só leitura
        $this->app->bind(\App\Contracts\Motor\ArtefatoDaConversa::class, \Modules\Forja\Services\Motor\Gerente\ArtefatoDaConversaDoMotor::class); // o que a Jana monta pela conversa vira artefato (UC-JUNICA-66)
        $this->app->bind(\App\Contracts\Motor\TrabalhosLongosDoMes::class, \Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhosLongosDoMesDoMotor::class); // trabalhos longos do mês no Plano da Jana (UC-JUNICA-49), só leitura
        $this->app->bind(\App\Contracts\Motor\RascunhosDoGerente::class, \Modules\Forja\Services\Motor\RascunhosDoGerenteDoMotor::class); // proposta de preço e lista de ligação para a tela dona (onda D), só leitura
    }

    protected function registerConfig(): void
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('projectmgmt.php'),
        ], 'config');

        $this->mergeConfigFrom(
            __DIR__ . '/../Config/config.php',
            'projectmgmt'
        );
    }

    protected function registerTranslations(): void
    {
        $langPath = resource_path('lang/modules/projectmgmt');

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, 'projectmgmt');
        } else {
            $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'projectmgmt');
        }
    }

    public function provides(): array
    {
        return [];
    }
}
