<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers\Public;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Modules\OficinaAuto\Services\Recursos\AcompanhamentoDaOs;
use Symfony\Component\HttpFoundation\Response;

/** Links assinados do cliente: andamento de uma OS e página da frota. Sem login; a assinatura diz a empresa. */
class AcompanhamentoController extends Controller
{
    public function __construct(private readonly AcompanhamentoDaOs $links) {}

    public function os(Request $request, string $token): Response
    {
        return $this->mostrar($request, 'OficinaAuto/AcompanhamentoPublico', $this->links->da($token));
    }

    public function frota(Request $request, string $token): Response
    {
        return $this->mostrar($request, 'OficinaAuto/FrotaPublica', $this->links->frota($token));
    }

    public function agir(Request $request, string $token): JsonResponse
    {
        $d = $request->validate(['acao' => ['required', 'in:contestar,relatar'], 'id' => ['required', 'integer'], 'texto' => ['required', 'string', 'max:500'], 'quem' => ['required', 'string', 'max:120']]);
        abort_unless($this->links->agirPelaFrota($token, $d['acao'], (int) $d['id'], $d['texto'], $d['quem']), 404);

        return response()->json(['ok' => true, 'msg' => 'Recebido. A oficina vai responder.']);
    }

    private function mostrar(Request $request, string $pagina, ?array $dados): Response
    {
        if ($request->expectsJson()) {
            return $dados === null ? response()->json(['message' => 'Este link venceu ou não vale mais.'], 404) : response()->json($dados);
        }

        return Inertia::render($pagina, ['dados' => $dados])->toResponse($request)->setStatusCode($dados === null ? 404 : 200);
    }
}
