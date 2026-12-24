<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\PedidoPorGrade;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Pedido pela grade na Nova venda e as faixas do preço por quantidade (`/loja/preco-por-quantidade`). Ver PedidoPorGrade. */
class PedidoPorGradeController extends Controller
{
    use BuscaDePecas, TelaDaLoja;

    private const VENDE = ['sell.create', 'direct_sell.access'];

    public function __construct(private readonly PedidoPorGrade $pedido) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Loja/PrecoPorQuantidade/Index', ['faixas' => $this->pedido->faixas($this->empresaCom($request, PedidoPorGrade::REGRA, ['product.update']))]);
    }

    public function salvar(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, PedidoPorGrade::REGRA, ['product.update']);
        $d = $request->validate(['faixas' => ['present', 'array', 'max:10'], 'faixas.*.minimo' => ['required', 'integer', 'min:2', 'max:99999'], 'faixas.*.pct' => ['required', 'numeric', 'gt:0', 'max:90']],
            ['faixas.*.minimo.*' => 'A faixa começa em 2 peças ou mais.', 'faixas.*.pct.*' => 'O desconto vai de 0,01% a 90%.']);

        return $this->responder(function () use ($biz, $d, $request) {
            $this->pedido->salvarFaixas($biz, array_values(array_map(fn ($f) => ['minimo' => (int) $f['minimo'], 'pct' => round((float) $f['pct'], 2)], $d['faixas'])), (int) $request->user()?->id);

            return ['ok' => true];
        });
    }

    /** Busca da peça, na Nova venda. */
    public function pecas(Request $request): JsonResponse
    {
        return response()->json($this->achadas($this->empresaCom($request, PedidoPorGrade::REGRA, self::VENDE), (string) $request->query('term')));
    }

    public function grade(Request $request, int $produto): JsonResponse
    {
        $biz = $this->empresaCom($request, PedidoPorGrade::REGRA, self::VENDE);
        $d = $request->validate(['loja' => ['required', Rule::in($this->minhasLojas($biz))], 'tabela' => ['nullable', 'integer'], 'cliente' => ['nullable', 'integer']]);

        return response()->json($this->pedido->grade($biz, $produto, (int) $d['loja'], (int) ($d['tabela'] ?? 0), (int) ($d['cliente'] ?? 0)), 200, [], JSON_PRESERVE_ZERO_FRACTION);
    }
}
