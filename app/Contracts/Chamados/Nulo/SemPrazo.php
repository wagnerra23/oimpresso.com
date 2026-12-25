<?php

declare(strict_types=1);

namespace App\Contracts\Chamados\Nulo;

use App\Contracts\Chamados\PrazoDoChamado;

final class SemPrazo implements PrazoDoChamado
{
    public function horas(int $businessId): array
    {
        return [];
    }
}
