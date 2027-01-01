<?php

declare(strict_types=1);

namespace App\Services\Sells;

/**
 * A quantidade do item na lista de vendas (UC-SIDX-48): "5un" em quem vende inteiro, como sempre, e "5,19 m²" em quem vende
 * por medida ou fração. Cortar para inteiro dizia 5 unidades de lona numa venda de 5,19 m².
 */
final class QuantidadeNaLista
{
    private const MEDIDA = ['m2' => 'm²', 'm²' => 'm²', 'm3' => 'm³', 'm³' => 'm³', 'm' => 'm'];

    public static function texto(float $quantidade, ?string $unidade): string
    {
        $q = round($quantidade, 4);
        $sigla = trim((string) $unidade);
        $medida = self::MEDIDA[mb_strtolower($sigla)] ?? null;
        if ($medida === null && abs($q - round($q)) < 0.00005) {
            return (int) round($q).'un';
        }
        $casas = max(2, strlen(rtrim(explode('.', number_format($q, 4, '.', ''))[1], '0')));

        return trim(number_format($q, abs($q - round($q)) < 0.00005 ? 0 : $casas, ',', '.').' '.($medida ?? ($sigla !== '' ? $sigla : 'un')));
    }
}
