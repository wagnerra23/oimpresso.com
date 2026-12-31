<?php

namespace Modules\Essentials\Http\Controllers;

use App\Contracts\Producao\OrdemDaTarefa;
use App\Media;
use App\User;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Essentials\Entities\EssentialsTodoComment;
use Modules\Essentials\Entities\ToDo;
use Modules\Essentials\Http\Requests\ToDoCommentRequest;
use Modules\Essentials\Http\Requests\ToDoStoreRequest;
use Modules\Essentials\Http\Requests\ToDoUpdateRequest;
use Modules\Essentials\Http\Requests\ToDoUploadDocumentRequest;
use Modules\Essentials\Notifications\NewTaskCommentNotification;
use Modules\Essentials\Notifications\NewTaskDocumentNotification;
use Modules\Essentials\Services\ArquivoPrivadoService;
use Modules\Essentials\Services\TodoService;
use Spatie\Activitylog\Models\Activity;

/**
 * ToDoController — versão Inertia (React).
 *
 * Migração das 9 views Blade para 4 Pages React:
 *   - Essentials/Todo/Index  (listagem + filtros + deletar + troca rápida de status)
 *   - Essentials/Todo/Create (form + anexo)
 *   - Essentials/Todo/Edit   (form + anexo)
 *   - Essentials/Todo/Show   (detalhe + tabs: comentários, anexos, atividades, docs compartilhados)
 *
 * Paridade com o Blade preservada (princípio "não perde nada"):
 *   - Comentários (add/delete)
 *   - Uploads de documentos + remoção
 *   - View de Spreadsheets compartilhados (via hook moduleViewPartials)
 *   - Notifications (NewTask, NewTaskComment, NewTaskDocument)
 *   - Activity log
 *   - Scope por business_id + filtro não-admin (só próprias OU atribuídas)
 *   - Permissões Spatie: essentials.{assign,add,edit,delete}_todos
 *   - task_id com prefixo configurável em essentials_settings
 */
class ToDoController extends Controller
{
    protected Util $commonUtil;

    protected ModuleUtil $moduleUtil;

    /**
     * Service thin (Wave J 2026-05-16) — delega scope + parse de data + auth checks.
     * Mantém compat: métodos protected do Controller (scopedQueryForUser, parseDate,
     * authorize*) seguem callable e agora repassam pro Service via composição.
     *
     * @see Modules\Essentials\Services\TodoService
     */
    protected TodoService $todoService;

    public function __construct(Util $commonUtil, ModuleUtil $moduleUtil, ?TodoService $todoService = null)
    {
        $this->commonUtil = $commonUtil;
        $this->moduleUtil = $moduleUtil;
        $this->todoService = $todoService ?? new TodoService($commonUtil, $moduleUtil);
    }

    /**
     * Listagem paginada com filtros. Substitui o DataTables AJAX da versão Blade.
     */
    public function index(Request $request): Response
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $authId = auth()->user()->id;
        $isAdmin = $this->moduleUtil->is_admin(auth()->user(), $businessId);

        $query = ToDo::where('business_id', $businessId)
            ->with([
                'users:id,first_name,last_name,username',
                'assigned_by:id,first_name,last_name,username',
            ]);

