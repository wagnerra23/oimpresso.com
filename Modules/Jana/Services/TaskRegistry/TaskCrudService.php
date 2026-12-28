<?php

declare(strict_types=1);

namespace Modules\Jana\Services\TaskRegistry;

use App\Util\OtelHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpComponent;
use Modules\Jana\Entities\Mcp\McpCycle;
use Modules\Jana\Entities\Mcp\McpEpic;
use Modules\Jana\Entities\Mcp\McpInboxNotification;
use Modules\Jana\Entities\Mcp\McpProject;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Entities\Mcp\McpTaskComment;
use Modules\Jana\Entities\Mcp\McpTaskDependency;
use Modules\Jana\Entities\Mcp\McpTaskEvent;

/**
 * TaskRegistry CRUD (ADR 0070, supersedes ADR 0069 Fase 1).
 *
 * Source-of-truth = git (SPEC.md) pra US-XXX-NNN canônicas.
 * mcp_tasks aceita também tasks ad-hoc criadas direto via tasks-create
 * com identifier humano Linear-style (COPI-123).
 */
class TaskCrudService
{
    /**
     * Atualiza campos de uma task e registra evento de audit.
     *
     * Whitelist expandida (ADR 0070).
     *
     * @param  array<string,mixed> $fields
     * @return array{task: McpTask, events: list<McpTaskEvent>}
     */
    public function update(string $taskId, array $fields, string $author = 'system', ?string $principal = null): array
    {
        return OtelHelper::spanBiz('project_mgmt.task_crud.update', function () use ($taskId, $fields, $author, $principal): array {
            return $this->updateInner($taskId, $fields, $author, $principal);
        }, [
            'module'      => 'ProjectMgmt',
            'task_id'     => $taskId,
            'fields'      => implode(',', array_keys($fields)),
            'author'      => $author,
        ]);
    }

    /**
     * Inner update — assinatura preservada pra audit log de OTel não duplicar.
     *
     * @param  array<string,mixed> $fields
     * @return array{task: McpTask, events: list<McpTaskEvent>}
     */
    protected function updateInner(string $taskId, array $fields, string $author = 'system', ?string $principal = null): array
    {
        // Fase 2b (ADR 0278) — mutação ATÔMICA: transação + lock de linha fecham o
        // lost-update (2 agentes na mesma task → last-write-wins silencioso = a causa
        // literal do "a lista fura"). lockForUpdate serializa writers no MySQL; no
        // sqlite da lane per-PR é no-op seguro (writes já são serializados).
        return DB::transaction(fn (): array => $this->applyLockedUpdate($taskId, $fields, $author, $principal));
    }

