<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Nas telas de consulta do Fiscal cada filtro da URL tem um valor só. `?status[]=x`, que ninguém escreve pela tela,
 * derrubava 13 delas com erro 500; agora o filtro repetido é ignorado e a tela abre como se ele não viesse.
 */
class FiltroDeUmValorSo
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->isMethodSafe()) {
            foreach ($request->query->all() as $nome => $valor) {
                if (is_array($valor)) {
                    $request->query->remove($nome);
                }
            }
        }

        return $next($request);
    }
}
