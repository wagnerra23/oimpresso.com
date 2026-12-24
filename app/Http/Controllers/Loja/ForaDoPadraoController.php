<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\ForaDoPadrao;
use App\Services\Loja\LojaDoUsuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Desconto, cancelamento e devolução fora do padrão (`/loja/fora-do-padrao`, chave `fora_do_padrao`). Só leitura. */
class ForaDoPadraoController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly ForaDoPadrao $padrao, private readonly LojaDoUsuario $lojas) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        [$de, $ate] = $this->periodo($request);
        $vezes = (float) ($request->validate(['vezes' => ['nullable', Rule::in(['1.5', '2', '3'])]])['vezes'] ?? 2);

        return Inertia::render('Loja/ForaDoPadrao/Index', ['de' => $de->toDateString(), 'ate' => $ate->toDateString(), 'vezes' => $vezes]
            + $this->padrao->analisar($biz, $this->lojas->lojas($biz), $de, $ate, $vezes));
    }

    public function vendas(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        [$de, $ate] = $this->periodo($request);
        $f = $request->validate(['tipo' => ['required', Rule::in(array_keys(ForaDoPadrao::TIPOS))], 'quem' => ['nullable', 'integer'], 'loja' => ['nullable', 'integer']]);

        return response()->json(['vendas' => $this->padrao->vendas($biz, $this->minhasLojas($biz), $de, $ate, $f['tipo'], isset($f['quem']) ? (int) $f['quem'] : null, isset($f['loja']) ? (int) $f['loja'] : null)]);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function periodo(Request $request): array
    {
        $this->semLista($request, ['de', 'ate']);
        $f = $request->validate(['de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de']]);
        $ate = Carbon::parse($f['ate'] ?? Carbon::today())->startOfDay();

        return [isset($f['de']) ? Carbon::parse($f['de'])->startOfDay() : $ate->copy()->subDays(29), $ate];
    }

    private function exigir(Request $request): int
    {
        return $this->empresaCom($request, ForaDoPadrao::CHAVE, ['sales_representative.view']);
    }
}