    /**
     * Corpo do update sob lock pessimista — chamado SEMPRE dentro de DB::transaction
     * (por updateInner). O lockForUpdate de findTaskOrFail só tem efeito aqui dentro.
     *
     * @param  array<string,mixed> $fields
     * @return array{task: McpTask, events: list<McpTaskEvent>}
     */
    protected function applyLockedUpdate(string $taskId, array $fields, string $author, ?string $principal = null): array
    {
        $task = $this->findTaskOrFail($taskId, forUpdate: true);

        $allowed = [
            'status', 'owner', 'sprint', 'priority',
            'epic_id', 'cycle_id', 'component_id', 'parent_task_id',
            'type', 'story_points', 'estimate_unit', 'estimate_value',
            'estimate_h', 'due_date', 'labels', 'custom_fields',
            'title', 'description', 'module',
            'acceptance_ref',
        ];
        $events = [];
        $regras = app(RegrasDaTarefa::class);
        $regras->conferirTexto($fields['title'] ?? null, $fields['description'] ?? null, $fields['acceptance_ref'] ?? null, ...self::textosNovos($fields['custom_fields'] ?? null, $task->custom_fields));
        $regras->conferirPapel(array_keys(array_filter(
            array_intersect_key($fields, array_flip($allowed)),
            fn (mixed $v, string $c): bool => $this->stringValue($task->$c ?? null) !== $this->stringValue($v),
            ARRAY_FILTER_USE_BOTH,
        )), (string) $task->status);

        // A5 (ADR 0278 Fase 2) — instrumenta o SINAL de mutação CLAIM-LESS: o mutador
        // (principal do TOKEN, não o $author auto-declarado/spoofável) não segura o lease
        // ativo da task. SOFT — só evento de AVISO, sem throw. O hard-gate (A7) é
        // signal-gated (espera o sinal acumular, ADR 0105). $principal null = caller de
        // sistema/bulk → sem sinal. Degrada gracioso se mcp_work_leases não migrou.
        if ($principal !== null && \Illuminate\Support\Facades\Schema::hasTable('mcp_work_leases')) {
            $lease = app(\Modules\Jana\Services\WorkLease\WorkLeaseService::class)->activeLeaseFor($taskId);
            $leaseHolder = $lease ? data_get($lease, 'human_principal') : null;
            if ($leaseHolder !== $principal) {
                $events[] = EventoDaTarefa::log(
                    taskId: $task->task_id,
                    eventType: 'field_updated',
                    author: $author,
                    note: "AVISO Fase 2 (ADR 0278): mutação SEM lease ativo do mutador ({$principal}) — claim antes de pegar (tasks-claim). Hard-gate A7 é signal-gated.",
                );
            }
        }

        foreach ($fields as $field => $newVal) {
            if (! in_array($field, $allowed, true)) {
                throw new \RuntimeException("Campo '{$field}' não pode ser atualizado via tasks-update. Permitidos: " . implode(', ', $allowed));
            }

            // O banco troca valor desconhecido por vazio, sem erro: a prioridade sumiria.
            $aceitos = ['priority' => McpTask::PRIORITIES, 'type' => McpTask::TYPES][$field] ?? null;
            if ($aceitos !== null && $newVal !== null && $newVal !== '' && ! in_array($newVal, $aceitos, true)) {
                throw new \RuntimeException("Valor '{$newVal}' não existe em {$field}. Use: " . implode(', ', $aceitos) . '.');
            }

            $oldVal = $this->stringValue($task->$field ?? null);
            $newStr = $this->stringValue($newVal);

            if ($oldVal === $newStr) {
                continue;
            }

            $eventType = match ($field) {
                'status' => 'status_changed',
                'owner' => 'assigned',
                default => 'field_updated',
            };

            // Side-effects: started_at / completed_at autopopulate
            if ($field === 'status') {
                // FSM mcp_tasks (ADR 0070) — barra transição ilegal ANTES de qualquer
                // side-effect/assignment. Fecha o "teleport" todo→done (matriz tinha 0
                // leitores). Throw dentro da DB::transaction => rollback automático.
                $fromStatus = (string) $task->status;
                $toStatus = (string) $newVal;
                if (! McpTask::canTransition($fromStatus, $toStatus)) {
                    throw new \RuntimeException(
                        "Transição ilegal {$fromStatus} → {$toStatus} (FSM mcp_tasks). Permitidas: "
                        . implode(', ', McpTask::TRANSITIONS[$fromStatus])
                    );
                }

                // ADR 0368 §5 — RECUSA EXIGE MOTIVO. Recusar (pending_approval → cancelled) sem
                // motivo registrado é o que faz a mesma capacidade voltar em três meses e
                // consumir a decisão de novo. Throw dentro da DB::transaction => reverte.
                //
                // O que isto verifica é a PRESENÇA do motivo no ato da recusa — não a qualidade
                // dele, e não que o CAPTERRA-INVENTARIO.md foi atualizado (é markdown, não tem
                // chokepoint). A prosa de [W] segue indo pro inventário, como a ADR manda.
                if ($fromStatus === McpTask::AWAITING_HUMAN && $toStatus === 'cancelled'
                    && $this->refusalReason($fields, $task) === '') {
                    $k = McpTask::REFUSAL_REASON_KEY;
                    throw new \RuntimeException(
                        "Recusa sem motivo (ADR 0368 §5): sair de " . McpTask::AWAITING_HUMAN
                        . " pra cancelled exige custom_fields['{$k}'] preenchido — na mesma chamada "
                        . "ou já gravado na task. Registre também o motivo ao lado da capacidade "
                        . "no CAPTERRA-INVENTARIO.md."
                    );
                }

                if ($newVal === 'doing' && ! $task->started_at) {
                    $task->started_at = now();
                }
                // Reabrir apaga o término: o próximo grava a data nova, e o tempo do pedido à
                // entrega conta até a entrega de verdade.
                if (in_array($newVal, McpTask::CLOSED_STATUSES, true)) {
                    $task->completed_at ??= now();
                } else {
                    $task->completed_at = null;
                }

                $regras->conferirSituacao($task, $toStatus, $fields, $author);

                // Fase 2 (ADR 0278) — consumer SOFT: fechar (done) sem prova de DoD
                // vira evento de AVISO auditável. NÃO throw — o hard-gate é a Fase 3
                // (deferida até o lease provar valor, ADR 0105).
                if ($newVal === 'done'
                    && empty($fields['acceptance_ref'])
                    && empty($task->getAttribute('acceptance_ref'))) {
                    $events[] = EventoDaTarefa::log(
                        taskId: $task->task_id,
                        eventType: 'field_updated',
                        author: $author,
                        note: 'AVISO Fase 2 (ADR 0278): movida pra done SEM acceptance_ref — DoD não comprovado. Hard-gate (Fase 3) vai barrar.',
                    );
                }
            }

            if ($field === 'owner') {
                $regras->conferirQuemRecebe($task, $newStr ?: null);
            }
            if (in_array($field, ['title', 'description'], true)) {
                $regras->textoMudou($task, $author);
            }

            $task->$field = $newVal === '' ? null : $newVal;

            $events[] = EventoDaTarefa::log(
                taskId: $task->task_id,
                eventType: $eventType,
                from: $oldVal ?: null,
                to: $newStr ?: null,
                author: $author,
                note: "Campo '{$field}' atualizado via tasks-update",
                textoAntes: $oldVal,
            );

            // Inbox notification pra owner se mudou
            if ($field === 'owner' && $newVal && $task->owner !== $oldVal) {
                $this->maybeNotifyAssignment($task, $author);
            }
            if ($field === 'status' && $newVal === 'review' && $task->owner) {
                $this->maybeNotifyReview($task, $author);
            }
        }

        $task->save();

        return ['task' => $task->fresh(), 'events' => $events];
    }

