<?php

declare(strict_types=1);

namespace App\Contracts\Grafica\Nulo;

use App\Contracts\Grafica\PrecoPorMedida;

/** Padrão quando o módulo Comunicação Visual não está carregado: a linha segue peças × altura × largura. */
final class SemPrecoPorMedida implements PrecoPorMedida
{
    public function catalogo(int $businessId): ?array
    {
        return null;
    }

    public function calcular(int $businessId, int $productId, array $entrada): ?array
    {
        return null;
    }
}
