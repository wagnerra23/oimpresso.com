<?php

declare(strict_types=1);

namespace App\Contracts\Ponto\Nulo;

use App\Contracts\Ponto\PessoasNoPonto;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Sem o módulo Ponto: nenhum período de férias e nenhuma marcação. */
final class NinguemNoPonto implements PessoasNoPonto
{
    public function periodosDeFerias(int $businessId, int $userId, Carbon $hoje): array
    {
        return [];
    }

    public function feriasVencendo(int $businessId, Carbon $hoje): array
    {
        return [];
    }

    public function marcacoesPorDia(int $businessId, array $escalas, CarbonInterface $inicio, CarbonInterface $fim): array
    {
        return [];
    }
}
