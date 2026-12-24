<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\MaisVendidas;
use App\Services\Loja\PrevisaoDeCompra;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Previsão de compra (`/loja/previsao`). Só lê; a requisição sai por POST /purchase-requisition. Tier 0: empresa da sessão e lojas da pessoa. */
class PrevisaoController extends Controller
{
    use BuscaDePecas, TelaDaLoja;

    private const PERMISSOES = ['purchase.create', 'purchase_requisition.create'];

    public function __construct(private readonly PrevisaoDeCompra $previsao, private readonly LojaDoUsuario $lojas) {}

    public function index(Request $request, MaisVendidas $relatorio): Response
    {
        $biz = $this->empresaCom($request, PrevisaoDeCompra::REGRA, self::PERMISSOES);
        $f = $request->validate(['loja' => ['nullable', 'integer'], 'categoria' => ['nullable', 'integer'], 'dias' => ['nullable', 'integer', 'between:7,180']]);
        $todas = $this->lojas->lojas($biz);
        $loja = isset($f['loja'], $todas[(int) $f['loja']]) ? (int) $f['loja'] : null;
        $categorias = $relatorio->categorias($biz);
        $categoria = isset($f['categoria'], $categorias[(int) $f['categoria']]) ? (int) $f['categoria'] : null;
        $dias = (int) ($f['dias'] ?? 45);

        return Inertia::render('Loja/Previsao/Index', [
            'filtros' => ['loja' => $loja, 'categoria' => $categoria, 'dias' => $dias], 'lojas' => (object) $todas, 'categorias' => (object) $categorias,
            'podeRequisitar' => (bool) $request->user()?->can('purchase_requisition.create'),
            'dados' => Inertia::defer(fn () => $this->previsao->prever($biz, $loja === null ? $todas : [$loja => $todas[$loja]], $dias, $categoria)),
        ]);
    }

    public function pecas(Request $request): JsonResponse
    {
        return response()->json($this->achadas($this->empresaCom($request, PrevisaoDeCompra::REGRA, self::PERMISSOES), (string) $request->query('term')));
    }

    public function parecida(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, PrevisaoDeCompra::REGRA, self::PERMISSOES);
        $d = $request->validate(['product_id' => ['required', 'integer'], 'dias' => ['required', 'integer', 'between:7,180'], 'ajuste' => ['required', 'numeric', 'between:10,500']]);
        abort_unless(DB::table('products')->where('business_id', $biz)->where('id', $d['product_id'])->exists(), 404);

        return response()->json($this->previsao->pelaParecida($biz, $this->lojas->lojas($biz), (int) $d['product_id'], (int) $d['dias'], (float) $d['ajuste']));
    }
}
