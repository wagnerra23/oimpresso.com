<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Support;

use Illuminate\Http\Request;

/**
 * Regra "a data vem depois da outra" que aguenta dado torto (UC-CVHIG-04). O `after:campo` do Laravel lê a outra data sem
 * conferir, e uma lista no lugar dela virava erro 500; aqui quem recusa é a regra da própria outra data, com 422.
 */
final class DepoisDe
{
    public static function regra(Request $request, string $campo, bool $igual = true): string
    {
        return is_scalar($request->input($campo)) ? ($igual ? 'after_or_equal:' : 'after:').$campo : 'date';
    }
}