    /**
     * Motivo da recusa vigente APÓS este update (ADR 0368 §5), ou '' se não houver.
     *
     * A precedência não é "o que existir em qualquer lugar": se a chamada escreve
     * `custom_fields`, ela SUBSTITUI o valor antigo (o update faz assignment, não merge) — logo
     * só o payload novo conta. Sem isso, recusar mandando um custom_fields SEM o motivo passaria
     * apoiado num motivo que a própria chamada estava apagando.
     *
     * @param  array<string,mixed>  $fields  payload do update
     */
    protected function refusalReason(array $fields, McpTask $task): string
    {
        $fonte = array_key_exists('custom_fields', $fields)
            ? $fields['custom_fields']
            : $task->custom_fields;

        if (is_string($fonte)) {
            $fonte = json_decode($fonte, true); // custom_fields cru (payload vindo de tool MCP)
        }

        if (! is_array($fonte)) {
            return '';
        }

        $motivo = $fonte[McpTask::REFUSAL_REASON_KEY] ?? null;

        return is_scalar($motivo) ? trim((string) $motivo) : '';
    }

    /**
     * Adiciona um comentário DB-only a uma task.
     */
    public function comment(string $taskId, string $body, string $author): McpTaskComment
    {
        return OtelHelper::spanBiz('project_mgmt.task_crud.comment', function () use ($taskId, $body, $author): McpTaskComment {
            return $this->commentInner($taskId, $body, $author);
        }, [
            'module'      => 'ProjectMgmt',
            'task_id'     => $taskId,
            'author'      => $author,
            'body_length' => mb_strlen($body),
        ]);
    }

