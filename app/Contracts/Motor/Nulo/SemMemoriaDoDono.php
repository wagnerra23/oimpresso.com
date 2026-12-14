<?php

declare(strict_types=1);

namespace App\Contracts\Motor\Nulo;

use App\Contracts\Motor\MemoriaDoDono;

/** Padrão quando o motor não está carregado: a Jana fica só com a memória da conversa. */
final class SemMemoriaDoDono implements MemoriaDoDono
{
    public function paraConversa(int $businessId, int $userId): string
    {
        return '';
    }

    public function guardarPalpite(int $businessId, int $userId, string $texto, string $categoria, int $conversaId): bool
    {
        return false;
    }

    public function resumo(int $businessId, int $userId): ?array
    {
        return null;
    }
}
