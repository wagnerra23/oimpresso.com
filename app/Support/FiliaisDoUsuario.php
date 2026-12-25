<?php

declare(strict_types=1);

namespace App\Support;

use App\User;

/** As filiais que o usuário (o logado, se não vier outro) pode ver, num formato só: nulo = todas; senão, a lista de ids. */
final class FiliaisDoUsuario
{
    /** @return list<int>|null */
    public static function lista(int $businessId, ?User $usuario = null): ?array
    {
        $permitidas = ($usuario ?? auth()->user())?->permitted_locations($businessId) ?? [];

        return $permitidas === 'all' ? null : array_map('intval', (array) $permitidas);
    }
}
