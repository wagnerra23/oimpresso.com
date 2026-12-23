<?php

declare(strict_types=1);

namespace Modules\KB\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\KB\Entities\KbComment;
use Modules\KB\Entities\KbNode;
use Modules\KB\Http\Requests\StoreKbCommentRequest;

/**
 * KbCommentController — comments inline (ancorados em block_idx).
 *
 * Contrato: SCHEMA-DB-V1.md §11
 *
 * POST /kb/nodes/{slug}/comments — cria
 * DELETE /kb/comments/{id}       — delete próprio ou admin
 */
class KbCommentController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:jana.mcp.memory.manage');
    }

    public function store(StoreKbCommentRequest $request, string $slug): JsonResponse
    {
        // D8.c Wave 17: validation extraída pra StoreKbCommentRequest.
        $data = $request->validated();

        $node = KbNode::query()->where('slug', $slug)->firstOrFail();

        $comment = KbComment::create([
            'business_id'    => $node->business_id,
            'node_id'        => $node->id,
            'block_idx'      => $data['block_idx'],
            'text'           => $data['text'],
            'author_user_id' => Auth::id(),
        ]);

        return response()->json(['comment' => $comment], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $comment = KbComment::query()->findOrFail($id);

        // Autor próprio OU superadmin pode deletar.
        // Superadmin no UltimatePOS é a ability `superadmin` (Gate::before em
        // app/Providers/AuthServiceProvider.php, lista `administrator_usernames`), não um
        // papel Spatie: o `hasRole('superadmin')` que estava aqui nunca era verdadeiro.
        // TODO[CL]: validar permission `kb.comment.delete_any` quando rename completar.
        if ($comment->author_user_id !== Auth::id()) {
            $user = Auth::user();
            if (! $user || ! $user->can('superadmin')) {
                return response()->json(['ok' => false, 'error' => 'FORBIDDEN'], 403);
            }
        }

        $comment->delete();

        return response()->json(['ok' => true]);
    }
}
