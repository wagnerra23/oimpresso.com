<?php

declare(strict_types=1);

namespace Modules\Compras\Http\Controllers;

use App\Services\Loja\MarkupNaCompra;
use App\Services\Loja\RegrasDaLoja;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Compras\Services\PropostasDePreco;
use Modules\Compras\Services\SugestaoPeloMarkup;

/**
 * Preço de venda sugerido pelo markup, no detalhe da compra (chave `markup_na_compra`). Mexe em preço: `product.update`.
 * Tier 0: empresa da sessão.
 */
class PrecoDaCompraController extends Controller
{
    public function __construct(private readonly RegrasDaLoja $regras, private readonly SugestaoPeloMarkup $sugestao) {}

    public function sugerir(Request $request, int $compra): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['markup' => ['required', 'numeric', 'between:1,2000'], 'termina_em_90' => ['required', 'boolean']], ['markup.*' => 'Diga o markup, de 1% a 2000%.']);

        return response()->json(['sugeridas' => $this->sugestao->sugerir($biz, $compra, (float) $d['markup'], (bool) $d['termina_em_90'])]);
    }

    public function aceitar(Request $request, int $compra): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['ids' => ['nullable', 'array', 'max:2000'], 'ids.*' => ['integer']]);

        return response()->json($this->sugestao->aceitar($biz, $compra, (int) $request->user()->id, $d['ids'] ?? null));
    }

    public function recusar(Request $request, int $proposta, PropostasDePreco $propostas): JsonResponse
    {
        try {
            $propostas->recusar($this->exigir($request), $proposta, (int) $request->user()->id);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    private function exigir(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->regras->ligada($biz, MarkupNaCompra::REGRA), 404);
        abort_unless((bool) $request->user()?->can('product.update'), 403);

        return $biz;
    }
}
