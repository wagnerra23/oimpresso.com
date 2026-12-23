<?php

declare(strict_types=1);

namespace Modules\Jana\Mcp;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\ServerContext;
use Modules\Jana\Mcp\Tools\Concerns\ToolDeNegocio;
use Modules\Jana\Services\Mcp\EquipeDaPlataforma;

/**
 * MEM-MCP-1.c (ADR 0053) — MCP server da empresa oimpresso.
 *
 * Expõe 5 tools + 2 resources + 1 prompt como entry-point pro Claude Code
 * (e Claude Desktop futuramente) consumir o conhecimento do projeto via
 * MCP protocol. Auth + audit log via middleware McpAuth (não duplicar).
 */
class OimpressoMcpServer extends Server
{
    protected string $name = 'oimpresso-mcp';

    protected string $version = '0.1';

    protected string $instructions = <<<'MARKDOWN'
        Servidor MCP da empresa oimpresso (ERP gráfico com IA).

        ⚡ CHAME `brief-fetch` PRIMEIRO em toda sessão (skill brief-first Tier A).
        Devolve estado consolidado em ~3k tokens (cycle ativo, HITL, decisões 24h,
        skills 7d, flags). Substitui exploração via cycles-active + sessions-recent
        + tasks-active + decisions-search. ADR 0091.

        Hierarquia Jira-style (ADR 0070): Project → Epic → Cycle → Story → Subtask.
        CURRENT.md/TASKS.md REMOVIDOS — tudo via tools MCP.

        Estado vivo:
          - `cycles-active`: cycle ativo + goals + tasks ativas
          - `my-work`: minhas tasks ativas (status doing/review/blocked)
          - `my-inbox`: notificações unread (mentions/assignments/reviews)
          - `triage`: tasks novas sem owner/prio
          - `cycle-goals-track`: trackear achieved_value de goals
          - `cycles-close --rollover`: fechar cycle e mover incompletas

        Backlog & detalhe:
          - `tasks-list module:X status:doing owner:Y`: filtros profissionais
          - `tasks-detail task_id:COPI-123`: detalhe + timeline + memory links
          - `tasks-create / tasks-update / tasks-comment`: mutação

        Conhecimento:
          - `decisions-search` / `decisions-fetch`: ADRs Nygard
          - `sessions-recent`: session logs cronológicos
          - `memoria-search`: fatos persistentes do business
          - `cc-search`: sessões Claude Code do time
          - `claude-code-usage-self`: meu consumo

        Negócio (só para o DONO da empresa do token — só leitura, nada é aprovado nem enviado):
          - `motor-resumo`: resumo do dia (números, comparação com a mesma época, decisões esperando)
          - `motor-cartoes estado:propostas so_o_que_precisa_de_mim:true`: cartões de decisão + link
          - `motor-cartao cartao_id:123`: um cartão com a mensagem exata que iria ao cliente
          - `motor-perguntar pergunta:"o que faço hoje?"`: a conversa do motor (só responde)
          - `financeiro-titulos-vencidos` · `producao-os-atrasadas`
          Decidir (aprovar/editar/recusar) é SEMPRE no cartão dentro do oimpresso, pelo link.

        Stack: Laravel 13.6 + PHP 8.4 · Multi-tenant via business_id.
        ADRs canônicas: 0035 (stack IA), 0053 (este server), 0055 (Team plan equiv),
        0070 (Jira-style task management).
        MARKDOWN;

