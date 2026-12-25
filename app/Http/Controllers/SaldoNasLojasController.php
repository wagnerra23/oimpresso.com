<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "Tem o M na outra loja?" (UC-VLOJ-36): saldo de cada tamanho do produto em todas as lojas da empresa, para quem vende.
 *
 * De propósito não segue a permissão de loja: a vendedora da loja A precisa saber que a B tem, para mandar buscar ou
 * mandar a cliente. Por isso a resposta só leva o nome da loja e a quantidade: nem custo, nem preço, nem id de loja.
 */
class SaldoNasLojasController extends Controller
{
    public function __invoke(Request $request, int $produto): JsonResponse
    {
        abort_unless(auth()->user()->can('sell.create') || auth()->user()->can('direct_sell.access'), 403);
        $empresa = (int) $request->session()->get('user.business_id');

        // Kit e modificador não têm saldo próprio (D-30).
        $existe = DB::table('products')->where('id', $produto)->where('business_id', $empresa)->where('enable_stock', 1)
            ->whereNotIn('type', ['combo', 'modifier'])->whereNull('deleted_at')->exists();
        abort_unless($existe, 404);

        $linhas = DB::table('variations as v')
            ->crossJoin('business_locations as l')
            ->leftJoin('variation_location_details as s', fn ($j) => $j->on('s.variation_id', '=', 'v.id')->on('s.location_id', '=', 'l.id'))
            ->where('v.product_id', $produto)->whereNull('v.deleted_at')
            ->where('l.business_id', $empresa)->where('l.is_active', 1)->whereNull('l.deleted_at')
            ->groupBy('v.id', 'v.name', 'l.id', 'l.name')->orderBy('v.id')->orderBy('l.name')
            ->get(['v.id', 'v.name', 'l.name as loja', DB::raw('COALESCE(SUM(s.qty_available), 0) as quantidade')]);

        return response()->json(['variacoes' => $linhas->groupBy('id')->map(fn ($lojas) => [
            'variation_id' => (int) $lojas[0]->id,
            'nome' => $lojas[0]->name === 'DUMMY' ? null : (string) $lojas[0]->name,
            'lojas' => $lojas->map(fn ($l) => ['loja' => (string) $l->loja, 'quantidade' => (float) $l->quantidade])->values()->all(),
        ])->values()->all()]);
    }
}
