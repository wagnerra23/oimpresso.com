<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers\Public;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\OficinaAuto\Services\Recursos\AcompanhamentoDaOs;

/** Links assinados do cliente: andamento de uma OS e página da frota. Sem login; a assinatura diz a empresa. */
class AcompanhamentoController extends Controller
{
    public function __construct(private readonly AcompanhamentoDaOs $links) {}

    public function os(Request $request, string $token): JsonResponse
    {
        return $this->mostrar($request, $this->links->da($token));
    }

    public function frota(Request $request, string $token): JsonResponse
    {
        return $this->mostrar($request, $this->links->frota($token));
    }

    public function agir(Request $request, string $token): JsonResponse
    {
        $d = $request->validate(['acao' => ['required', 'in:contestar,relatar'], 'id' => ['required', 'integer'], 'texto' => ['required', 'string', 'max:500'], 'quem' => ['required', 'string', 'max:120']]);
        abort_unless($this->links->agirPelaFrota($token, $d['acao'], (int) $d['id'], $d['texto'], $d['quem']), 404);

        return response()->json(['ok' => true, 'msg' => 'Recebido. A oficina vai responder.']);
    }

    /** Por ora só dados: a página pública entra com a prévia aprovada, e até lá o navegador recebe 404. */
    private function mostrar(Request $request, ?array $dados): JsonResponse
    {
        abort_unless($request->expectsJson(), 404);

        return $dados === null ? response()->json(['message' => 'Este link venceu ou não vale mais.'], 404) : response()->json($dados);
    }
}
