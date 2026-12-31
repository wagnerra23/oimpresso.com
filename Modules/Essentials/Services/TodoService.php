<?php

declare(strict_types=1);

namespace Modules\Essentials\Services;

use App\User;
use App\Util\OtelHelper;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Essentials\Entities\ToDo;
use Modules\Essentials\Notifications\NewTaskNotification;

/**
 * TodoService — Service thin extraído de ToDoController (D4.a ratio).
 *
 * Wave J 2026-05-16: dimensão D4.a (Services/Controllers) estava 0/19 — esse Service
 * é o primeiro passo do Boost Essentials 54→65. Mantém Controller stable
 * (sem breaking change) via composição: Controller injeta Service e delega
 * scopes + parsing + auth checks.
 *
 * Responsabilidades:
 *  - Build query scoped por business_id + permission do user (admin vs criador/atribuído)
 *  - Parse de datas (Y-m-d HH:ii com fallback uf_date)
 *  - Verificação 4 níveis de autorização: access / add / edit / delete
 *
 * NÃO faz (intencional, thin Service):
 *  - Render Inertia (responsabilidade Controller)
 *  - Notifications (Controller dispara)
 *  - Activity log (Controller chama Util::activityLog)
 *  - Sync de assignees (Controller fluxo Eloquent direto)
 *
 * ADR 0093: business_id sempre scopado (Tier 0 IRREVOGÁVEL multi-tenant).
 * ADR 0101: tests biz=1 (Wagner WR2) e biz=99 (fictício). NUNCA biz=4.
 *
 * @see Modules\Essentials\Http\Controllers\ToDoController
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 */
class TodoService
{
    public function __construct(
        protected Util $commonUtil,
        protected ModuleUtil $moduleUtil,
    ) {
    }

    /**
     * Query base scoped por business_id + visibility do user (admin vê tudo,
     * não-admin só próprias OU atribuídas).
     */
    public function scopedQueryForUser(int $businessId, Model $user): Builder
    {
        $query = ToDo::where('business_id', $businessId);
        $isAdmin = $this->moduleUtil->is_admin($user, $businessId);

        if (! $isAdmin) {
            $authId = $user->id;
            $query->where(function ($q) use ($authId) {
                $q->where('created_by', $authId)
                    ->orWhereHas('users', function ($inner) use ($authId) {
                        $inner->where('user_id', $authId);
                    });
            });
        }

        return $query;
    }

    /**
     * Parse data do input (Y-m-d ou Y-m-d HH:ii) em DATETIME MySQL.
     * Tolera formato configurado no business via uf_date como fallback.
     */
    public function parseDate(?string $date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }

