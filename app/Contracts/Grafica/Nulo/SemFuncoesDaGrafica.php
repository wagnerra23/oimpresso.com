<?php

declare(strict_types=1);

namespace App\Contracts\Grafica\Nulo;

use App\Contracts\Grafica\FuncoesDaGrafica;

/** Padrão quando o módulo Comunicação Visual não está carregado: nenhuma função ligada. */
final class SemFuncoesDaGrafica implements FuncoesDaGrafica
{
    public function ligada(int $businessId, string $funcao): bool
    {
        return false;
    }
}
