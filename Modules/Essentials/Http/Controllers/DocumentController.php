<?php

namespace Modules\Essentials\Http\Controllers;

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Essentials\Entities\Document;
use Modules\Essentials\Entities\DocumentShare;
use Modules\Essentials\Http\Requests\StoreDocumentRequest;
use Modules\Essentials\Services\ArquivoPrivadoService;

/**
 * DocumentController — versão Inertia.
 *
 * Paridade com Blade preservada:
 *   - Listagem com 2 tipos: "document" (arquivo físico) e "memos" (texto)
 *   - Upload de arquivo no disco privado `essentials_privado` (documents/), fora do webroot;
 *     o arquivo antigo em public/uploads/documents segue lido por fallback (ArquivoPrivadoService)
 *   - Share por usuário ou role (DocumentShare) — carregado no Dialog do React
 *   - Download restrito a criador OU usuário/role compartilhado
 *   - Scope por business_id
 *
 * A Page React `Essentials/Documents/Index` apresenta as duas listas
 * (arquivos + memos) em tabs internas. Cada linha faz JOIN com
 * `essentials_document_shares` para expor com quem já foi compartilhado.
 */
class DocumentController extends Controller
{
    protected ModuleUtil $moduleUtil;

    public function __construct(ModuleUtil $moduleUtil)
    {
        $this->moduleUtil = $moduleUtil;
    }

    public function index(Request $request): Response
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $userId = auth()->user()->id;
        $roleId = optional(User::find($userId)->roles()->first())->id;

