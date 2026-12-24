<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\LojaException;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** O que as telas da loja fazem igual: permissão, chave da empresa, lojas da pessoa e recusa com mensagem. */
trait TelaDaLoja
{
    use CampoDeTexto;

    /** @param  list<string>  $permissoes  basta uma */
    protected function empresaCom(Request $request, string $chave, array $permissoes): int
    {
        abort_unless((bool) $request->user()?->canAny($permissoes), 403);
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless(app(RegrasDaLoja::class)->ligada($biz, $chave), 404);

        return $biz;
    }

    /** @return list<int> */
    protected function minhasLojas(int $biz): array
    {
        return array_keys(app(LojaDoUsuario::class)->lojas($biz));
    }

    /** @param callable(): array<string, mixed> $acao */
    protected function responder(callable $acao): JsonResponse
    {
        try {
            return response()->json($acao(), 200, [], JSON_PRESERVE_ZERO_FRACTION);
        } catch (LojaException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