    /**
     * Inner comment — wrap pra OTel não interceptar lógica.
     */
    protected function commentInner(string $taskId, string $body, string $author): McpTaskComment
    {
        $task = $this->findTaskOrFail($taskId);
        $body = trim($body);
        app(RegrasDaTarefa::class)->conferirPapel([]);
        app(RegrasDaTarefa::class)->conferirTexto($body);

        $comment = McpTaskComment::create([
            'task_id' => $task->task_id,
            'author' => $author,
            'body' => $body,
        ]);

        EventoDaTarefa::log(
            taskId: $task->task_id,
            eventType: 'commented',
            author: $author,
            note: mb_substr($body, 0, 120),
        );

        // Detecta @mentions (formato @username) e gera notificações
        if (preg_match_all('/(?<![\w.@-])@([a-z](?:[a-z0-9._-]*[a-z0-9])?)/i', $body, $mm)) {
            foreach (array_unique($mm[1]) as $mentioned) {
                $userId = $this->resolveUserIdByUsername(strtolower($mentioned));
                if ($userId) {
                    McpInboxNotification::notify(
                        userId: $userId,
                        type: 'mention',
                        taskId: $task->task_id,
                        actorId: $this->resolveUserIdByUsername($author),
                        body: "Mencionou você em " . $task->getDisplayIdAttribute(),
                        payload: ['comment_id' => $comment->id],
                    );
                }
            }
        }

        return $comment;
    }

    /**
     * Cria nova task. Aceita 2 modos:
     *   - canônica (US-XXX-NNN): grava no SPEC.md do módulo
     *   - ad-hoc (Linear-style identifier): só DB, sem SPEC
     *
     * @param  array<string,mixed> $data
     * @return array{task_id: string, identifier: ?string, markdown: ?string, spec_path: ?string, written: bool}
     */
    public function create(array $data): array
    {
        return OtelHelper::spanBiz('project_mgmt.task_crud.create', function () use ($data): array {
            return $this->createInner($data);
        }, [
            'module'      => 'ProjectMgmt',
            'task_module' => (string) ($data['module'] ?? ''),
            'project'     => isset($data['project']) ? strtoupper((string) $data['project']) : '',
            'has_parent'  => isset($data['parent_task_id']) ? 'true' : 'false',
        ]);
    }

    /**
     * Inner create — wrap pra OTel não interceptar lógica.
     *
     * @param  array<string,mixed> $data
     * @return array{task_id: string, identifier: ?string, markdown: ?string, spec_path: ?string, written: bool}
     */
    protected function createInner(array $data): array
    {
        $module = trim((string) ($data['module'] ?? ''));
        $title = trim((string) ($data['title'] ?? ''));
        $projectKey = isset($data['project']) ? strtoupper(trim((string) $data['project'])) : null;

        if ($title === '') {
            throw new \RuntimeException("Campo 'title' é obrigatório.");
        }
        app(RegrasDaTarefa::class)->conferirPapel([]);
        app(RegrasDaTarefa::class)->conferirTexto($title, isset($data['description']) ? (string) $data['description'] : null);

        $project = $projectKey ? McpProject::where('key', $projectKey)->first() : null;

        // Modo canônico: módulo informado + SPEC.md existe
        if ($module !== '' && is_file(base_path("memory/requisitos/{$module}/SPEC.md"))) {
            return $this->createCanonical($module, $title, $data, $project);
        }

        // Modo ad-hoc: precisa de project pra gerar identifier
        if (! $project) {
            throw new \RuntimeException("Sem 'module' canônico, é obrigatório passar 'project' (key existente em mcp_jira_projects).");
        }

        return $this->createAdHoc($title, $data, $project);
    }

