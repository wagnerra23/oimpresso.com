<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\LinhaCuidado\Services\Assinatura\AssinaturaDeDocumento;
use Symfony\Component\HttpFoundation\Response;

/**
 * Assinatura ICP-Brasil de documento clínico (US-LC-018 · ADR 0472). O alcance e o direito de
 * assinar são do módulo dono do documento; aqui só o fluxo: baixar o documento exato, enviar a
 * assinatura, ver a situação.
 */
class AssinaturasController extends Controller
{
    public function __construct(private readonly AssinaturaDeDocumento $assinaturas) {}

    /** O arquivo que vai para o assinador A1/A3 — exatamente estes bytes são assinados. */
    public function documento(Request $request, string $alvo, int $id): Response
    {
        $doc = $this->assinaturas->documento($alvo, $id, $request->user());

        return response($doc->texto, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$alvo.'-'.$id.'.json"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function situacao(Request $request, string $alvo, int $id): JsonResponse
    {
        return response()->json($this->assinaturas->situacao($alvo, $id, $request->user()));
    }

    public function assinar(Request $request, string $alvo, int $id): RedirectResponse|JsonResponse
    {
        $dados = $request->validate(['assinatura' => ['required', 'string', 'max:100000']], [
            'assinatura.required' => 'Envie o arquivo de assinatura (.p7s) do seu assinador ICP-Brasil.',
        ]);
        $a = $this->assinaturas->assinar($alvo, $id, $request->user(), $dados['assinatura']);
        if ($request->expectsJson()) {
            return response()->json(['versao' => $a->versao, 'documento_hash' => $a->documento_hash], 201);
        }

        return back()->with('success', $a->versao > 1 ? "Nova versão assinada (versão {$a->versao})." : 'Documento assinado.');
    }
}