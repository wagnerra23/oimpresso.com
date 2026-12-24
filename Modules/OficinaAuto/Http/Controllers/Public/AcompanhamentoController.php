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

    public function os(Request $request, string $token): JsonResponse|Response
    {
        return $this->mostrar($request, 'OficinaAuto/AcompanhamentoPublico', 'os', $this->links->da($token));
    }

    public function frota(Request $request, string $token): JsonResponse|Response
    {
        return $this->mostrar($request, 'OficinaAuto/FrotaPublica', 'frota', $this->links->frota($token));
    }

    public function agir(Request $request, string $token): JsonResponse
    {
        $d = $request->validate(['acao' => ['required', 'in:contestar,relatar'], 'id' => ['required', 'integer'], 'texto' => ['required', 'string', 'max:500'], 'quem' => ['required', 'string', 'max:120']]);
        abort_unless($this->links->agirPelaFrota($token, $d['acao'], (int) $d['id'], $d['texto'], $d['quem']), 404);

        return response()->json(['ok' => true, 'msg' => 'Recebido. A oficina vai responder.']);
    }

    /** Link vencido, trocado ou de empresa com a função desligada: a mesma resposta, sem dizer qual foi. */
    private function mostrar(Request $request, string $tela, string $chave, ?array $dados): JsonResponse|Response
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return $dados === null ? response()->json(['message' => 'Este link venceu ou não vale mais.'], 404) : response()->json($dados);
        }

        return Inertia::render($tela, [$chave => $dados])->toResponse($request)->setStatusCode($dados === null ? 404 : 200);
    }
}