    /**
     * Move task entre cycle/epic/component (operação comum no Kanban).
     */
    public function move(string $taskId, array $target, string $author = 'system'): McpTask
    {
        $allowedKeys = ['cycle_id', 'epic_id', 'component_id', 'parent_task_id'];
        $payload = array_intersect_key($target, array_flip($allowedKeys));
        if (empty($payload)) {
            throw new \RuntimeException("tasks-move precisa de pelo menos um destino: " . implode(', ', $allowedKeys));
        }
        $result = $this->update($taskId, $payload, $author);
        return $result['task'];
    }

    /**
     * Cria/atualiza dependência entre 2 tasks.
     * type: blocks | relates | duplicates | clones
     */
    public function link(string $taskId, string $dependsOnTaskId, string $type = 'blocks', string $author = 'system'): McpTaskDependency
    {
        if (! in_array($type, McpTaskDependency::TYPES, true)) {
            throw new \RuntimeException("link type '{$type}' inválido. Permitidos: " . implode(', ', McpTaskDependency::TYPES));
        }

        $task = $this->findTaskOrFail($taskId);
        $target = $this->findTaskOrFail($dependsOnTaskId);

        if ($task->task_id === $target->task_id) {
            throw new \RuntimeException("Task não pode depender de si mesma.");
        }

        $dep = McpTaskDependency::firstOrCreate(
            ['task_id' => $task->task_id, 'depends_on_task_id' => $target->task_id, 'type' => $type],
            ['created_by' => $author],
        );

        if ($dep->wasRecentlyCreated) {
            EventoDaTarefa::log(
                taskId: $task->task_id,
                eventType: 'field_updated',
                author: $author,
                note: "Linked {$type} {$target->task_id}",
            );
        }

        return $dep;
    }

    /**
     * Atualiza assignee + opcionalmente adiciona watchers.
     */
    public function assign(string $taskId, ?string $owner, array $watcherUserIds = [], string $author = 'system'): McpTask
    {
        $result = $this->update($taskId, ['owner' => $owner], $author);
        $task = $result['task'];

        foreach (array_unique($watcherUserIds) as $userId) {
            DB::table('mcp_task_watchers')->updateOrInsert(
                ['task_id' => $task->task_id, 'user_id' => $userId],
                ['created_at' => now(), 'updated_at' => now()],
            );
        }

        return $task;
    }

    /**
     * Aplica bulk update em N tasks de uma vez.
     * Cada task gera 1 evento com bulk_op_id correlacionando.
     *
     * @param  list<string> $taskIds
     * @param  array<string,mixed> $fields
     * @return array{updated: int, errors: list<array{task_id:string,error:string}>}
     */
    public function bulkUpdate(array $taskIds, array $fields, string $author = 'system'): array
    {
        return OtelHelper::spanBiz('project_mgmt.task_crud.bulk_update', function () use ($taskIds, $fields, $author): array {
            $bulkOpId = (string) \Illuminate\Support\Str::uuid();
            $updated = 0;
            $errors = [];

            foreach ($taskIds as $tid) {
                try {
                    // Usa updateInner pra evitar criar span filho por task (N+1 ruído).
                    $this->updateInner($tid, $fields, $author);
                    $updated++;
                } catch (\Throwable $e) {
                    $errors[] = ['task_id' => $tid, 'error' => $e->getMessage()];
                }
            }

            return ['updated' => $updated, 'errors' => $errors, 'bulk_op_id' => $bulkOpId];
        }, [
            'module'      => 'ProjectMgmt',
            'task_count'  => count($taskIds),
            'fields'      => implode(',', array_keys($fields)),
            'author'      => $author,
        ]);
    }

    // ---------- helpers ----------

    protected function findTaskOrFail(string $taskId, bool $forUpdate = false): McpTask
    {
        // forUpdate=true só dentro de DB::transaction (applyLockedUpdate) — pega lock
        // pessimista de linha pra fechar o lost-update. Builder novo por tentativa.
        $q = fn () => $forUpdate ? McpTask::query()->lockForUpdate() : McpTask::query();

        $task = $q()->where('task_id', strtoupper($taskId))->first()
            ?? $q()->where('task_id', $taskId)->first()
            ?? $q()->where('identifier', strtoupper($taskId))->first();

        if (! $task) {
            throw new \RuntimeException("Task '{$taskId}' não encontrada.");
        }
        return $task;
    }

