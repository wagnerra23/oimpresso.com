<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo;

use Carbon\CarbonImmutable;
use Modules\Forja\Services\Motor\Gerente\Passos;

/**
 * Como o trabalhador escreve números: sempre do mesmo jeito, para a conferência de números bater
 * por texto (real com ponto no milhar e vírgula nos centavos; data dd/mm/aaaa; inteiros sem separador). Puro PHP.
 */
final class Formato
{
    public static function rs(float $valor): string
    {
        return Passos::rs($valor);
    }

    public static function data(?string $data): string
    {
        if ($data === null || trim($data) === '') {
            return '';
        }

        return CarbonImmutable::parse($data)->format('d/m/Y');
    }

    public static function n(int|float $n): string
    {
        return (string) (int) round((float) $n);
    }

    public static function plural(int $n, string $um, string $varios): string
    {
        return $n.' '.($n === 1 ? $um : $varios);
    }
}
