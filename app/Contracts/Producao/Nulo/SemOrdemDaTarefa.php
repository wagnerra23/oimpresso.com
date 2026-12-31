<?php

declare(strict_types=1);

namespace App\Contracts\Producao\Nulo;

use App\Contracts\Producao\OrdemDaTarefa;
use App\User;

/** Sem o módulo de Produção nenhuma OS é encontrada, e a tarefa segue avulsa. */
final class SemOrdemDaTarefa implements OrdemDaTarefa
{
    public function achar(User $user, int $businessId, string $tipo, int $id): ?array
    {
        return null;
    }

    public function abertas(User $user, int $businessId): array
    {
        return [];
    }

    public function varias(User $user, int $businessId, array $pares): array
    {
        return [];
    }
}
