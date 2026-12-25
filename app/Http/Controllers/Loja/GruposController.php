<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\ColecaoDaPeca;
use App\Services\Loja\GruposDeLojas;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\MaisVendidas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Grupos de lojas e o sortimento de cada um (`/loja/grupos`). Mexe em todas as lojas: pede editar produto e acesso a todas. */
class GruposController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly GruposDeLojas $grupos, private readonly LojaDoUsuario $lojas) {}

    public function index(Request $request, ColecaoDaPeca $colecoes, MaisVendidas $relatorio): Response
    {
        $biz = $this->exigir($request);

        return Inertia::render('Loja/Grupos/Index', ['lojas' => (object) $this->lojas->lojas($biz), 'grupos' => $this->grupos->todos($biz), 'categorias' => (object) $relatorio->categorias($biz),
            'colecoes' => $colecoes->ligada($biz) ? $colecoes->usadas($biz) : []]);
    }

    public function salvar(Request $request, ?int $id = null): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['nome' => ['required', 'string', 'max:60', Rule::unique('loja_grupos')->where('business_id', $biz)->ignore($id)], 'lojas' => ['required', 'array', 'min:1'], 'lojas.*' => ['integer', 'distinct', Rule::in($this->minhasLojas($biz))]],
            ['nome.required' => 'Dê um nome ao grupo.', 'nome.unique' => 'Já existe um grupo com este nome.', 'lojas.required' => 'Escolha ao menos uma loja.', 'lojas.*' => 'Escolha lojas da lista.']);

        return response()->json(['id' => $this->grupos->salvar($biz, $id, trim($d['nome']), array_map('intval', array_values($d['lojas'])))]);
    }

    public function excluir(Request $request, int $id): JsonResponse
    {
        $this->grupos->excluir($this->exigir($request), $id);

        return response()->json(['ok' => true]);
    }

    public function sugestao(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);

        return response()->json($this->grupos->sugerir($biz, $this->lojas->lojas($biz)));
    }

    public function sortimento(Request $request, int $id): JsonResponse
    {
        $biz = $this->exigir($request);
        $f = $request->validate(['categoria' => ['nullable', 'integer'], 'colecao' => ['nullable', 'string', 'max:60'], 'busca' => ['nullable', 'string', 'max:60']]);

        return response()->json($this->grupos->sortimento($biz, $id, isset($f['categoria']) ? (int) $f['categoria'] : null, $f['colecao'] ?? null, (string) ($f['busca'] ?? '')));
    }

    public function aplicar(Request $request, int $id): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['entram' => ['present', 'array', 'max:200'], 'entram.*' => ['integer', 'distinct'], 'saem' => ['present', 'array', 'max:200'], 'saem.*' => ['integer', 'distinct']]);

        return $this->responder(fn () => $this->grupos->aplicar($biz, $id, array_map('intval', $d['entram']), array_map('intval', array_values(array_diff($d['saem'], $d['entram'])))));
    }

    private function exigir(Request $request): int
    {
        $biz = $this->empresaCom($request, GruposDeLojas::REGRA, ['product.update']);
        abort_unless($request->user()?->permitted_locations($biz) === 'all', 403);

        return $biz;
    }
}
