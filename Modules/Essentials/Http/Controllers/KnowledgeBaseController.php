<?php

namespace Modules\Essentials\Http\Controllers;

use App\User;
use App\Util\HtmlSanitizer;
use App\Utils\ModuleUtil;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Essentials\Entities\KnowledgeBase;
use Modules\Essentials\Http\Requests\StoreKnowledgeBaseRequest;

/**
 * KnowledgeBaseController — versão Inertia.
 *
 * Hierarquia em 3 níveis:
 *   knowledge_base (livro)
 *     └── section (capítulo)
 *           └── article (artigo)
 *
 * Paridade com Blade preservada:
 *   - Scope por business_id
 *   - Visibilidade: público, só criador, ou lista de users (share_with=only_with)
 *   - CRUD completo
 *   - Hierarquia eager-loaded (children + children.children)
 */
class KnowledgeBaseController extends Controller
{
    protected ModuleUtil $moduleUtil;

    public function __construct(ModuleUtil $moduleUtil)
    {
        $this->moduleUtil = $moduleUtil;
    }

    public function index(): Response
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $userId = auth()->user()->id;

        // Wave 25 D6.a — Inertia::defer em books (eager-load 2 níveis children + ACL where +
        // map toBookShape recursivo). Custo proporcional ao depth da árvore KB.
        return Inertia::render('Essentials/Knowledge/Index', [
            'books' => Inertia::defer(fn () => KnowledgeBase::where('business_id', $businessId)
                ->where('kb_type', 'knowledge_base')
                ->whereNull('parent_id')
                ->with(['children', 'children.children'])
                ->where(function ($query) use ($userId) {
                    $query->whereHas('users', function ($q) use ($userId) {
                        $q->where('user_id', $userId);
                    })
                        ->orWhere('created_by', $userId)
                        ->orWhere('share_with', 'public');
                })
                ->orderBy('title')
                ->get()
                ->map(fn (KnowledgeBase $k) => $this->toBookShape($k))
                ->values()),
        ]);
    }

    public function create(Request $request): Response
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $parent = null;
        $users = [];

        if ($request->filled('parent')) {
            $parent = KnowledgeBase::where('business_id', $businessId)
                ->findOrFail($request->input('parent'));
            $this->exigirAcessoAoLivro($parent, $businessId);
        } else {
            $users = $this->dropdownUsers($businessId);
        }

        return Inertia::render('Essentials/Knowledge/Create', [
            'parent' => $parent ? [
                'id'      => $parent->id,
                'title'   => $parent->title,
                'kb_type' => $parent->kb_type,
            ] : null,
            'users'  => $users,
        ]);
    }

    public function store(StoreKnowledgeBaseRequest $request): RedirectResponse
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $validated = $request->validated();

        // Lote 2.2 (auditoria 2026-12-22, D21): o tipo sai do pai, nunca do cliente. Antes o
        // `kb_type` do request era gravado como veio, e dava para criar um 4º nível
        // (filho de artigo) ou um livro pendurado em seção. Regra do charter Create.
        $parentId = $validated['parent_id'] ?? null;
        $pai = $parentId === null ? null
            : KnowledgeBase::where('business_id', $businessId)->findOrFail($parentId);
        if ($pai !== null) {
            $this->exigirAcessoAoLivro($pai, $businessId);
        }
        $kbType = $this->tipoDoFilho($pai?->kb_type);

        if ($kbType === null) {
            throw ValidationException::withMessages([
                'parent_id' => 'Um artigo não pode ter itens dentro dele.',
            ]);
        }

        $data = [
            'business_id' => $businessId,
            'created_by'  => $request->user()->id,
            'title'       => $validated['title'],
            'content'     => $validated['content'] ?? null,
            'kb_type'     => $kbType,
            'parent_id'   => $parentId,
            'share_with'  => $validated['share_with'] ?? null,
        ];

        $kb = KnowledgeBase::create($data);

        if ($kb->kb_type === 'knowledge_base' && $kb->share_with === 'only_with') {
            $kb->users()->sync($validated['user_ids'] ?? []);
        }

        return redirect()
            ->route('knowledge-base.show', $kb->id)
            ->with('success', __('lang_v1.success'));
    }

    public function show($id): Response
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $obj = KnowledgeBase::where('business_id', $businessId)
            ->with(['children', 'children.children', 'users'])
            ->findOrFail($id);
        $this->exigirAcessoAoLivro($obj, $businessId);

        // Descobre qual é o "livro" de topo para renderizar o sidebar
        if ($obj->kb_type === 'knowledge_base') {
            $book = $obj;
            $sectionId = null;
            $articleId = null;
        } elseif ($obj->kb_type === 'section') {
            $book = KnowledgeBase::where('business_id', $businessId)
                ->with(['children', 'children.children'])
                ->findOrFail($obj->parent_id);
            $sectionId = $obj->id;
            $articleId = null;
        } else { // article
            $section = KnowledgeBase::where('business_id', $businessId)
                ->findOrFail($obj->parent_id);
            $book = KnowledgeBase::where('business_id', $businessId)
                ->with(['children', 'children.children'])
                ->findOrFail($section->parent_id);
            $sectionId = $section->id;
            $articleId = $obj->id;
        }

        return Inertia::render('Essentials/Knowledge/Show', [
            'item' => [
                'id'         => $obj->id,
                'title'      => $obj->title,
                'content'    => HtmlSanitizer::clean($obj->content),
                'kb_type'    => $obj->kb_type,
                'share_with' => $obj->share_with,
                'shared_users' => $obj->users->map(fn ($u) => $u->user_full_name)->values(),
                'created_by' => $obj->created_by,
                'parent_id'  => $obj->parent_id,
            ],
            'book'      => $this->toBookShape($book),
            'sectionId' => $sectionId,
            'articleId' => $articleId,
        ]);
    }

    public function edit($id): Response
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $kb = KnowledgeBase::where('business_id', $businessId)
            ->with(['users:id,first_name,last_name,username'])
            ->findOrFail($id);
        $this->exigirAcessoAoLivro($kb, $businessId);

        $users = [];
        if ($kb->kb_type === 'knowledge_base') {
            $users = $this->dropdownUsers($businessId);
        }

        return Inertia::render('Essentials/Knowledge/Edit', [
            'kb' => [
                'id'              => $kb->id,
                'title'           => $kb->title,
                'content'         => $kb->content,
                'kb_type'         => $kb->kb_type,
                'parent_id'       => $kb->parent_id,
                'share_with'      => $kb->share_with,
                'assigned_user_ids' => $kb->users->pluck('id')->all(),
            ],
            'users' => $users,
        ]);
    }

    public function update(Request $request, $id): RedirectResponse
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $validated = $request->validate([
            'title'      => 'required|string|max:255',
            'content'    => 'nullable|string',
            'share_with' => 'nullable|in:public,only_with',
            'user_ids'   => 'nullable|array',
            // Lote 2.1 (auditoria 2026-12-22, D3): só usuário da empresa da sessão.
            'user_ids.*' => ['integer', Rule::exists('users', 'id')->where('business_id', $businessId)],
        ]);

        $kb = KnowledgeBase::where('business_id', $businessId)->findOrFail($id);
        $this->exigirAcessoAoLivro($kb, $businessId);
        $kb->update([
            'title'      => $validated['title'],
            'content'    => $validated['content'] ?? null,
            'share_with' => $validated['share_with'] ?? null,
        ]);

        if ($kb->kb_type === 'knowledge_base' && $kb->share_with === 'only_with') {
            $kb->users()->sync($validated['user_ids'] ?? []);
        }

        return redirect()
            ->route('knowledge-base.show', $kb->id)
            ->with('success', __('lang_v1.success'));
    }

    public function destroy(Request $request, $id): RedirectResponse
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        // Quem apaga é quem escreveu ou o administrador, a mesma regra das tarefas,
        // e antes disso precisa ter acesso ao livro.
        $material = KnowledgeBase::where('business_id', $businessId)->findOrFail($id);
        $this->exigirAcessoAoLivro($material, $businessId);
        abort_unless((int) $material->created_by === (int) auth()->user()->id
            || $request->user()->hasRole('Admin#'.$businessId), 403, 'Unauthorized action.');
        $material->delete();

        return redirect()
            ->route('knowledge-base.index')
            ->with('success', __('lang_v1.deleted_success'));
    }

    // ------------------------------------------------------------------------

    protected function toBookShape(KnowledgeBase $k): array
    {
        return [
            'id'          => $k->id,
            'title'       => $k->title,
            'content'     => HtmlSanitizer::clean($k->content),
            'kb_type'     => $k->kb_type,
            'share_with'  => $k->share_with,
            'children'    => $k->relationLoaded('children')
                ? $k->children->map(fn ($section) => [
                    'id'       => $section->id,
                    'title'    => $section->title,
                    'content'  => HtmlSanitizer::clean($section->content),
                    'kb_type'  => $section->kb_type,
                    'children' => $section->relationLoaded('children')
                        ? $section->children->map(fn ($article) => [
                            'id'      => $article->id,
                            'title'   => $article->title,
                            'kb_type' => $article->kb_type,
                        ])->values()
                        : [],
                ])->values()
                : [],
        ];
    }

    /** Livro → seção → artigo. Abaixo de artigo não há nível: devolve null. */
    protected function tipoDoFilho(?string $tipoDoPai): ?string
    {
        return match ($tipoDoPai) {
            null             => 'knowledge_base',
            'knowledge_base' => 'section',
            'section'        => 'article',
            default          => null,
        };
    }

    /**
     * B2 (auditoria 2026-12-22, decisão [W] "Sim, barrar"): quem chega pelo link a um livro,
     * seção ou artigo segue a regra da lista (`index`): o livro de topo é público, ou eu o
     * criei, ou estou na lista de acesso dele. O administrador da empresa também abre, como já
     * abria e como já pode apagar. Seção e artigo não têm visibilidade própria (charter Create,
     * Non-Goal), então a regra é a do livro de topo.
     */
    protected function exigirAcessoAoLivro(KnowledgeBase $no, int $businessId): void
    {
        $livro = $no;
        for ($nivel = 0; $livro->parent_id !== null && $nivel < 3; $nivel++) {
            $livro = KnowledgeBase::where('business_id', $businessId)->findOrFail($livro->parent_id);
        }

        $userId = (int) auth()->user()->id;
        $pode = $livro->share_with === 'public'
            || (int) $livro->created_by === $userId
            || $livro->users()->where('user_id', $userId)->exists()
            || auth()->user()->hasRole('Admin#'.$businessId);

        if (! $pode) {
            abort(403, 'Unauthorized action.');
        }
    }

    protected function dropdownUsers(int $businessId): array
    {
        return collect(User::forDropdown($businessId, false))
            ->map(fn ($label, $id) => ['id' => (int) $id, 'label' => (string) $label])
            ->values()->all();
    }

    protected function currentBusinessId(): int
    {
        return (int) (session('business.id') ?: request()->session()->get('user.business_id'));
    }

    protected function authorizeAccess(int $businessId): void
    {
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($businessId, 'essentials_module'))) {
            abort(403, 'Unauthorized action.');
        }
    }
}
