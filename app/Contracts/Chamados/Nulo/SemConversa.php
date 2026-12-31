<?php

declare(strict_types=1);

namespace App\Contracts\Chamados\Nulo;

use App\Contracts\Chamados\ConversaDoChamado;

final class SemConversa implements ConversaDoChamado
{
    public function alcanca(int $businessId, array $chamados): array
    {
        return [];
    }

    public function perguntar(int $businessId, int $chamadoId, string $pergunta): bool
    {
        return false;
    }
}
