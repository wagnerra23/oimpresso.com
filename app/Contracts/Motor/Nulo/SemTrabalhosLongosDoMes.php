<?php

declare(strict_types=1);

namespace App\Contracts\Motor\Nulo;

use App\Contracts\Motor\TrabalhosLongosDoMes;
use Carbon\CarbonInterface;

/** Padrão quando o módulo Forja não está carregado: sem gerente, nenhum trabalho longo. */
final class SemTrabalhosLongosDoMes implements TrabalhosLongosDoMes
{
    public function quantos(int $businessId, CarbonInterface $desde): int
    {
        return 0;
    }
}
