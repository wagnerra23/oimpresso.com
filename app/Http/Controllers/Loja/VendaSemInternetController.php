<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Sells\VendaOffline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** O caixa pergunta "tem internet?" antes de gravar e antes de enviar a fila (UC-VLOJ-368). Devolve o token da sessão. */
class VendaSemInternetController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(VendaOffline::habilitado((int) $request->session()->get('user.business_id')), 404);

        return response()->json(['token' => csrf_token()])->header('Cache-Control', 'no-store');
    }
}
