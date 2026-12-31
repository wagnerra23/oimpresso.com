<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\MinimoEMaximo;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Mínimo e máximo por loja, tamanho e cor: definir em grade e ver a reposição sugerida (chave `minimo_maximo`).
 * A transferência é gravada por POST /stock-transfers e a compra por POST /purchase-requisition; aqui só a regra.
 * Tier 0: empresa da sessão e só as lojas do usuário.
 */
class MinimoMaximoController extends Controller
{
    public function __construct(
        private readonly RegrasDaLoja $regras,
        private readonly LojaDoUsuario $lojas,
        private readonly MinimoEMaximo $minimos,
    ) {}

    public function index(Request $request): Response
    {
        $biz = $this->guard($request);
        $f = $request->validate([
            'aba' => ['nullable', 'in:repor,definir'],
            'de' => ['nullable', 'string', 'max:20'],
            'busca' => ['nullable', 'string', 'max:80'],
            'produto' => ['nullable', 'integer'],
        ]);
        $lojas = $this->lojas->lojas($biz);
        $aba = $f['aba'] ?? 'repor';
        $de = (string) ($f['de'] ?? 'sobra');
        if (! in_array($de, ['sobra', 'comprar'], true) && ! isset($lojas[(int) $de])) {
            $de = 'sobra';
        }

        return Inertia::render('Loja/MinimoMaximo/Index', [
            'aba' => $aba, 'de' => $de, 'busca' => (string) ($f['busca'] ?? ''), 'agora' => now()->format('Y-m-d H:i'),
            'lojas' => array_map(fn ($id, $nome) => ['id' => (int) $id, 'nome' => $nome], array_keys($lojas), array_values($lojas)),
            'podeRequisitar' => (bool) auth()->user()->can('purchase_requisition.create'),
            'produtos' => $aba === 'definir' ? $this->minimos->produtos($biz, (string) ($f['busca'] ?? '')) : [],
            'grade' => $aba === 'definir' && isset($f['produto']) ? $this->minimos->grade($biz, $lojas, (int) $f['produto']) : null,
            // Sem o custo, a transferência é gravada pelo do servidor (CustoDaTransferencia::completar).
            'reposicao' => Inertia::defer(fn () => $aba === 'repor'
                ? \App\Services\Estoque\CustoSoParaQuemVe::tirar($this->minimos->sugerir($biz, $lojas, ctype_digit($de) ? (int) $de : null, $de === 'comprar'), app(\App\Services\Estoque\CustoSoParaQuemVe::class)->ve($biz) ? [] : ['custo'])
                : ['transferencias' => [], 'compras' => []]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $biz = $this->guard($request);
        $d = $request->validate([
            'celulas' => ['required', 'array', 'min:1', 'max:3000'],
            'celulas.*.location_id' => ['required', 'integer'],
            'celulas.*.variation_id' => ['required', 'integer'],
            'celulas.*.minimo' => ['present', 'nullable', 'numeric', 'between:0,999999'],
            'celulas.*.maximo' => ['present', 'nullable', 'numeric', 'between:0,999999'],
        ], ['celulas.required' => 'Nada mudou para gravar.', 'celulas.*.minimo.between' => 'Mínimo fora do permitido.', 'celulas.*.maximo.between' => 'Máximo fora do permitido.']);

        return response()->json(['gravadas' => $this->minimos->gravar($biz, (int) auth()->id(), array_keys($this->lojas->lojas($biz)), array_values($d['celulas']))]);
    }

    /** A mesma permissão de quem cria transferência. */
    private function guard(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->regras->ligada($biz, 'minimo_maximo'), 404);
        abort_unless((bool) auth()->user()->can('purchase.create'), 403, 'Sem permissão para esta tela.');

        return $biz;
    }
}