    protected function createCanonical(string $module, string $title, array $data, ?McpProject $project): array
    {
        $specPath = base_path("memory/requisitos/{$module}/SPEC.md");
        $taskId = $this->gerarProximoIdCanonical($module);
        $identifier = $project ? $project->allocateNextIdentifier() : null;

        $owner = $data['owner'] ?? null;
        $sprint = $data['sprint'] ?? null;
        $priority = in_array($data['priority'] ?? 'p2', ['p0', 'p1', 'p2', 'p3'], true)
            ? ($data['priority'] ?? 'p2')
            : 'p2';
        $estimate = isset($data['estimate_h']) ? (float) $data['estimate_h'] : null;
        $blockedBy = $data['blocked_by'] ?? null;
        $desc = trim((string) ($data['description'] ?? ''));
        $type = in_array($data['type'] ?? 'story', McpTask::TYPES, true) ? ($data['type'] ?? 'story') : 'story';

        // Frontmatter
        $fmParts = [
            "owner: " . ($owner ?? '—'),
        ];
        if ($sprint) $fmParts[] = "sprint: {$sprint}";
        $fmParts[] = "priority: {$priority}";
        if ($estimate) $fmParts[] = "estimate: {$estimate}h";
        $fmParts[] = "status: todo";
        $fmParts[] = "type: {$type}";

        $fm = implode(' · ', $fmParts);
        $blockedFm = $blockedBy ? implode(', ', (array) $blockedBy) : '—';
        $idLine = $identifier ? "> identifier: {$identifier}\n" : '';

        $block = "\n### {$taskId} · {$title}\n\n";
        $block .= "> {$fm}\n";
        $block .= "> blocked_by: {$blockedFm}\n";
        $block .= $idLine;
        if ($desc !== '') {
            $block .= "\n{$desc}\n";
        }

        // US-COPI-149: a US nova NASCE no git, nunca no checkout do servidor.
        //
        // A ADR 0144 põe o SPEC como fonte de US nova (o DB é canon de estado
        // vivo — status/owner/sprint/priority). Escrever aqui produzia LIXO: o
        // arquivo vive num checkout que o deploy reseta, e o `git add` que a
        // mensagem instruía teria de rodar NO SERVIDOR, que é proibição Tier 0.
        //
        // Medido em 2026-09-15: 5 US criadas assim foram apagadas pelo pull
        // seguinte (SPEC de 89.531 para 82.068 bytes entre duas leituras) — e a
        // resposta dizia "criada e adicionada" nas cinco.
        //
        // O chamador recebe o markdown e commita no repo canônico; o webhook
        // sincroniza. Mesmo contrato do createAdHoc() logo abaixo.
        $written = false;

        EventoDaTarefa::log(
            taskId: $taskId,
            eventType: 'created',
            author: $data['author'] ?? 'system',
            note: 'Criada via tasks-create canonical (markdown devolvido ao chamador; nao escrito no servidor - US-COPI-149)',
        );

        return [
            'task_id' => $taskId,
            'identifier' => $identifier,
            'markdown' => $block,
            'spec_path' => "memory/requisitos/{$module}/SPEC.md",
            'written' => $written,
        ];
    }