    /** @var array<int, class-string<\Laravel\Mcp\Server\Tool>> */
    protected array $tools = [
        // ADR 0091 — Daily Brief (camada L7 da Constituição V2). PRIMEIRA tool
        // em toda sessão (skill brief-first Tier A always-on). Substitui 5-8
        // chamadas exploratórias por 1 brief de ~3k tokens.
        \Modules\Forja\Mcp\Tools\BriefFetchTool::class,
        // ADR 0070 — Jira-style task management (CURRENT.md/TASKS.md removidos).
        // ⚠️ ListTools (laravel/mcp) PAGINA em 15 itens. 15 primeiras = essenciais.
        // Tools de leitura cycle/work/inbox:
        Tools\CyclesActiveTool::class,
        Tools\MyWorkTool::class,
        Tools\MyInboxTool::class,
        Tools\TriageTool::class,
        Tools\CycleGoalsTrackTool::class,
        Tools\CyclesCloseTool::class,
        Tools\CyclesCreateTool::class,
        // TaskRegistry CRUD (ADR 0070) — ESSENCIAIS pra agentes IA criarem/atualizarem:
        Tools\TasksListTool::class,
        Tools\TasksDetailTool::class,
        Tools\TasksUpdateTool::class,
        Tools\TasksCommentTool::class,
        Tools\TasksCreateTool::class,
        // Alias deprecated (redireciona pra cycles-active):
        Tools\TasksCurrentTool::class,
        // Knowledge — top 3 mais usadas:
        Tools\DecisionsSearchTool::class,
        Tools\DecisionsFetchTool::class,
        Tools\SessionsRecentTool::class,
        // ─── PAGE 2 (cliente precisa paginar pra carregar) ───
        Tools\ClaudeCodeUsageSelfTool::class,
        Tools\MemoriaSearchTool::class,
        // ADR 0295 (T4 slice 2) — time-travel bi-temporal: "o que valia em as_of?".
        // Espelha memoria-search mas via Eloquent direto (HistoricoMemoriaService),
        // pra alcançar fatos superseded que ficam fora do index Meilisearch.
        Tools\MemoriaHistoricaTool::class,
        Tools\CcSearchTool::class,
        // ADR 0119 Tier 1 — coordenação entre sessões Claude (alerta passivo,
        // não lock). Agregação derivada de mcp_cc_sessions + mcp_cc_messages.
        Tools\WhatsActiveTool::class,
        // ADR 0278 (D1, proposal #2766) Tier 2 — lease FORMAL de coordenação:
        // compare-and-set real (no máx 1 por task, TTL 30min + heartbeat). O
        // whats-active ALERTA; estes RESERVAM (mcp_work_leases). R3 anti-colisão
        // + R4 estado canônico de quem-faz-o-quê (anti-vazamento).
        Tools\TasksClaimTool::class,
        Tools\TasksHeartbeatTool::class,
        Tools\WhatsLockedTool::class,
        // ADR 0133 — System health audit canônico (5 dimensões: observability/evals/
        // ADR-stale/cost-agg/test-coverage). Wrapper sobre jana:system-audit --json.
        // Princípio 2 (tiered cost): SQL+FS only, ZERO LLM call.
        Tools\SystemHealthAuditTool::class,
        // Bug #4 BUGS-MCP-SYNC-2026-05-13 — staleness detection em mcp_tasks
        // (stale_todo >21d, stale_blocked >30d, stale_doing >7d sem commit, stale_review >5d).
        // Expõe o mesmo pipeline do command `mcp:tasks:health-check`.
        Tools\TasksHealthTool::class,
        // G3 (AUDITORIA-KNOWLEDGE-ARCHITECTURE-2026-05-13 §5) — Q&A natural sobre KB.
        // Hybrid retrieval (memoria-search + decisions-search) + síntese gpt-4o-mini.
        // Substitui fluxo manual "decisions-search → ler 3 ADRs → sintetizar".
        // Page 2 (knowledge cluster). Custo ~R$ [redacted Tier 0]/call.
        Tools\KbAnswerTool::class,
        // G4 (AUDITORIA-SESSION-HANDOFF-2026-05-13 §5 P0) — Resume handoffs via gpt-4o-mini
        // pra Wagner não reler 2000 linhas/dia (mediana 142 linhas, outlier 2151).
        // Cache MD5(filename+content) em `mcp_handoff_summaries`. ~R$ [redacted Tier 0] por handoff.
        // Page 2 (knowledge cluster).
        Tools\HandoffFetchSummarizedTool::class,
        // H3 (AUDITORIA-SESSION-HANDOFF-2026-05-13 §5 P0) — Diff frame "o que mudou
        // desde último handoff". Coleta PRs + US + ADRs + cycles + arquivos via git
        // log / gh api / mcp_tasks. Reduz cognitive load reler handoff inteiro.
        // Cache em mcp_handoff_diffs (MD5 hash dos events). Page 2 knowledge cluster.
        Tools\HandoffDiffTool::class,
        // H6 Onda 3 (G8 P2 AUDITORIA-KNOWLEDGE-2026-05-13) — Reflect-style weekly
        // digest. Coleta commits/PRs/US/ADRs/handoffs últimos 7 dias + gpt-4o-mini
        // sintetiza em 5 seções. Schedule seg 09h BRT. Cache `mcp_weekly_digests`.
        Tools\WeeklyDigestFetchTool::class,
        // C1 Onda 4 (P0 GAP-ANALYSIS-91-100-2026-05-13) — Charters S4 ativos.
        // Resolve `<path>.charter.md` ao lado do `.tsx` + retorna Mission/Goals/
        // Non-Goals/UX targets/Automation hooks/Anti-hooks. Skill `charter-first`
        // Tier A always-on BLOQUEADOR pré-Edit em Pages com charter live.
        Tools\CharterFetchTool::class,
        // H1 Onda 5 (P1 ONDA-5-DOSSIER-2026-05-13) — Auto-skeleton handoff
        // via git log + gpt-4o-mini. Reusa HandoffDiffTool (PR #768). Salva
        // draft em memory/handoffs/YYYY-MM-DD-HHMM-<slug>.md. Wagner edita.
        // ~R$ [redacted Tier 0]/draft. Page 2 knowledge cluster.
        Tools\HandoffDraftTool::class,
        // Feature Flag Admin (US-INFRA-008 — 2026-05-13). Wrapper sobre
        // GrowthBookAdminService pra ligar/desligar flags por business_id sem
        // abrir painel UI. Cintura+suspensório do FeatureFlagService (read).
        // Audit em feature_flag_audits. 5 tools — Page 2 knowledge cluster.
        Tools\FlagListTool::class,
        Tools\FlagGetTool::class,
        Tools\FlagSetTool::class,
        Tools\FlagEnvToggleTool::class,
        Tools\FlagCacheClearTool::class,
        // G1 P0 AUDIT-SENIOR-2026-05-25 §6 — D7.e DSR LGPD Art. 18 §VI.
        // Executa direito de eliminação pra titular identificado por CPF/CNPJ.
        // Anonymize default (LGPD-preferred) · hard delete opt-in. Confirm obrigatório.
        // Audit trail append-only via jana.audit.lgpd.eliminacao (severity=critical).
        Tools\LgpdEsquecerTitularTool::class,
        // ADR 0234 (Onda 1.1) — Registry de Automações. Lista hooks/crons/rotinas
        // governados + estado vivo (enabled/last_run/last_status) + drift. Read-only,
        // ZERO LLM (varredura determinística). Fecha a simetria de governança:
        // decisões/tasks/skills/automações todos com registry MCP-queryable. Page 2.
        Tools\AutomationsListTool::class,
        // PR-2 Loop de Handoff Zero-Paste (Fase 0 · ADR 0283) — fila de design-handoffs
        // Cowork→Code. handoff-pending puxa (stale/conflict guard A4/A5); handoff-ack
        // fecha (gate verde A3 + scope jana.mcp.handoff.ack A7). Page 2+ (chamados após
        // brief-fetch numa sessão de UI, fora dos 15 essenciais da página 1).
        \Modules\Forja\Mcp\Tools\HandoffPendingTool::class,
        \Modules\Forja\Mcp\Tools\HandoffAckTool::class,
        // PR-6a Loop de Handoff Zero-Paste (Fase 0 · ADR 0283) — landing-pad HTTP
        // assinado: a GitHub Action on-push assina (HMAC) e chama handoff-submit →
        // pending, sem [W] no transporte. Scope fino jana.mcp.handoff.submit (A7);
        // reusa HandoffIngestService (mesma validação do PR-1). Sem auto-merge.
        \Modules\Forja\Mcp\Tools\HandoffSubmitTool::class,
        // PR-7 Loop de Handoff Zero-Paste (Fase 2 · ADR 0283) — liga as levers da
        // fila (re-disparar/devolver/supersede) que o front só PINTA hoje. Mutação
        // auditada+idempotente da fila cowork_handoffs; scope fino jana.mcp.handoff.lever.
        // Sem auto-merge (o merge segue 1-clique do [W]).
        \Modules\Forja\Mcp\Tools\HandoffLeverTool::class,
        // US-COPI-152 — tools de NEGÓCIO: o dono da empresa usa o próprio Claude como
        // "chefe de gabinete", lendo o motor de decisão (/forja/motor) da empresa dele.
        // SÓ LEEM e PROPÕEM: nenhuma grava, aprova, decide ou manda mensagem (decidir é no
        // cartão do oimpresso, pelo link). Empresa = a do usuário do token, nunca argumento.
        // Só aparecem para o dono da empresa (Admin#<empresa>) ou superadmin — a permissão da
        // tela do motor (trait ToolDeNegocio::shouldRegister + checagem de novo no handle).
        Tools\MotorResumoTool::class,
        Tools\MotorCartoesTool::class,
        Tools\MotorCartaoTool::class,
        Tools\MotorPerguntarTool::class,
        Tools\FinanceiroTitulosVencidosTool::class,
        Tools\ProducaoOsAtrasadasTool::class,
    ];

