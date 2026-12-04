<?php

namespace Modules\Juridico\Services\Calculo;

use RuntimeException;

/**
 * Falta um dado oficial (índice, teto, salário mínimo, tábua) para fazer a conta. O cálculo para e diz qual falta:
 * nunca se inventa nem se interpola número (US-JURIDICO-009).
 */
final class DadoOficialAusente extends RuntimeException
{
    public static function de(string $dado): self
    {
        return new self("Dado oficial ausente: {$dado}. Transcreva-o da fonte oficial em Modules/Juridico/Database/Data/calculo/ antes de calcular.");
    }
}
