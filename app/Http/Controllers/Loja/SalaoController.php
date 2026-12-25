<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\ReposicaoDoSalao;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Repor o salão com o que está no depósito da loja (`/loja/salao`, chave `reposicao_do_salao`). Não muda estoque. */
class SalaoController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly ReposicaoDoSalao $salao, private readonly LojaDoUsuario $lojas) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $lojas = $this->lojas->lojas($biz);
        $f = $request->validate(['loja' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:60'], 'todas' => ['nullable', 'boolean']]);
        $loja = isset($lojas[(int) ($f['loja'] ?? 0)]) ? (int) $f['loja'] : (int) (array_key_first($lojas) ?? 0);
        $busca = trim((string) ($f['q'] ?? ''));

        return Inertia::render('Loja/Salao/Index', ['loja' => $loja, 'lojas' => $lojas, 'busca' => $busca, 'todas' => (bool) ($f['todas'] ?? false), 'ideal' => $this->salao->idealPadrao($biz)]
            + ($loja > 0 ? $this->salao->lista($biz, $loja, $busca, empty($f['todas'])) : ['pecas' => [], 'faltam' => 0]));
    }

    public function levar(Request $request, int $variacao): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['loja' => ['required', Rule::in($this->minhasLojas($biz))], 'quantidade' => ['required', 'numeric', 'gt:0', 'max:9999']]);

        return $this->responder(function () use ($biz, $variacao, $d, $request) {
            $this->salao->levar($biz, (int) $d['loja'], $variacao, (float) $d['quantidade'], (int) $request->user()?->id);

            return ['ok' => true];
        });
    }

    public function contar(Request $request, int $variacao): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['loja' => ['required', Rule::in($this->minhasLojas($biz))], 'no_salao' => ['required', 'numeric', 'min:0', 'max:9999'], 'ideal' => ['nullable', 'integer', 'min:0', 'max:999']]);

        return $this->responder(function () use ($biz, $variacao, $d, $request) {
            $this->salao->contar($biz, (int) $d['loja'], $variacao, (float) $d['no_salao'], isset($d['ideal']) ? (int) $d['ideal'] : null, (int) $request->user()?->id);

            return ['ok' => true];
        });
    }

    private function exigir(Request $request): int
    {
        return $this->empresaCom($request, ReposicaoDoSalao::CHAVE, ['sell.create']);
    }
}