    /** @var array<int, class-string<\Laravel\Mcp\Server\Resource>> */
    protected array $resources = [
        Resources\HandoffResource::class,
        Resources\CurrentResource::class,
    ];

    /** @var array<int, class-string<\Laravel\Mcp\Server\Prompt>> */
    protected array $prompts = [
        Prompts\BriefingOimpressoPrompt::class,
    ];

    /** O que o Claude do cliente lê ao conectar: nada do trabalho interno da equipe. */
    private const INSTRUCOES_DO_CLIENTE = <<<'MARKDOWN'
        oimpresso: consultas da empresa do usuário conectado. Só leitura; responda em português.

          - `motor-resumo`: resumo do dia (números e decisões esperando)
          - `motor-cartoes` · `motor-cartao`: decisões sugeridas, com o link de cada uma
          - `motor-perguntar`: pergunta livre sobre a empresa
          - `financeiro-titulos-vencidos` · `producao-os-atrasadas`

        Nada é aprovado, alterado nem enviado por aqui: decidir é no oimpresso, pelo link.
        Se nenhuma consulta aparecer, o usuário conectado não é o dono da empresa.
        MARKDOWN;

    /**
     * O ponto único da trava (US-COPI-154). Listar, chamar, ler recurso e pedir prompt passam todos
     * por este contexto. Quem não é da equipe da plataforma só recebe as tools de negócio, então
     * tool nova nasce fechada para o cliente: para abrir, ela precisa usar `ToolDeNegocio`.
     */
    public function createContext(): ServerContext
    {
        // O mesmo usuário que `Request::user()` entrega às tools (posto pelo McpAuthMiddleware).
        $usuario = call_user_func(app('auth')->userResolver());

        if (EquipeDaPlataforma::contem($usuario)) {
            return parent::createContext();
        }

        // Cópia: a instância não guarda o recorte de um usuário para a chamada seguinte.
        return (clone $this)->contextoDoCliente();
    }

    private function contextoDoCliente(): ServerContext
    {
        $this->tools = array_values(array_filter(
            $this->tools,
            static fn (string $tool): bool => in_array(ToolDeNegocio::class, class_uses_recursive($tool), true),
        ));
        $this->resources = [];
        $this->prompts = [];
        $this->instructions = self::INSTRUCOES_DO_CLIENTE;

        return parent::createContext();
    }
}
