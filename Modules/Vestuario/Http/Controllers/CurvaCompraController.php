<?php

declare(strict_types=1);

namespace Modules\Vestuario\Http\Controllers;

use App\BusinessLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Vestuario\Services\CurvaDeCompra;

/**
 * US-VEST-031 — sugestão de compra por tamanho pela curva de venda (decisão [W] 2026-10-26).
 *
 *   GET /vestuario/curva-compra?product_id=&total=[&location_id=] → { base, motivo, dias, total, linhas[] }
 *
 * Só lê: a tela da compra mostra a sugestão e quem compra decide. Permissão de criar compra
 * (`purchase.create`) ou superadmin. Tier 0: `business_id` da sessão, explícito no serviço; só
 * contam as vendas das lojas que o usuário pode ver (UC-VCUR-04). Com `location_id`, só as daquela loja,
 * que tem de ser da empresa e do usuário (UC-VLOJ-73); sem ele, todas as que ele vê, como sempre.
 */
class CurvaCompraController extends Controller
{
    public function show(Request $request, CurvaDeCompra $curva): JsonResponse
    {
        $user = auth()->user();
        if (! $user->can('superadmin') && ! $user->can('purchase.create')) {
            abort(403, 'Sem permissão para criar compra (purchase.create).');
        }
        $dados = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'total'      => ['required', 'integer', 'min:1', 'max:100000'],
            'location_id' => ['nullable', 'integer', 'min:1'],
        ], [
            'product_id.required' => 'Escolha o produto.',
            'total.required'      => 'Informe quantas peças vai comprar.',
            'total.min'           => 'Informe quantas peças vai comprar.',
        ]);
        $businessId = (int) (session('user.business_id') ?? session('business.id'));

        /** @var 'all'|list<int> $locais */
        $locais = $user->permitted_locations($businessId);
        if (! empty($dados['location_id'])) {
            $loja = (int) $dados['location_id'];
            // A mesma resposta para loja de outra empresa e loja sem permissão: não revela qual das duas é.
            abort_unless(($locais === 'all' || in_array($loja, array_map('intval', $locais), true))
                && BusinessLocation::where('business_id', $businessId)->whereKey($loja)->exists(), 422, 'Loja não encontrada.');
            $locais = [$loja];
        }

        return response()->json($curva->sugerir($businessId, (int) $dados['product_id'], (int) $dados['total'], $locais));
    }
}
