<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\ColecaoDaPeca;
use App\Services\Loja\OrcamentoDeCompra;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Orçamento de compra por coleção (`/loja/orcamento`). Mostra custo de todas as lojas: pede compra, preço de compra e acesso a todas. */
class OrcamentoController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly OrcamentoDeCompra $orcamento, private readonly ColecaoDaPeca $colecoes) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);

        return Inertia::render('Loja/Orcamento/Index', ['sugerida' => mb_substr($this->texto($request, 'colecao'), 0, 60), 'linhas' => $this->orcamento->montar($biz), 'colecoes' => $this->colecoes->usadas($biz), 'comColecao' => $this->colecoes->ligada($biz)]);
    }

    public function salvar(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['colecao' => ['required', 'string', 'max:60'], 'valor' => ['required', 'numeric', 'min:0', 'max:999999999']], ['colecao.required' => 'Diga a coleção.', 'valor.*' => 'Confira o valor.']);
        $this->orcamento->salvar($biz, (int) $request->user()?->id, (string) $this->colecoes->grafia($biz, $d['colecao']), (float) $d['valor']);

        return response()->json(['ok' => true]);
    }

    private function exigir(Request $request): int
    {
        $biz = $this->empresaCom($request, OrcamentoDeCompra::REGRA, ['purchase.create']);
        abort_unless((bool) $request->user()?->can('view_purchase_price') && $request->user()?->permitted_locations($biz) === 'all', 403);

        return $biz;
    }
}
