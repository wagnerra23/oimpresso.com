<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\ArquivosDaTela;
use App\Services\Sells\VendaOffline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** O caixa pergunta "tem internet?" antes de gravar e antes de enviar a fila (UC-VLOJ-368). Devolve o token da sessão. */
class VendaSemInternetController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(VendaOffline::habilitado((int) $request->session()->get('user.business_id')), 404);

        // UC-VLOJ-821: a tela pede a lista do que guardar para abrir sem internet.
        $mais = $request->boolean('arquivos') ? ['arquivos' => app(ArquivosDaTela::class)->daVenda()] : [];

        $vende = $request->user()->can('direct_sell.access') || $request->user()->can('sell.create');

        // De quem é a sessão: a fila é de quem vendeu, e só sai na sessão dela (UC-VLOJ-821).
        $quem = ['empresa' => (int) $request->session()->get('user.business_id'), 'pessoa' => (int) $request->user()->id];

        return response()->json(['token' => csrf_token(), 'vende' => $vende] + $quem + $mais)->header('Cache-Control', 'no-store');
    }
}
