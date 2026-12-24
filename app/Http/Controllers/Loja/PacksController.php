<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\GradeCruzada;
use App\Services\Loja\PacksDaLoja;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Cadastro dos packs de fábrica (chave `pack_na_compra`). Ver App\Services\Loja\PacksDaLoja. Tier 0: empresa da sessão. */
class PacksController extends Controller
{
    use CampoDeTexto;

    public function __construct(private readonly PacksDaLoja $packs, private readonly RegrasDaLoja $regras) {}

    public function index(Request $request, GradeCruzada $grades): Response
    {
        $biz = $this->exigir($request);

        return Inertia::render('Loja/Packs/Index', ['packs' => $this->packs->todos($biz), 'grades' => $grades->grades($biz)]);
    }

    public function gravar(Request $request, ?int $id = null): JsonResponse
    {
        $biz = $this->exigir($request);
        $this->semLista($request, ['composicao.*.tamanho']);
        $d = $request->validate([
            'nome' => ['required', 'string', 'max:80', Rule::unique('loja_packs')->where('business_id', $biz)->ignore($id)],
            'composicao' => ['required', 'array', 'min:1', 'max:60'],
            'composicao.*.tamanho' => ['required', 'string', 'max:40', 'distinct:ignore_case'],
            'composicao.*.pecas' => ['required', 'integer', 'between:1,999'],
        ], [
            'nome.required' => 'Dê um nome ao pack.', 'nome.unique' => 'Já existe um pack com este nome.', 'composicao.required' => 'Diga quantas peças de cada tamanho vêm na caixa.',
            'composicao.*.tamanho.required' => 'Há tamanho sem nome.', 'composicao.*.tamanho.distinct' => 'O mesmo tamanho aparece duas vezes.', 'composicao.*.pecas.between' => 'Cada tamanho leva de 1 a 999 peças.',
        ]);
        $this->packs->gravar($biz, (int) $request->user()->id, $id, trim($d['nome']), array_map(fn ($c) => ['tamanho' => trim($c['tamanho']), 'pecas' => (int) $c['pecas']], array_values($d['composicao'])));

        return response()->json(['ok' => true]);
    }

    public function excluir(Request $request, int $id): JsonResponse
    {
        $this->packs->excluir($this->exigir($request), $id);

        return response()->json(['ok' => true]);
    }

    private function exigir(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->regras->ligada($biz, PacksDaLoja::REGRA), 404);
        abort_unless((bool) $request->user()?->can('purchase.create'), 403);

        return $biz;
    }
}
