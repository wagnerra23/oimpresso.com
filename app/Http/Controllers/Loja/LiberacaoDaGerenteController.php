<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\LiberacaoDaGerente;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** `POST /sells/liberar-desconto`: usuário e senha da gerente, para a venda que acabou de ser recusada. */
class LiberacaoDaGerenteController extends Controller
{
    public function __invoke(Request $request, LiberacaoDaGerente $liberacao): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->canAny(['sell.create', 'direct_sell.access']), 403);
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($liberacao->ligada($biz), 404);
        // `password` é o nome que o framework já deixa fora do flash e dos relatórios de erro.
        $d = $request->validate(['pedido' => ['required', 'string', 'max:40'], 'username' => ['required', 'string', 'max:191'], 'password' => ['required', 'string', 'max:191']]);
        $r = $liberacao->liberar($user, $biz, $d['pedido'], $d['username'], $d['password'], $request->session());

        return $r['ok'] ? response()->json(['gerente' => $r['gerente']]) : response()->json(['message' => $r['mensagem']], 422);
    }
}