        try {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            try {
                return $this->commonUtil->uf_date($date, true);
            } catch (\Throwable $e2) {
                return null;
            }
        }
    }

    /**
     * Verifica acesso ao módulo (subscription + permissão).
     * Retorna false → Controller deve abort(403).
     */
    public function canAccess(Model $user, int $businessId): bool
    {
        return (bool) ($user->can('superadmin')
            || $this->moduleUtil->hasThePermissionInSubscription($businessId, 'essentials_module'));
    }

    /**
     * Verifica permissão de criar — superadmin OU subscription + add_todos.
     */
    public function canAdd(Model $user, int $businessId): bool
    {
        return $this->canAccess($user, $businessId)
            && (bool) ($user->can('superadmin') || $user->can('essentials.add_todos'));
    }

    /**
     * Verifica permissão de editar — superadmin OU subscription + edit_todos.
     */
    public function canEdit(Model $user, int $businessId): bool
    {
        return $this->canAccess($user, $businessId)
            && (bool) ($user->can('superadmin') || $user->can('essentials.edit_todos'));
    }

    /**
     * Verifica permissão de deletar — superadmin OU subscription + delete_todos.
     */
    public function canDelete(Model $user, int $businessId): bool
    {
        return $this->canAccess($user, $businessId)
            && (bool) ($user->can('superadmin') || $user->can('essentials.delete_todos'));
    }

    /**
     * Garante que assignees nunca fiquem vazios — fallback pro criador.
     * Centraliza a regra que estava espalhada no Controller::store().
     */
    public function resolveAssignees(Model $user, array $requestedAssignees, int $createdBy): array
    {
        if (! $user->can('essentials.assign_todos') || empty($requestedAssignees)) {
            return [$createdBy];
        }

        return $requestedAssignees;
    }

    /**
     * Cria a tarefa: o mesmo caminho para a tela e para a Jana (ADR 0440).
     *
     * Extraído de `ToDoController::store` sem mudar o comportamento: número de
     * referência, atribuídos (cai no autor sem `essentials.assign_todos`),
     * activity log e aviso aos atribuídos. Quem chama já checou `canAdd()`.
     * `$businessId` vem do servidor (sessão ou proposta), nunca do input.
     *
     * @param array<string, mixed> $data campos validados de `ToDoStoreRequest`
     * @param bool $podeFicarSemResponsavel quem pode atribuir e não escolheu ninguém deixa a tarefa para alguém assumir (US-PCP-037)
     */
    public function criar(int $businessId, Model $user, array $data, string $prefix = '', bool $podeFicarSemResponsavel = false): ToDo
    {
        $createdBy = (int) $user->getKey();

        $data['date']        = $this->parseDate($data['date'] ?? null);
        $data['end_date']    = ! empty($data['end_date']) ? $this->parseDate($data['end_date']) : null;
        $data['business_id'] = $businessId;
        $data['created_by']  = $createdBy;
        $data['status']      = $data['status'] ?? 'new';

        $assignees = $podeFicarSemResponsavel && empty($data['users']) && $user instanceof User && $user->can('essentials.assign_todos')
            ? []
            : $this->resolveAssignees($user, $data['users'] ?? [], $createdBy);
        unset($data['users']);

        $refCount        = $this->commonUtil->setAndGetReferenceCount('essentials_todos', $businessId);
        $data['task_id'] = $this->commonUtil->generateReferenceNumber('essentials_todos', $refCount, $businessId, $prefix);

        $todo = ToDo::create($data);
        $todo->users()->sync($assignees);

        $this->commonUtil->activityLog($todo, 'added');

        // users() sem tipo de retorno não deixa o Larastan resolver a propriedade mágica `$todo->users`;
        // a consulta explícita traz a mesma coleção.
        $toNotify = $todo->users()->get()->filter(fn ($u) => $u->id !== $createdBy);
        \Notification::send($toNotify, new NewTaskNotification($todo));

        return $todo;
    }

    /**
     * Pessoas ativas da empresa, pelo nome: quem pode ser responsável por uma tarefa.
     *
     * @return Builder<User>
     */
    public function pessoasDaEmpresa(int $businessId): Builder
    {
        $q = User::query()->where('business_id', $businessId);
        if (Schema::hasColumn('users', 'user_type')) {
            $q->where('user_type', 'user');
        }
        if (Schema::hasColumn('users', 'status')) {
            $q->where(fn ($w) => $w->whereNull('status')->orWhere('status', '!=', 'inactive'));
        }

        return $q->orderBy('first_name')->select(['id', 'first_name', 'last_name', 'username']);
    }

    /** Prefixo do número da tarefa, o mesmo que a tela usa (Configurações do Essentials). */
    public function prefixo(int $businessId): string
    {
        $json = DB::table('business')->where('id', $businessId)->value('essentials_settings');
        $cfg = is_string($json) ? (array) json_decode($json, true) : [];

        return (string) ($cfg['essentials_todos_prefix'] ?? '');
    }

    /**
     * Lista todos paginated scoped — hot-path D9 OTel instrumented.
     *
     * Wave 12 D9 — span `essentials.todo.list_paginated` com business_id Tier 0
     * + user_id pra correlação de query lenta. Zero-cost se OTel desligado
     * (config('otel.enabled')=false em Hostinger; ativa apenas CT 100 collector).
     *
     * @param int $perPage default 25 (compat DataTables)
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    public function listPaginatedForUser(int $businessId, Model $user, int $perPage = 25)
    {
        return OtelHelper::spanBiz('essentials.todo.list_paginated', function () use ($businessId, $user, $perPage) {
            return $this->scopedQueryForUser($businessId, $user)
                ->orderBy('id', 'desc')
                ->paginate($perPage);
        }, [
            'user_id'  => $user->id,
            'per_page' => $perPage,
        ]);
    }

    /**
     * Carrega ToDo scoped + checa permissão own/all. Span `essentials.todo.find_scoped`.
     */
    public function findScopedOrNull(int $id, int $businessId, Model $user): ?ToDo
    {
        return OtelHelper::spanBiz('essentials.todo.find_scoped', function () use ($id, $businessId, $user) {
            return $this->scopedQueryForUser($businessId, $user)
                ->where('id', $id)
                ->first();
        }, [
            'todo_id' => $id,
            'user_id' => $user->id,
        ]);
    }
}
