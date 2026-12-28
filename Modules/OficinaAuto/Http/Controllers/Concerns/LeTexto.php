<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/** Filtro de listagem que vem do endereço: lista (`?q[]=x`) no lugar de texto vale como vazio, em vez de derrubar a tela. */
trait LeTexto
{
    private function texto(Request $request, string $campo): string
    {
        $valor = $request->input($campo);

        return is_scalar($valor) ? trim((string) $valor) : '';
    }
}
