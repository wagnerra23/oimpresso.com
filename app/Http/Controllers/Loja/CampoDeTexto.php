<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use Illuminate\Http\Request;

/**
 * Lista no lugar de texto ou data (`inicio[]=…`) é pedido errado: 422 com o motivo, não erro do sistema (UC-VLOJ-606 e 607).
 * Precisa vir antes do `validate` quando o valor é lido cru ou quando outra regra compara com ele (`after:inicio`).
 */
trait CampoDeTexto
{
    /** O campo como texto; vazio quando não veio. */
    protected function texto(Request $request, string $campo): string
    {
        $this->semLista($request, [$campo]);

        return trim((string) $request->input($campo));
    }

    /** @param  list<string>  $campos  aceita `linhas.*.nome` */
    protected function semLista(Request $request, array $campos): void
    {
        $regra = function (string $campo, mixed $valor, \Closure $recusar): void {
            if (is_array($valor)) {
                $recusar('Este campo aceita um valor só.');
            }
        };
        $request->validate(array_fill_keys($campos, [$regra]));
    }
}
