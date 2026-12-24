<?php

namespace Modules\Jana\Entities\Mcp;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * TaskRegistry estendida para Jira-style (ADR 0070, supersedes ADR 0069).
 *
 * Hierarquia: Project → Epic → Cycle → Story → Subtask + Component cross-cut.
 * Source-of-truth de US-XXX-NNN: memory/requisitos/<Mod>/SPEC.md (parser sync).
 * Tasks ad-hoc (sem entry no SPEC) podem ser criadas via tasks-create direto.
 *
 * Identifier humano (Linear-style): "<PROJECT_KEY>-<NNNN>", ex: COPI-123.
 * Mantém task_id legacy (US-XXX-NNN) durante migração.
 *
 * D7 LGPD audit trail — Wave 17 (2026-05-16): LogsActivity registra mudanças
 * estruturais (status, owner, priority, cycle_id, epic_id) — essenciais pra
 * auditoria de governança (ADR 0070 Jira-style). Tabela mcp_tasks é repo-wide
 * (sem business_id) — gated por Spatie permission `copiloto.mcp.tasks.*`.
 *
 * REPO-WIDE: ADR 0070 jira-style cross-tenant intencional — planejamento é da
 * plataforma. Sem `business_id` by design. Wave 25 SATURATION marker explícito
 * pra rubrica D1.c v3.2 hardened.
 *
 * @property string|null $acceptance_ref Prova de DoD pra fechar (Fase 2, ADR 0278).
 *           Coluna adicionada via ALTER — declarada aqui pro Larastan reconhecer.
 * @property 'backlog'|'todo'|'doing'|'review'|'done'|'blocked'|'cancelled'|'pending_approval' $status
 *           MESMO motivo do acceptance_ref acima: `pending_approval` entrou no enum por
 *           `DB::statement("ALTER TABLE ... MODIFY status ENUM(...)")` (migration
 *           2026_08_04_190000, ADR 0368), e o Larastan só lê enum de Blueprint — não de SQL
 *           cru. Sem esta linha ele segue inferindo os 7 valores da migration original
 *           (2026_05_04_180015) e marca TODA comparação com `pending_approval` como
 *           "always false", ou seja: a análise estática contradiz código que funciona.
 *           Mantém a união estreita (não alarga pra `string`) — só acrescenta o 8º valor.
 */
class McpTask extends Model
{
    use LogsActivity;

    protected $table = 'mcp_tasks';

    protected $fillable = [
        'task_id',
        'identifier',
        'project_id',
        'epic_id',
        'cycle_id',
        'component_id',
        'parent_task_id',
        'module',
        'title',
        'description',
        'status',
        'type',
        'owner',
        'sprint',
        'priority',
        'estimate_h',
        'story_points',
        'estimate_unit',
        'estimate_value',
        'due_date',
        'started_at',
        'completed_at',
        'labels',
        'custom_fields',
        'blocked_by',
        'acceptance_ref',
        'source_path',
        'source_git_sha',
        'parsed_at',
    ];

    protected $casts = [
        'project_id' => 'int',
        'epic_id' => 'int',
        'cycle_id' => 'int',
        'component_id' => 'int',
        'parent_task_id' => 'int',
        'estimate_h' => 'decimal:1',
        'story_points' => 'decimal:1',
        'estimate_value' => 'decimal:2',
        'due_date' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'labels' => 'array',
        'custom_fields' => 'array',
        'blocked_by' => 'array',
        'parsed_at' => 'datetime',
    ];

    /** Status canônicos (ADR 0070 — backlog adicionado · ADR 0368 — pending_approval). */
    public const STATUSES = ['backlog', 'todo', 'doing', 'review', 'done', 'blocked', 'cancelled', 'pending_approval'];

    /** Status terminais — task nesses estados não trava mais ninguém. */
    public const CLOSED_STATUSES = ['done', 'cancelled'];

    /**
     * Espera por DECISÃO HUMANA — distinto de `blocked`, que é trava técnica (ADR 0368 §3).
     *
     * A separação existe porque o proxy antigo (`blocked` + `owner: wagner`) misturava duas
     * coisas que pedem ações opostas: "alguém precisa decidir" (some quando [W] responde) e
     * "depende de outra coisa" (some quando a dependência resolve). Com os dois no mesmo
     * balde, nenhum relatório conseguia dizer o que de fato esperava por uma pessoa.
     */
    public const AWAITING_HUMAN = 'pending_approval';

    /**
     * Mapa task_id => status pros ids dados (1 query — evita N+1 em listagem).
     *
     * @param  list<string>  $taskIds
     * @return array<string, string>
     */
    public static function statusMapFor(array $taskIds): array
    {
        $taskIds = array_values(array_unique(array_filter($taskIds)));

        if ($taskIds === []) {
            return [];
        }

        return static::query()
            ->whereIn('task_id', $taskIds)
            ->pluck('status', 'task_id')
            ->all();
    }

