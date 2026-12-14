<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase;

use App\Contracts\Motor\CartoesDoTrabalho;
use App\Http\Controllers\Controller;
use App\Services\Purchase\PedidosAtrasados;
use App\Support\Motor\CartoesDoTrabalhoJuntos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * O que o gerente aponta nas telas de compra (onda E parte 3), pelo contrato do núcleo
 * `App\Contracts\Motor\CartoesDoTrabalho` — as compras não conhecem o motor:
 *
 *  - `GET /purchase-order/cartoes-do-gerente`: os cartões "cobrar o fornecedor" dos pedidos de compra
 *    atrasados (origem `pedido_compra`), na lista de pedidos;
 *  - `GET /purchase-requisition/cartoes-do-gerente`: o cartão "repor estoque" dos itens abaixo do
 *    mínimo (origem `estoque_minimo`), na tela de requisições, onde está a necessidade de compra e
 *    onde cai o rascunho que o gerente faz ao ser aprovado.
 *
 * A tela pede o cartão completo ao motor e decide pelo `POST /forja/motor/{id}/decidir`
 * (`CartoesNoTrabalho.tsx`). Portões: a permissão de ver a tela (403 sem ela); a empresa vem da
 * sessão (ADR 0093). Os cartões, além disso, só o dono vê (regra do contrato): os outros recebem
 * lista vazia e a tela não mostra nada.
 */
class CartoesDoGerenteDasComprasController extends Controller
{
    public function pedidos(Request $request, CartoesDoTrabalho $motor, PedidosAtrasados $atrasados): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);
        abort_unless($user->can('purchase_order.view_all') || $user->can('purchase_order.view_own'), 403);
        $biz = $this->empresa($request);

        $trabalhos = array_map(static fn (int $id): array => ['pedido_compra', $id], $atrasados->ids($biz, Carbon::today()));

        return $this->resposta(CartoesDoTrabalhoJuntos::juntar($motor, $biz, $user, $trabalhos));
    }

    public function estoque(Request $request, CartoesDoTrabalho $motor): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);
        abort_unless($user->can('purchase_requisition.view_all') || $user->can('purchase_requisition.view_own'), 403);
        $biz = $this->empresa($request);

        return $this->resposta(CartoesDoTrabalhoJuntos::juntar($motor, $biz, $user, [['estoque_minimo', $biz]]));
    }

    private function empresa(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_if($biz <= 0, 403);

        return $biz;
    }

    /** @param  list<array<string, mixed>>  $cartoes */
    private function resposta(array $cartoes): JsonResponse
    {
        return response()->json(['cartoes' => $cartoes], 200, ['Cache-Control' => 'no-store']);
    }
}
