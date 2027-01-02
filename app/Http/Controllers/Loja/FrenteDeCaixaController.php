<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\EnvioUnico;
use App\Services\Loja\FrenteDeCaixa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** O que a frente de caixa busca enquanto vende (/loja/frente-de-caixa), US-SELL-090. Chave `frente_de_caixa`, desligada: 404. */
class FrenteDeCaixaController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly FrenteDeCaixa $frente, private readonly EnvioUnico $envio) {}

    public function produtos(Request $request): JsonResponse
    {
        $biz = $this->entrada($request);
        $d = $request->validate(['location_id' => $this->loja($biz), 'tabela' => ['nullable', 'integer'], 'cliente' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100'],
            'codigo' => ['nullable', 'string', 'max:100'], 'categoria' => ['nullable', 'integer'], 'marca' => ['nullable', 'integer'], 'pagina' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'variacoes' => ['nullable', 'array', 'max:200'], 'variacoes.*' => ['integer']]);

        return $this->json($this->frente->produtos($biz, (int) $d['location_id'], (int) ($d['tabela'] ?? 0) ?: null, (int) ($d['cliente'] ?? 0), $d));
    }

    public function turno(Request $request): JsonResponse
    {
        $biz = $this->entrada($request);

        return $this->json(['turno' => $this->frente->turno($biz, $request->user(), $request->session()->get('business.pos_settings'))]);
    }

    public function recentes(Request $request): JsonResponse
    {
        $biz = $this->entrada($request);
        $q = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? ''));

        return $this->json(['vendas' => $this->frente->recentes($biz, $request->user(), $this->minhasLojas($biz), $q)]);
    }

    public function cliente(Request $request, int $id): JsonResponse
    {
        $cliente = $this->frente->cliente($this->entrada($request), $request->user(), $id);
        abort_if($cliente === null, 404);

        return $this->json($cliente);
    }

    public function suspensas(Request $request): JsonResponse
    {
        $biz = $this->entrada($request);
        $d = $request->validate(['location_id' => $this->loja($biz)]);

        return $this->json(['vendas' => $this->frente->suspensas($biz, (int) $d['location_id'])]);
    }

    public function suspender(Request $request): JsonResponse
    {
        $biz = $this->entrada($request);
        $d = $request->validate(['location_id' => $this->loja($biz), 'contact_id' => ['nullable', 'integer'], 'nome' => ['nullable', 'string', 'max:60'],
            'total' => ['required', 'numeric', 'min:0', 'max:9999999'], 'pecas' => ['required', 'integer', 'min:1', 'max:60000'],
            'carrinho' => ['required', 'array:itens,desconto,vendedora'], 'carrinho.itens' => ['required', 'array', 'min:1', 'max:200'],
            'carrinho.itens.*.variation_id' => ['required', 'integer'], 'carrinho.itens.*.quantidade' => ['required', 'numeric', 'gt:0']]);

        $d['carrinho'] = (array) $request->input('carrinho');

        return $this->envio->rodar($request, 'frente-de-caixa.suspender',
            fn () => $this->responder(fn () => ['id' => $this->frente->suspender($biz, (int) $request->user()->id, $d)]));
    }

    public function retomar(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrada($request);

        return $this->envio->rodar($request, 'frente-de-caixa.retomar',
            fn () => $this->responder(fn () => $this->frente->retomar($biz, (int) $request->user()->id, $this->minhasLojas($biz), $id)));
    }

    private function entrada(Request $request): int
    {
        return $this->empresaCom($request, FrenteDeCaixa::REGRA, ['sell.create']);
    }

    /** @return list<mixed> */
    private function loja(int $biz): array
    {
        return ['required', 'integer', Rule::in($this->minhasLojas($biz))];
    }

    /** @param array<string, mixed> $dados */
    private function json(array $dados): JsonResponse
    {
        return response()->json($dados, 200, [], JSON_PRESERVE_ZERO_FRACTION);
    }
}
