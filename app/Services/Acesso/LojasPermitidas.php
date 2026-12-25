<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;

/** Lojas que a pessoa alcança quando a empresa liga a regra `conferir_loja`. Desligada, nada é limitado. */
final class LojasPermitidas
{
    /** @return list<int>|null null = sem limite */
    public static function de(?User $quem = null): ?array
    {
        $quem ??= auth()->user();
        if (! $quem instanceof User || ! app(RegrasDaEmpresa::class)->vale('conferir_loja', (int) $quem->business_id)) {
            return null;
        }
        $lojas = $quem->permitted_locations((int) $quem->business_id);

        return $lojas === 'all' ? null : array_map('intval', (array) $lojas);
    }

    /**
     * Para as somas que recebem `$permitted_locations`: null = sem limite; sem loja nenhuma, nada soma.
     *
     * @return non-empty-list<int>|null
     */
    public static function paraSomar(?User $quem = null): ?array
    {
        $lojas = self::de($quem);

        return $lojas === [] ? [0] : $lojas;
    }

    /**
     * Para `->tap(...)` numa consulta. O que não é de loja nenhuma, como saldo de abertura, continua à vista.
     *
     * @return \Closure(mixed): void
     */
    public static function limite(string $coluna = 'transactions.location_id', ?User $quem = null): \Closure
    {
        $lojas = self::de($quem);

        return function ($consulta) use ($lojas, $coluna): void {
            if ($lojas !== null) {
                $consulta->where(fn ($q) => $q->whereIn($coluna, $lojas)->orWhereNull($coluna));
            }
        };
    }
}
