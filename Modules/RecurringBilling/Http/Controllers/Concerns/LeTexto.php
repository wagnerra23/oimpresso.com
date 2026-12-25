<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/** Um filtro é um texto. `?q[]=x` chega como lista: vale como filtro vazio, e não como erro na tela. */
trait LeTexto
{
    protected static function texto(Request $request, string $nome, string $padrao = ''): string
    {
        $v = $request->input($nome, $padrao);

        return is_scalar($v) ? (string) $v : $padrao;
    }
}