    /**
     * Dos bloqueadores registrados, quais AINDA travam a task.
     *
     * `blocked_by` é histórico: registra de quem a task dependeu, e continua verdadeiro depois
     * que o bloqueador fecha. Quem lê o campo cru e anuncia "⛔ bloqueada" no presente mente —
     * foi assim que US-INFRA-002 (Client Signal) passou 7 semanas marcada como presa por
     * US-INFRA-001, concluída em 2026-05-28. Ninguém pega task "bloqueada": o trabalho congela.
     *
     * Bloqueador desconhecido (id fora do mapa) conta como aberto — fail-safe: some com o
     * cadeado só quando há prova de que fechou.
     *
     * @param  list<string>|null  $blockedBy
     * @param  array<string, string>  $statusMap  de statusMapFor()
     * @return list<string>
     */
    public static function openBlockers(?array $blockedBy, array $statusMap): array
    {
        if (empty($blockedBy)) {
            return [];
        }

        return array_values(array_filter(
            $blockedBy,
            static fn (string $id): bool => ! in_array($statusMap[$id] ?? '', self::CLOSED_STATUSES, true)
        ));
    }

    /**
     * FSM mcp_tasks — matriz de transições permitidas (single source-of-truth em código).
     *
     * Espelha EXATAMENTE o workflow default semeado em McpDefaultsSeeder::$defaultWorkflow
     * ('transitions'). Antes a matriz só existia como dado de seed e tinha ZERO leitores —
     * todo→done (teleport) passava silencioso. Agora o chokepoint applyLockedUpdate consulta
     * esta const e rejeita transição ilegal (rollback automático dentro da DB::transaction).
     *
     * FUNIL DE ADMISSÃO (ADR 0368) — `pending_approval` entrou em STATUSES/AWAITING_HUMAN mas
     * NÃO nesta matriz. Com canTransition() fail-closed, isso tornava o estado ao mesmo tempo
     * inalcançável e inescapável PELO CHOKEPOINT: nenhum update conseguia levar a candidata a
     * voto, e uma vez lá (nasce assim — createAdHoc seta status direto, sem FSM) ela não saía
     * nem pra admitida nem pra recusada. As arestas abaixo vêm da ADR 0368 §5, que fixa as
     * DUAS saídas: `admitida` → volta ao fluxo normal (todo/backlog) · `recusada` → cancelled.
     *
     * A aresta de ENTRADA `backlog → pending_approval` é a leitura conservadora: a ADR descreve
     * a candidata nascendo da pesquisa (evento de criação, que não passa por FSM), mas sem
     * NENHUMA aresta de entrada o funil só serviria a registro novo — candidata já parqueada em
     * backlog (os 11 CAPTERRA-INVENTARIO são anteriores à ADR) ficaria fora. `todo →
     * pending_approval` NÃO entra: trabalho já admitido voltar a esperar seria política nova,
     * que a ADR não decide.
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        'backlog'          => ['todo', 'cancelled', 'pending_approval'],
        'todo'             => ['doing', 'blocked', 'cancelled'],
        'doing'            => ['review', 'blocked', 'todo', 'cancelled'],
        'review'           => ['done', 'doing', 'blocked'],
        'blocked'          => ['todo', 'doing', 'cancelled'],
        'done'             => ['review'],   // reabrir
        'cancelled'        => ['todo'],     // reabrir
        'pending_approval' => ['todo', 'backlog', 'cancelled'], // admitida | admitida-parqueada | recusada
    ];

    /**
     * Chave em `custom_fields` onde mora o MOTIVO da recusa (ADR 0368 §5).
     *
     * Não nasce coluna: `custom_fields` já é JSON casteado pra array, já está em $fillable e já
     * está no whitelist de applyLockedUpdate — e já tem precedente de chave escalar canônica
     * (`parent_plan`, PlanDriftCommand/ADR 0294). O motivo em prosa de [W] continua indo pro
     * CAPTERRA-INVENTARIO.md ao lado da capacidade, como a ADR manda; isto aqui é só o registro
     * no MESMO ato da recusa, pra que o chokepoint tenha o que verificar.
     */
    public const REFUSAL_REASON_KEY = 'motivo_recusa';

    /**
     * A transição $from → $to é permitida pela FSM?
     *
     * Estado desconhecido (fora de TRANSITIONS) => nenhuma transição permitida (fail-closed).
     */
    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /** Priorities canônicas. */
    public const PRIORITIES = ['p0', 'p1', 'p2', 'p3'];