        // Não-admin só vê próprias OU atribuídas a ele
        if (! $isAdmin) {
            $query->where(function ($q) use ($authId) {
                $q->where('created_by', $authId)
                    ->orWhereHas('users', function ($inner) use ($authId) {
                        $inner->where('user_id', $authId);
                    });
            });
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->string('priority'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('user_id')) {
            $userId = $request->integer('user_id');
            $query->whereHas('users', fn ($q) => $q->where('user_id', $userId));
        }
        // Range ABERTO, como o protótipo (essenciais-page.jsx:53-58 aceita `de` OU `ate`).
        // O Blade exigia os dois; com um só campo a tela não filtrava e não avisava.
        if ($request->filled('start_date')) {
            $query->whereDate('date', '>=', $request->string('start_date'));
        }
        if ($request->filled('end_date')) {
            $query->whereDate('date', '<=', $request->string('end_date'));
        }

        // Busca do protótipo (`Buscar tarefa ou ID  ·  /`) — lá filtra `tarefa + ref`.
        // Aqui vai ao banco porque a lista é paginada: filtrar só a página seria mentira.
        if ($request->filled('q')) {
            $termo = '%'.$request->string('q').'%';
            $query->where(function ($q) use ($termo) {
                $q->where('task', 'like', $termo)
                    ->orWhere('task_id', 'like', $termo);
            });
        }

        $ordem = $this->ordemValida($request->string('ordem')->toString());

        // Wave 25 D6.a — Inertia::defer em paginate (com transform map) + dropdownUsers
        // (forDropdown DB call). Filtros + statuses/priorities/can ficam eager (UI state).
        return Inertia::render('Essentials/Todo/Index', [
            'todos'           => Inertia::defer(function () use ($query, $ordem) {
                $paginated = $this->aplicarOrdem($query, $ordem)
                    ->paginate(25)
                    ->withQueryString();

                $paginated->getCollection()->transform(fn (ToDo $t) => $this->toRowShape($t));

                return $paginated;
            }),
            'filtros'         => [
                'q'          => $request->string('q')->toString() ?: null,
                'ordem'      => $ordem,
                'status'     => $request->string('status')->toString() ?: null,
                'priority'   => $request->string('priority')->toString() ?: null,
                'user_id'    => $request->integer('user_id') ?: null,
                'start_date' => $request->string('start_date')->toString() ?: null,
                'end_date'   => $request->string('end_date')->toString() ?: null,
            ],
            'assignableUsers' => Inertia::defer(function () use ($businessId) {
                if (! auth()->user()->can('essentials.assign_todos')) {
                    return [];
                }

                return $this->dropdownUsers($businessId);
            }),
            'statuses'        => $this->statusOptions(),
            'priorities'      => $this->priorityOptions(),
            'can'             => $this->policies(),
        ]);
    }

    public function create(): Response
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAdd($businessId);

        $users = [];
        if (auth()->user()->can('essentials.assign_todos') && empty(request()->input('from_calendar'))) {
            $users = $this->dropdownUsers($businessId);
        }