    protected function createAdHoc(string $title, array $data, McpProject $project): array
    {
        $identifier = $data['identifier'] ?? $project->allocateNextIdentifier();
        $taskId = $identifier; // ad-hoc: identifier = task_id

        $payload = [
            'task_id' => $taskId,
            'identifier' => $identifier,
            'project_id' => $project->id,
            'module' => $data['module'] ?? $project->key,
            'title' => $title,
            'description' => $data['description'] ?? null,
            'status' => $data['status'] ?? 'todo',
            'type' => in_array($data['type'] ?? 'task', McpTask::TYPES, true) ? ($data['type'] ?? 'task') : 'task',
            'owner' => $data['owner'] ?? null,
            'sprint' => $data['sprint'] ?? null,
            'priority' => in_array($data['priority'] ?? 'p2', ['p0', 'p1', 'p2', 'p3'], true) ? ($data['priority'] ?? 'p2') : 'p2',
            'epic_id' => $data['epic_id'] ?? null,
            'cycle_id' => $data['cycle_id'] ?? null,
            'component_id' => $data['component_id'] ?? null,
            'parent_task_id' => $data['parent_task_id'] ?? null,
            'story_points' => $data['story_points'] ?? null,
            'estimate_unit' => $data['estimate_unit'] ?? 'points',
            'estimate_value' => $data['estimate_value'] ?? $data['story_points'] ?? null,
            'estimate_h' => $data['estimate_h'] ?? null,
            'due_date' => isset($data['due_date']) ? Carbon::parse($data['due_date']) : null,
            'labels' => $data['labels'] ?? null,
            'custom_fields' => $data['custom_fields'] ?? null,
            'source_path' => 'ad-hoc',
            'parsed_at' => now(),
        ];

        app(RegrasDaTarefa::class)->conferirQuemRecebe(new McpTask($payload), $payload['owner']);
        $task = McpTask::create($payload);

        EventoDaTarefa::log(
            taskId: $taskId,
            eventType: 'created',
            author: $data['author'] ?? 'system',
            note: "Criada via tasks-create ad-hoc (project={$project->key})",
        );

        return [
            'task_id' => $taskId,
            'identifier' => $identifier,
            'markdown' => null,
            'spec_path' => null,
            'written' => false,
        ];
    }

    /**
     * Detecta o prefixo curto do módulo lendo o SPEC.md ('### US-XX-NNN').
     *
     * Convenção do projeto: módulos usam abreviação (ex: RecurringBilling → RB,
     * NfeBrasil → NFE). Sem isso, geraríamos 'US-RECURRINGBILLING-NNN' que não
     * bate com o que o SPEC já tem, e o counter ficaria preso em 001.
     *
     * Fallback: strtoupper($module) — preserva comportamento antigo em módulos
     * sem prefixo curto declarado.
     */
    protected function detectarPrefixoSpec(string $module): string
    {
        $specPath = base_path("memory/requisitos/{$module}/SPEC.md");
        if (is_file($specPath)) {
            $content = (string) @file_get_contents($specPath);
            // #{2,4}: SPECs variam entre ### e #### por US (Cms usa ####); o parser
            // canônico (US_HEADING_REGEX) usa #{2,4}, então casamos igual.
            if (preg_match('/^#{2,4}\s+US-([A-Z]+)-\d+/m', $content, $m)) {
                return $m[1]; // ex: "RB", "NFE", "COPI"
            }
        }
        return strtoupper($module);
    }

    protected function gerarProximoIdCanonical(string $module): string
    {
        $prefix = $this->detectarPrefixoSpec($module);
        $prefixo = "US-{$prefix}-";

        // max(DB, SPEC) cobre os 2 sentidos de drift:
        //   - DB ATRÁS do SPEC: webhook ainda não rodou pro último push, OU o
        //     operador escreveu US-XX-NNN à mão no SPEC.
        //   - DB À FRENTE do SPEC: row órfã criada direto no DB / ad-hoc que nunca
        //     entrou no SPEC. Incidente US-RB-052 (2026-06-20): wagner criou a row
        //     em 2026-05-16 fora do SPEC; reusar o 052 fez o webhook sync casar por
        //     task_id e UPDATE-ar a órfã (ADR 0144), sobrescrevendo title/description
        //     em silêncio. Triagem das órfãs já existentes: `mcp:tasks:orphans`.
        $n = max($this->maiorSequencialNoDb($prefixo), $this->maiorSequencialNoSpec($module, $prefixo)) + 1;

        // Guarda final de colisão: garante por CONSTRUÇÃO que o ID gerado não existe
        // no DB. A aritmética acima pode ser furada por buraco de numeração ou
        // mismatch de prefixo, e confirmar é barato. Avança até achar um slot livre —
        // IDs nunca são reciclados (nem de tasks cancelled/done).
        do {
            $taskId = $prefixo . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
            $n++;
        } while (McpTask::where('task_id', $taskId)->exists());

        return $taskId;
    }