        // Wave 25 D6.a — Inertia::defer em fetchByType (JOIN + GROUP BY + map por tipo)
        // Tab inicial decide qual lista renderiza primeiro; o outro tab carrega lazy.
        return Inertia::render('Essentials/Documents/Index', [
            'documents'  => Inertia::defer(fn () => $this->fetchByType($businessId, $userId, $roleId, 'document')),
            'memos'      => Inertia::defer(fn () => $this->fetchByType($businessId, $userId, $roleId, 'memos')),
            'initialTab' => $request->string('type')->toString() === 'memos' ? 'memos' : 'documents',
            'me'         => $userId,
        ]);
    }

    public function store(StoreDocumentRequest $request): RedirectResponse
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        // FormRequest aplica regras condicionais (memos vs document) — aqui só
        // decidimos o storage path baseado na presença de 'body'.
        $type = $request->has('body') ? 'memos' : 'document';

        if ($type === 'document') {
            // Disco privado (fora de public/uploads): o arquivo só sai pelo `download`, que
            // confere dono ou compartilhamento (auditoria Essentials 2026-12-22, A5).
            $name = app(ArquivoPrivadoService::class)->guardar($request->file('name'), 'documents', (string) time());
        } else {
            $name = $request->string('name');
        }

        Document::create([
            'business_id' => $businessId,
            'user_id'     => $request->user()->id,
            'type'        => $type,
            'name'        => $name,
            'description' => $type === 'memos'
                ? $request->string('body')
                : $request->input('description'),
        ]);

        return redirect()
            ->route('document.index', $type === 'memos' ? ['type' => 'memos'] : [])
            ->with('success', __('lang_v1.success'));
    }

    public function show(Request $request, $id)
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $memo = Document::where('business_id', $businessId)->findOrFail($id);
        // Mesma regra do download: só o autor ou quem recebeu o compartilhamento lê o
        // corpo do memo (auditoria Essentials 2026-12-22, D4).
        if (! $this->podeAcessar($memo)) {
            abort(403);
        }

        return response()->json([
            'id'          => $memo->id,
            'name'        => $memo->name,
            'description' => $memo->description,
            'type'        => $memo->type,
            'created_at'  => optional($memo->created_at)->format('Y-m-d H:i'),
        ]);
    }

    public function edit()
    {
        return Inertia::location('/essentials/document');
    }

    public function update(Request $request)
    {
        return back();
    }

    public function destroy(Request $request, $id): RedirectResponse
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $userId = auth()->user()->id;
        $document = Document::where('business_id', $businessId)->find($id);

        if ($document && $document->user_id === $userId) {
            // Charter: remover apaga junto os compartilhamentos (UC-EDOC-04). O $document
            // já veio filtrado por business_id, então o document_id é do tenant da sessão;
            // o global scope do DocumentShare (via parent) reforça. Shares antes do doc:
            // o scope resolve o tenant pelo parent, que precisa ainda existir.
            DB::transaction(function () use ($document) {
                DocumentShare::where('document_id', $document->id)->delete();
                $document->delete();
            });

            if ($document->type === 'document') {
                app(ArquivoPrivadoService::class)->apagar('documents', (string) $document->name);
            }
        }

        return back()->with('success', __('lang_v1.deleted_success'));
    }

    public function download(Request $request, $id)
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $document = Document::where('business_id', $businessId)->findOrFail($id);

        if (! $this->podeAcessar($document)) {
            abort(403);
        }

        $file = explode('_', $document->name, 2);
        $fileName = $file[1] ?? $document->name;

        $disco = app(ArquivoPrivadoService::class)->discoCom('documents', (string) $document->name);
        abort_if($disco === null, 404);

        return $disco->download('documents/' . $document->name, $fileName);
    }

    // ------------------------------------------------------------------------

    /**
     * Autor do documento, ou usuário/papel com quem ele foi compartilhado. Regra única de
     * `show` (corpo do memo) e `download` (arquivo); o `$document` já vem da empresa da sessão.
     */
    protected function podeAcessar(Document $document): bool
    {
        $userId = (int) auth()->user()->id;
        if ((int) $document->user_id === $userId) {
            return true;
        }

        $roleId = optional(User::find($userId)->roles()->first())->id;

        return DocumentShare::where('document_id', $document->id)
            ->where(function ($query) use ($userId, $roleId) {
                $query->where(function ($q) use ($userId) {
                    $q->where('value_type', 'user')->where('value', $userId);
                });
                if ($roleId !== null) {
                    $query->orWhere(function ($q) use ($roleId) {
                        $q->where('value_type', 'role')->where('value', $roleId);
                    });
                }
            })
            ->exists();
    }

    protected function fetchByType(int $businessId, int $userId, ?int $roleId, string $type): array
    {
        // Documentos criados por mim + compartilhados comigo (via user ou role)
        $documents = Document::leftJoin('essentials_document_shares', 'essentials_documents.id', '=', 'essentials_document_shares.document_id')
            ->join('users', 'essentials_documents.user_id', '=', 'users.id')
            ->where('essentials_documents.business_id', $businessId)
            ->where('essentials_documents.type', $type)
            ->where(function ($q) use ($userId, $roleId) {
                $q->where('essentials_documents.user_id', $userId);
                $q->orWhere(function ($inner) use ($userId) {
                    $inner->where('essentials_document_shares.value', $userId)
                        ->where('essentials_document_shares.value_type', 'user');
                });
                if ($roleId !== null) {
                    $q->orWhere(function ($inner) use ($roleId) {
                        $inner->where('essentials_document_shares.value', $roleId)
                            ->where('essentials_document_shares.value_type', 'role');
                    });
                }
            })
            ->select(
                'essentials_documents.id',
                'essentials_documents.name',
                'essentials_documents.description',
                'essentials_documents.type',
                'essentials_documents.user_id',
                'essentials_documents.created_at',
                'users.first_name',
                'users.last_name'
            )
            ->groupBy('essentials_documents.id')
            ->orderByDesc('essentials_documents.created_at')
            ->get();

        return $documents->map(function ($row) use ($userId, $type) {
            $file = explode('_', (string) $row->name, 2);
            $displayName = $type === 'document' ? ($file[1] ?? $row->name) : $row->name;

            return [
                'id'            => $row->id,
                'name'          => $row->name,                 // raw (pra download URL)
                'display_name'  => $displayName,               // sem prefix de timestamp
                'description'   => $row->description,
                'type'          => $row->type,
                'user_id'       => $row->user_id,
                'is_mine'       => $row->user_id === $userId,
                'shared_by'     => trim(($row->first_name ?? '') . ' ' . ($row->last_name ?? '')),
                'created_at'    => optional($row->created_at)->format('Y-m-d H:i'),
                // Onda F-backend (2026-12-14): tamanho lido do arquivo em disco — não há coluna.
                'size_bytes'    => $type === 'document' ? $this->tamanhoNoDisco((string) $row->name) : null,
            ];
        })->values()->all();
    }

    /**
     * Bytes do arquivo de `documents/<name>` — no disco privado ou, para o arquivo antigo, no
     * `local` (o mesmo lugar de onde o `download` serve). `null` quando o arquivo não existe ou o nome sai da pasta — ausência,
     * nunca zero fabricado.
     */
    protected function tamanhoNoDisco(string $name): ?int
    {
        try {
            $disco = app(ArquivoPrivadoService::class)->discoCom('documents', $name);

            return $disco !== null ? (int) $disco->size('documents/' . $name) : null;
        } catch (\Throwable $e) {
            return null;
        }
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