        return Inertia::render('Essentials/Todo/Create', [
            'users'      => $users,
            'ordens'     => Inertia::defer(fn () => app(OrdemDaTarefa::class)->abertas(auth()->user(), $businessId)),
            'statuses'   => $this->statusOptions(),
            'priorities' => $this->priorityOptions(),
            'can'        => $this->policies(),
        ]);
    }

    public function store(ToDoStoreRequest $request): RedirectResponse
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAdd($businessId);

        $settings = request()->session()->get('business.essentials_settings');
        $settings = ! empty($settings) ? json_decode($settings, true) : [];
        $prefix   = ! empty($settings['essentials_todos_prefix']) ? $settings['essentials_todos_prefix'] : '';

        // A gravação mora no Service desde a ADR 0440: a Jana confirma a tarefa
        // pelo mesmo caminho, sem um segundo jeito de criar.
        $todo = $this->todoService->criar($businessId, $request->user(), $request->validated(), $prefix);

        return redirect()
            ->route('todo.show', $todo->id)
            ->with('success', __('essentials::lang.task') . ' ' . $todo->task_id . ' ' . __('lang_v1.added'));
    }

    public function show($id): Response
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $todo = $this->scopedQueryForUser($businessId)
            ->with([
                'assigned_by:id,first_name,last_name,username',
                'users:id,first_name,last_name,username',
                'comments.added_by:id,first_name,last_name,username',
                'media.uploaded_by_user:id,first_name,last_name,username',
            ])
            ->findOrFail($id);

        $activities = Activity::forSubject($todo)
            ->with(['causer:id,first_name,last_name,username'])
            ->latest()
            ->get()
            ->map(fn (Activity $a) => [
                'id'          => $a->id,
                'description' => $a->description,
                'causer_name' => optional($a->causer)->user_full_name ?? '—',
                'created_at'  => optional($a->created_at)->format('Y-m-d H:i'),
            ]);

        return Inertia::render('Essentials/Todo/Show', [
            'todo'       => $this->toDetailShape($todo),
            'comments'   => $todo->comments->map(fn ($c) => $this->toCommentShape($c))->values(),
            'documents'  => $todo->media->map(fn ($m) => $this->toMediaShape($m, $todo))->values(),
            'activities' => $activities,
            'statuses'   => $this->statusOptions(),
            'priorities' => $this->priorityOptions(),
            'can'        => $this->policies(),
        ]);
    }

    public function edit($id): Response
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeEdit($businessId);

        $todo = $this->scopedQueryForUser($businessId)
            ->with(['users:id,first_name,last_name,username'])
            ->findOrFail($id);

        $users = [];
        if (auth()->user()->can('essentials.assign_todos')) {
            $users = $this->dropdownUsers($businessId);
        }

        return Inertia::render('Essentials/Todo/Edit', [
            'todo'       => array_merge($this->toDetailShape($todo), [
                'assigned_user_ids' => $todo->users->pluck('id')->all(),
            ]),
            'users'      => $users,
            'ordens'     => Inertia::defer(fn () => app(OrdemDaTarefa::class)->abertas(auth()->user(), $businessId)),
            'statuses'   => $this->statusOptions(),
            'priorities' => $this->priorityOptions(),
            'can'        => $this->policies(),
        ]);
    }

    public function update(ToDoUpdateRequest $request, $id): RedirectResponse
    {
        $businessId = $this->currentBusinessId();
        $onlyStatus = $request->boolean('only_status');

        if ($onlyStatus) {
            $this->authorizeAccess($businessId);
        } else {
            $this->authorizeEdit($businessId);
        }

        $todo = $this->scopedQueryForUser($businessId)->findOrFail($id);
        $before = $todo->replicate();

        if ($onlyStatus) {
            $todo->update(['status' => $request->string('status')]);
        } else {
            $data = $request->validated();
            $data['date']     = $this->parseDate($data['date']);
            $data['end_date'] = ! empty($data['end_date']) ? $this->parseDate($data['end_date']) : null;
            $data['status']   = $data['status'] ?? 'new';

            $assignees = $data['users'] ?? null;
            unset($data['users']);

            $todo->update($data);

            if (auth()->user()->can('essentials.assign_todos') && $assignees !== null) {
                $todo->users()->sync($assignees);
            }
        }

        $this->commonUtil->activityLog($todo, 'edited', $before);

        $redirect = $onlyStatus
            ? back()
            : redirect()->route('todo.show', $todo->id);

        return $redirect->with('success', __('lang_v1.updated_success'));
    }

    public function destroy($id): RedirectResponse
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeDelete($businessId);

        $isAdmin = $this->moduleUtil->is_admin(auth()->user(), $businessId);
        $query = ToDo::where('business_id', $businessId)->where('id', $id);
        if (! $isAdmin) {
            $query->where('created_by', auth()->user()->id);
        }
        $query->delete();

        return redirect()
            ->route('todo.index')
            ->with('success', __('lang_v1.deleted_success'));
    }

    public function addComment(ToDoCommentRequest $request): RedirectResponse
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $authId = auth()->user()->id;
        $todo = $this->scopedQueryForUser($businessId)
            ->with('users')
            ->findOrFail($request->integer('task_id'));

        $comment = EssentialsTodoComment::create([
            'task_id'    => $todo->id,
            'comment'    => $request->string('comment'),
            'comment_by' => $authId,
        ]);

        $toNotify = $todo->users->filter(fn ($u) => $u->id !== $authId);
        \Notification::send($toNotify, new NewTaskCommentNotification($comment));

        return back()->with('success', __('lang_v1.added'));
    }

    public function deleteComment($id): RedirectResponse
    {
        $this->authorizeAccess($this->currentBusinessId());

        EssentialsTodoComment::where('comment_by', auth()->user()->id)
            ->where('id', $id)
            ->delete();

        return back()->with('success', __('lang_v1.deleted_success'));
    }

    public function uploadDocument(ToDoUploadDocumentRequest $request): RedirectResponse
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $authId = auth()->user()->id;
        $todo = $this->scopedQueryForUser($businessId)
            ->with('users')
            ->findOrFail($request->integer('task_id'));

        // Disco privado (fora de public/uploads): o anexo só sai por `baixarAnexo`, que confere
        // o acesso à tarefa (auditoria Essentials 2026-12-22, A5). Antes ia para
        // public/uploads/media via Media::uploadMedia e abria por URL sem login.
        $arquivos = app(ArquivoPrivadoService::class);
        $nomes = [];
        foreach ((array) $request->file('documents', []) as $arquivo) {
            $nome = $arquivos->guardar($arquivo, 'media', time().'_'.\Illuminate\Support\Str::random(10));
            if ($nome !== null) {
                $nomes[] = $nome;
            }
        }
        Media::attachMediaToModel($todo, $todo->business_id, $nomes, $request);

        $toNotify = $todo->users->filter(fn ($u) => $u->id !== $authId);
        \Notification::send($toNotify, new NewTaskDocumentNotification([
            'task_id'                => $todo->task_id,
            'uploaded_by'            => $authId,
            'id'                     => $todo->id,
            'uploaded_by_user_name'  => auth()->user()->user_full_name,
        ]));

        return back()->with('success', __('lang_v1.added'));
    }

    public function deleteDocument($id): RedirectResponse
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        // Tier 0 (ADR 0093): anexo e tarefa buscados só dentro do business da sessão —
        // id de anexo de outra empresa responde 404, sem tocar no arquivo.
        $media = Media::where('business_id', $businessId)->findOrFail($id);
        if ($media->model_type === ToDo::class) {
            $todo = ToDo::where('business_id', $businessId)->findOrFail($media->model_id);
            $authId = (int) auth()->user()->id;

            // Só quem subiu ou o criador da task podem remover
            if (in_array($authId, [(int) $media->uploaded_by, (int) $todo->created_by], true)) {
                // Media::deleteMedia apaga o arquivo pelo caminho real em disco
                // (uploads/media/<file_name>) — o display_path é URL e o unlink nele falhava calado.
                // O anexo novo mora no disco privado: apaga lá também.
                app(ArquivoPrivadoService::class)->apagar('media', (string) $media->file_name);
                Media::deleteMedia($businessId, $media->id);
            }
        }

        return back()->with('success', __('lang_v1.deleted_success'));
    }

    /**
     * Baixa um anexo da tarefa — só para quem enxerga a tarefa (criador, atribuído ou admin).
     *
     * Serve o anexo novo do disco privado e, por fallback, o antigo de public/uploads/media
     * (auditoria Essentials 2026-12-22, A5). Anexo de outra empresa ou de tarefa alheia é 404.
     */
    public function baixarAnexo($id)
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $media = Media::where('business_id', $businessId)
            ->where('model_type', ToDo::class)
            ->findOrFail($id);
        $this->scopedQueryForUser($businessId)->findOrFail($media->model_id);

        $disco = app(ArquivoPrivadoService::class)->discoCom('media', (string) $media->file_name);
        abort_if($disco === null, 404);

        return $disco->download('media/'.$media->file_name, $media->display_name);
    }

    /**
     * Spreadsheets compartilhadas com a tarefa via hook moduleViewPartials.
     * Retorna JSON pra ser consumido por um Dialog do React (não Inertia render —
     * o Dialog é local à página).
     */
    public function viewSharedDocs($id): JsonResponse
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        // Mesmo escopo do show: criador, atribuído ou admin (auditoria Essentials 2026-12-22, D13).
        $todo = $this->scopedQueryForUser($businessId)->findOrFail($id);

        $moduleData = $this->moduleUtil->getModuleData('getSharedSpreadsheetForGivenData', [
            'business_id' => $businessId,
            'shared_with' => 'todo',
            'shared_id'   => $todo->id,
        ]);

        $sheets = [];
        if (! empty($moduleData['Spreadsheet']) && is_iterable($moduleData['Spreadsheet'])) {
            foreach ($moduleData['Spreadsheet'] as $sheet) {
                $sheets[] = [
                    'id'         => $sheet->id ?? null,
                    'name'       => $sheet->name ?? (string) ($sheet->title ?? '—'),
                    'url'        => $sheet->url ?? null,
                    'created_at' => isset($sheet->created_at) ? (string) $sheet->created_at : null,
                ];
            }
        }

        return response()->json([
            'task_id' => $todo->task_id,
            'sheets'  => $sheets,
        ]);
    }

    // ------------------------------------------------------------------------
    // Helpers privados
    // ------------------------------------------------------------------------

    protected function currentBusinessId(): int
    {
        return (int) (session('business.id') ?: request()->session()->get('user.business_id'));
    }

    /**
     * Converte a data do input (ISO Y-m-d, opcionalmente com hora) em DATETIME MySQL.
     * Tolera formatos configurados no business via uf_date como fallback.
     *
     * Wave J 2026-05-16: delega pro TodoService (D4.a — extrai regra do Controller).
     */
    protected function parseDate(?string $date): ?string
    {
        return $this->todoService->parseDate($date);
    }

    protected function authorizeAccess(int $businessId): void
    {
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($businessId, 'essentials_module'))) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * Pacote do módulo E a permissão pedida (superadmin passa direto).
     *
     * Antes era `if (! (superadmin || pacote) && ! can(X)) abort`: em empresa com o pacote a
     * primeira metade já era falsa e o `abort` nunca rodava — a permissão não valia nada
     * (auditoria Essentials 2026-12-22, A1). O admin da empresa segue passando pelo
     * `Gate::before`, que libera todo `can()` do papel `Admin#{biz}`.
     */
    protected function authorizePacoteEPermissao(int $businessId, string $permissao): void
    {
        $user = auth()->user();
        if ($user->can('superadmin')) {
            return;
        }
        if (! $this->moduleUtil->hasThePermissionInSubscription($businessId, 'essentials_module') || ! $user->can($permissao)) {
            abort(403, 'Unauthorized action.');
        }
    }

    protected function authorizeAdd(int $businessId): void
    {
        $this->authorizePacoteEPermissao($businessId, 'essentials.add_todos');
    }

    protected function authorizeEdit(int $businessId): void
    {
        $this->authorizePacoteEPermissao($businessId, 'essentials.edit_todos');
    }

    protected function authorizeDelete(int $businessId): void
    {
        $this->authorizePacoteEPermissao($businessId, 'essentials.delete_todos');
    }

    /**
     * Wave J 2026-05-16: delega pro TodoService.
     * D4.a — extrai scope multi-tenant + visibility do Controller.
     */
    protected function scopedQueryForUser(int $businessId)
    {
        return $this->todoService->scopedQueryForUser($businessId, auth()->user());
    }

    protected function dropdownUsers(int $businessId): array
    {
        $raw = User::forDropdown($businessId, false);
        // forDropdown retorna array id => nome. Converte pro shape de select.
        return collect($raw)->map(fn ($label, $id) => [
            'id'    => (int) $id,
            'label' => (string) $label,
        ])->values()->all();
    }

    protected function statusOptions(): array
    {
        $map = ToDo::getTaskStatus();
        $out = [];
        foreach ($map as $value => $label) {
            $out[] = ['value' => $value, 'label' => (string) $label];
        }
        return $out;
    }

    protected function priorityOptions(): array
    {
        $map = ToDo::getTaskPriorities();
        $out = [];
        foreach ($map as $value => $label) {
            $out[] = ['value' => $value, 'label' => (string) $label];
        }
        return $out;
    }

    protected function policies(): array
    {
        $u = auth()->user();
        return [
            'add'    => (bool) $u?->can('essentials.add_todos'),
            'edit'   => (bool) $u?->can('essentials.edit_todos'),
            'delete' => (bool) $u?->can('essentials.delete_todos'),
            'assign' => (bool) $u?->can('essentials.assign_todos'),
        ];
    }

    /**
     * Ordenações do protótipo (essenciais-page.jsx:63-68): mais recentes · prazo mais
     * próximo · prioridade · maior esforço. Whitelist — nada vem cru do request.
     */
    protected function ordemValida(string $ordem): string
    {
        return in_array($ordem, ['recentes', 'prazo', 'prioridade', 'horas'], true)
            ? $ordem
            : 'recentes';
    }

    /**
     * @param  Builder<ToDo>  $query
     * @return Builder<ToDo>
     */
    protected function aplicarOrdem(Builder $query, string $ordem): Builder
    {
        return match ($ordem) {
            // NULL por último nos dois: tarefa sem prazo/sem estimativa não encabeça a lista.
            'prazo'      => $query->orderByRaw('end_date IS NULL, end_date ASC'),
            'prioridade' => $query->orderByRaw(
                "FIELD(priority, 'urgent', 'high', 'medium', 'low') = 0, ".
                "FIELD(priority, 'urgent', 'high', 'medium', 'low') ASC"
            ),
            'horas'      => $query->orderByRaw('estimated_hours IS NULL, estimated_hours DESC'),
            default      => $query->orderByDesc('created_at'),
        };
    }

    protected function toRowShape(ToDo $t): array
    {
        return [
            'id'               => $t->id,
            'task_id'          => $t->task_id,
            'task'             => $t->task,
            'status'           => $t->status,
            'priority'         => $t->priority,
            'date'             => optional($t->date)->format('Y-m-d H:i'),
            'end_date'         => optional($t->end_date)->format('Y-m-d H:i'),
            'estimated_hours'  => $t->estimated_hours,
            'assigned_by'      => optional($t->assigned_by)->user_full_name,
            'users'            => $t->users->map(fn ($u) => [
                'id'   => $u->id,
                'name' => $u->user_full_name,
            ])->values(),
            'created_at_human' => optional($t->created_at)->diffForHumans(),
            'created_by'       => $t->created_by,
        ];
    }

    protected function toDetailShape(ToDo $t): array
    {
        // A OS só sai para quem pode vê-la; ligada e sem acesso (ou apagada) vira `os_oculta` (US-ESS-024).
        $os = $t->os_id !== null
            ? app(OrdemDaTarefa::class)->achar(auth()->user(), (int) $t->business_id, (string) $t->os_tipo, (int) $t->os_id)
            : null;

        return [
            'os'              => $os,
            'os_oculta'       => $t->os_id !== null && $os === null,
            'id'              => $t->id,
            'task_id'         => $t->task_id,
            'task'            => $t->task,
            'description'     => $t->description,
            'status'          => $t->status,
            'priority'        => $t->priority,
            'date'            => optional($t->date)->format('Y-m-d H:i'),
            'end_date'        => optional($t->end_date)->format('Y-m-d H:i'),
            'estimated_hours' => $t->estimated_hours,
            'created_by'      => $t->created_by,
            'created_at'      => optional($t->created_at)->format('Y-m-d H:i'),
            'updated_at'      => optional($t->updated_at)->format('Y-m-d H:i'),
            'assigned_by'     => [
                'id'   => optional($t->assigned_by)->id,
                'name' => optional($t->assigned_by)->user_full_name,
            ],
            'users'           => $t->users->map(fn ($u) => [
                'id'   => $u->id,
                'name' => $u->user_full_name,
            ])->values(),
        ];
    }

    protected function toCommentShape(EssentialsTodoComment $c): array
    {
        return [
            'id'               => $c->id,
            'comment'          => $c->comment,
            'author_id'        => $c->comment_by,
            'author_name'      => optional($c->added_by)->user_full_name ?? '—',
            'created_at'       => optional($c->created_at)->format('Y-m-d H:i'),
            'created_at_human' => optional($c->created_at)->diffForHumans(),
            'can_delete'       => $c->comment_by === auth()->user()->id,
        ];
    }

    protected function toMediaShape(Media $m, ToDo $todo): array
    {
        $authId = auth()->user()->id;
        return [
            'id'            => $m->id,
            'name'          => $m->display_name,
            'description'   => $m->description,
            // Pela rota que confere o acesso — nunca a URL pública de public/uploads/media.
            'url'           => url('/essentials/todo/anexo/'.$m->id),
            'uploaded_by'   => optional($m->uploaded_by_user)->user_full_name ?? '',
            'uploaded_at'   => optional($m->created_at)->format('Y-m-d H:i'),
            'can_delete'    => in_array($authId, [$m->uploaded_by, $todo->created_by], true),
        ];
    }
}
