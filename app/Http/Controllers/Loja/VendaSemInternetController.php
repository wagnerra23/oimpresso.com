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

        // UC-VLOJ-813: a tela pede a lista do que guardar para abrir sem internet.
        $mais = $request->boolean('arquivos') ? ['arquivos' => app(ArquivosDaTela::class)->daVenda()] : [];

        $vende = $request->user()->can('direct_sell.access') || $request->user()->can('sell.create');

        return response()->json(['token' => csrf_token(), 'vende' => $vende] + $mais)->header('Cache-Control', 'no-store');
    }
}
