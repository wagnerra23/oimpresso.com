<?php

namespace Modules\Essentials\Http\Controllers;

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Essentials\Entities\Document;
use Modules\Essentials\Entities\DocumentShare;
use Modules\Essentials\Notifications\DocumentShareNotification;

/**
 * DocumentShareController — endpoint JSON (consumido pelo Dialog React).
 *
 * `edit` retorna a lista de usuários, roles e quem já está compartilhado.
 * `update` sincroniza os shares (cria/remove/notifica).
 *
 * Só o DONO do documento (ou o admin da empresa) vê e altera o compartilhamento, e só
 * com usuários e papéis da MESMA empresa (auditoria Essentials 2026-12-22, A4 · ADR 0093).
 * Sem a checagem de dono, qualquer colaborador se incluía no share de um arquivo alheio
 * e passava no `DocumentController::download`.
 */
class DocumentShareController extends Controller
{
    protected ModuleUtil $moduleUtil;

    public function __construct(ModuleUtil $moduleUtil)
    {
        $this->moduleUtil = $moduleUtil;
    }

    public function edit($id): JsonResponse
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $users = collect(User::forDropdown($businessId, false))
            ->map(fn ($label, $uid) => ['id' => (int) $uid, 'label' => (string) $label])
            ->values()->all();

        $roles = collect($this->moduleUtil->getDropdownForRoles($businessId))
            ->map(fn ($label, $rid) => ['id' => (int) $rid, 'label' => (string) $label])
            ->values()->all();

        $document = Document::where('business_id', $businessId)->findOrFail($id);
        $this->authorizeOwner($document, $businessId);

        $shared = DocumentShare::where('document_id', $document->id)->get()->groupBy('value_type');
        $sharedUsers = isset($shared['user']) ? $shared['user']->pluck('value')->map(fn ($v) => (int) $v)->all() : [];
        $sharedRoles = isset($shared['role']) ? $shared['role']->pluck('value')->map(fn ($v) => (int) $v)->all() : [];

        return response()->json([
            'users' => $users,
            'roles' => $roles,
            'shared_user_ids' => $sharedUsers,
            'shared_role_ids' => $sharedRoles,
            'document_id' => (int) $id,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAccess($businessId);

        $request->validate([
            'document_id' => ['required', 'integer', Rule::exists('essentials_documents', 'id')->where('business_id', $businessId)],
        ]);
        $document = Document::where('business_id', $businessId)->findOrFail((int) $request->input('document_id'));
        // Dono antes de validar os destinatários: quem não é dono recebe 403, não 422.
        $this->authorizeOwner($document, $businessId);

        $validated = $request->validate([
            'user'   => 'nullable|array',
            'user.*' => ['integer', Rule::exists('users', 'id')->where('business_id', $businessId)],
            'role'   => 'nullable|array',
            'role.*' => ['integer', Rule::exists('roles', 'id')->where('business_id', $businessId)],
        ]);

        $documentId = (int) $document->id;
        $userIds    = $validated['user'] ?? [];
        $roleIds    = $validated['role'] ?? [];

        // Users: cria novos + notifica + remove os que saíram
        $existingUser = [0];
        foreach ($userIds as $uid) {
            $existingUser[] = $uid;
            $share = DocumentShare::updateOrCreate([
                'document_id' => $documentId,
                'value_type'  => 'user',
                'value'       => $uid,
            ]);
            if ($share->wasRecentlyCreated) {
                $this->notify($document, $uid);
            }
        }
        DocumentShare::where('document_id', $documentId)
            ->where('value_type', 'user')
            ->whereNotIn('value', $existingUser)
            ->delete();

        // Roles (sem notificação — é compartilhamento amplo)
        $existingRole = [0];
        foreach ($roleIds as $rid) {
            $existingRole[] = $rid;
            DocumentShare::updateOrCreate([
                'document_id' => $documentId,
                'value_type'  => 'role',
                'value'       => $rid,
            ]);
        }
        DocumentShare::where('document_id', $documentId)
            ->where('value_type', 'role')
            ->whereNotIn('value', $existingRole)
            ->delete();

        return response()->json([
            'success' => true,
            'msg'     => __('lang_v1.success'),
        ]);
    }

    // ------------------------------------------------------------------------

    protected function notify(Document $document, int $userId): void
    {
        $user = User::find($userId);
        if ($user) {
            $user->notify(new DocumentShareNotification($document, auth()->user()));
        }
    }

    /**
     * Dono do documento ou admin da empresa; o resto recebe 403.
     *
     * O teste de admin é o mesmo do `Util::is_admin` (papel `Admin#{biz}`), feito direto no
     * `User` porque o `is_admin` declara o parâmetro com um tipo que não existe e o PHPStan
     * recusa qualquer argumento.
     */
    protected function authorizeOwner(Document $document, int $businessId): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403, 'Unauthorized action.');

        $ehDono = (int) $document->user_id === (int) $user->id;
        if (! $ehDono && ! $user->hasRole('Admin#'.$businessId)) {
            abort(403, 'Unauthorized action.');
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