    /**
     * Maior NNN já presente no DB pro prefixo — inclui rows órfãs criadas direto
     * no DB / ad-hoc que nunca entraram no SPEC, e tasks cancelled/done (IDs não
     * são reciclados). Calcula o max em PHP (não em SQL) pra ser portável entre
     * MySQL e SQLite: o `CAST(SUBSTRING(...) AS UNSIGNED)` anterior era MySQL-only,
     * o que deixava esta lógica sem cobertura de teste no CI sqlite.
     */
    protected function maiorSequencialNoDb(string $prefixo): int
    {
        $len = strlen($prefixo);

        return (int) McpTask::where('task_id', 'LIKE', $prefixo . '%')
            ->pluck('task_id')
            ->map(fn (string $id): int => (int) substr($id, $len))
            ->max();
    }

    /**
     * Maior NNN declarado no SPEC.md pro prefixo. Captura 2 formatos (ADR 0134):
     *   1. "### US-XX-NNN ·" (story detalhada — section header)
     *   2. "- US-XX-NNN —"   (placeholder em out-of-scope ou backlog futuro)
     * Antes só pegava headers → 2026-05-11 deu drift em US-WA-053 (placeholder
     * bullet no SPEC.md Whatsapp colidiu com tasks-create).
     */
    protected function maiorSequencialNoSpec(string $module, string $prefixo): int
    {
        $specPath = base_path("memory/requisitos/{$module}/SPEC.md");
        if (! is_file($specPath)) {
            return 0;
        }
        $content = (string) @file_get_contents($specPath);
        // #{2,4} cobre ### E #### (Cms usa ####) — idem US_HEADING_REGEX do parser.
        if (preg_match_all('/(?:^#{2,4}|^-)\s+(?:\S+\s+)?' . preg_quote($prefixo, '/') . '(\d+)/m', $content, $matches)) {
            return max(array_map('intval', $matches[1]));
        }
        return 0;
    }

    /**
     * O motivo de cancelar e os outros textos livres guardados na tarefa: só os que esta mudança traz.
     *
     * @return list<string>
     */
    private static function textosNovos(mixed $novos, mixed $antes): array
    {
        $textos = static fn (mixed $v): array => is_array($v) ? array_values(array_filter(\Illuminate\Support\Arr::flatten($v), is_string(...))) : [];

        return array_values(array_diff($textos($novos), $textos($antes)));
    }

    protected function stringValue(mixed $v): string
    {
        if ($v === null || $v === false) return '';
        if ($v instanceof Carbon) return $v->toDateTimeString();
        if (is_array($v)) return json_encode($v);
        return (string) $v;
    }

    protected function resolveUserIdByUsername(?string $username): ?int
    {
        return app(PessoaDaTarefa::class)->id($username);
    }

    protected function maybeNotifyAssignment(McpTask $task, string $actor): void
    {
        $userId = $this->resolveUserIdByUsername($task->owner);
        if (! $userId) return;
        McpInboxNotification::notify(
            userId: $userId,
            type: 'assigned',
            taskId: $task->task_id,
            actorId: $this->resolveUserIdByUsername($actor),
            body: "Atribuiu " . $task->getDisplayIdAttribute() . " pra você",
        );
    }

    protected function maybeNotifyReview(McpTask $task, string $actor): void
    {
        // Notifica watchers + lead do component (se houver)
        $watcherIds = DB::table('mcp_task_watchers')
            ->where('task_id', $task->task_id)
            ->pluck('user_id')
            ->all();
        foreach ($watcherIds as $uid) {
            McpInboxNotification::notify(
                userId: (int) $uid,
                type: 'review_requested',
                taskId: $task->task_id,
                actorId: $this->resolveUserIdByUsername($actor),
                body: "Revisão solicitada em " . $task->getDisplayIdAttribute(),
            );
        }
    }
}
