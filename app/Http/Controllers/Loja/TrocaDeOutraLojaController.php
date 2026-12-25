<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\TrocaDeOutraLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Achar, pelo número, a venda feita em outra loja e abrir a devolução dela aqui (`/loja/troca-de-outra-loja`). */
class TrocaDeOutraLojaController extends Controller
{
    use TelaDaLoja;

    public function index(Request $request): Response
    {
        $this->exigir($request);

        return Inertia::render('Loja/TrocaDeOutraLoja/Index');
    }

    public function achar(Request $request, TrocaDeOutraLoja $troca): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['numero' => ['required', 'string', 'max:60']]);

        return $this->responder(fn () => ['vendas' => $troca->achar($biz, $d['numero'], $request->user())]);
    }

    private function exigir(Request $request): int
    {
        return $this->empresaCom($request, TrocaDeOutraLoja::CHAVE, ['access_sell_return', 'access_own_sell_return']);
    }
}