    /** Tipos de issue. */
    public const TYPES = ['story', 'task', 'bug', 'spike', 'chore', 'epic-stub'];

    /** Unidades de estimativa flexíveis. */
    public const ESTIMATE_UNITS = ['points', 'hours', 'days', 'tshirt', 'fibonacci'];

    public function project()
    {
        return $this->belongsTo(McpProject::class, 'project_id');
    }

    public function epic()
    {
        return $this->belongsTo(McpEpic::class, 'epic_id');
    }

    public function cycle()
    {
        return $this->belongsTo(McpCycle::class, 'cycle_id');
    }

    public function component()
    {
        return $this->belongsTo(McpComponent::class, 'component_id');
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_task_id');
    }

    public function subtasks()
    {
        return $this->hasMany(self::class, 'parent_task_id');
    }

    public function comments()
    {
        return $this->hasMany(McpTaskComment::class, 'task_id', 'task_id');
    }

    public function events()
    {
        return $this->hasMany(McpTaskEvent::class, 'task_id', 'task_id');
    }

    public function dependencies()
    {
        return $this->hasMany(McpTaskDependency::class, 'task_id', 'task_id');
    }

    /** Tasks que esta bloqueia (reverse dependency). */
    public function blocks()
    {
        return $this->hasMany(McpTaskDependency::class, 'depends_on_task_id', 'task_id')
            ->where('type', 'blocks');
    }

    public function scopeOwner($query, ?string $owner)
    {
        return $owner ? $query->where('owner', $owner) : $query;
    }

    public function scopeModule($query, ?string $module)
    {
        return $module ? $query->where('module', $module) : $query;
    }

    public function scopeStatus($query, ?string $status)
    {
        return $status ? $query->where('status', $status) : $query;
    }

    public function scopeSprint($query, ?string $sprint)
    {
        return $sprint ? $query->where('sprint', $sprint) : $query;
    }

    public function scopePriority($query, ?string $priority)
    {
        return $priority ? $query->where('priority', $priority) : $query;
    }

    public function scopeProject($query, ?int $projectId)
    {
        return $projectId ? $query->where('project_id', $projectId) : $query;
    }

    public function scopeEpic($query, ?int $epicId)
    {
        return $epicId ? $query->where('epic_id', $epicId) : $query;
    }

    public function scopeCycle($query, ?int $cycleId)
    {
        return $cycleId ? $query->where('cycle_id', $cycleId) : $query;
    }

    public function scopeComponent($query, ?int $componentId)
    {
        return $componentId ? $query->where('component_id', $componentId) : $query;
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', ['backlog', 'todo', 'doing', 'review', 'blocked']);
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', ['todo', 'doing', 'review', 'blocked']);
    }

    public function scopeTriage($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('owner')->orWhereNull('priority')->orWhere('status', 'backlog');
        });
    }

    public function scopeOverdue($query)
    {
        return $query->whereNotNull('due_date')
            ->where('due_date', '<', now())
            ->whereNotIn('status', ['done', 'cancelled']);
    }

    /** Projeto das tarefas que nasceram de um chamado de cliente (ADR 0507). */
    public const PROJETO_CHAMADO = 'CHAM';

    /** Terminar esta tarefa responde a um cliente. */
    public function ehDeChamado(): bool
    {
        return str_starts_with((string) $this->task_id, self::PROJETO_CHAMADO . '-');
    }

    /**
     * Quem pode tirar a tarefa da espera do dono: com a regra ligada, só ele (ADR 0509, item 4). As
     * outras situações seguem a permissão da tela.
     */
    public static function podeDecidirPeloDono(string $de, ?\Illuminate\Contracts\Auth\Access\Authorizable $quem): bool
    {
        return $de !== self::AWAITING_HUMAN
            || ! \App\Support\Desenvolvimento\RecursosDoDesenvolvimento::ligado('so_dono_decide')
            || ($quem?->can('superadmin') ?? false);
    }

    public const SO_O_DONO = 'Esta tarefa espera a decisão do dono da plataforma.';

    public function isClosed(): bool
    {
        return in_array($this->status, ['done', 'cancelled'], true);
    }

    /** Identifier humano (Linear-style) ou fallback pro task_id legacy. */
    public function getDisplayIdAttribute(): string
    {
        return $this->identifier ?: $this->task_id;
    }

    /**
     * D7 LGPD audit — logga apenas campos estruturais críticos pra auditoria
     * de governança (ADR 0070 Jira-style). Sem PII direta (description/title
     * podem conter nomes, mas auditoria mantém estado, não conteúdo).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('mcp_task')
            ->logOnly(['status', 'owner', 'priority', 'cycle_id', 'epic_id', 'completed_at', 'blocked_by'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
