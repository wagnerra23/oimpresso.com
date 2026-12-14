<?php

namespace App\Support\BR;

/**
 * Casas decimais por empresa (UC-V425) — quantidade e preço unitário.
 *
 * O banco guarda sempre até 10 casas no unitário e 4 na quantidade (UC-V424). O ajuste da
 * empresa só decide o que se digita, o que se mostra e o que sai na nota:
 * - `business.quantity_precision` (0 a 4, já existia; padrão 2);
 * - `business.unit_price_precision` (2 a 10; null = como antes do ajuste existir).
 *
 * Na NF-e (leiaute 4.00, tiposBasico_v4.00.xsd): qCom/qTrib são TDec_1104v (0 a 4 casas),
 * vUnCom/vUnTrib são TDec_1110v (0 a 10) e vProd e os totais são TDec_1302 (sempre 2).
 * A SEFAZ confere round(qCom × vUnCom, 2) = vProd com folga de um centavo (rejeição 629,
 * NT 2011.004). Por isso a nota nunca corta casas que o valor gravado tem: usa as casas do
 * ajuste e sobe até o máximo do leiaute só quando o valor precisa.
 */
final class CasasDecimais
{
    public const UNITARIO_MIN = 2;

    public const UNITARIO_MAX = 10;

    public const QUANTIDADE_MAX = 4;

    /** O ajuste do unitário como a tela manda: vazio = null (como antes); fora da faixa vai para a borda. */
    public static function ajusteDoUnitario(mixed $valor): ?int
    {
        if ($valor === null || $valor === '' || ! is_numeric($valor)) {
            return null;
        }

        return max(self::UNITARIO_MIN, min(self::UNITARIO_MAX, (int) $valor));
    }

    /**
     * Casas do vUnCom/vUnTrib na nota. Sem ajuste = 10, o máximo do leiaute (como desde o UC-V424).
     * Com ajuste = as casas dele, ou mais se o valor gravado tiver mais (até 10, contra a 629).
     */
    public static function doUnitarioNaNota(?int $ajuste, float|int|string $valor): int
    {
        if ($ajuste === null) {
            return self::UNITARIO_MAX;
        }
        $ajuste = max(self::UNITARIO_MIN, min(self::UNITARIO_MAX, $ajuste));

        return max($ajuste, self::casasUsadas($valor, self::UNITARIO_MAX));
    }

    /**
     * Casas do qCom/qTrib na nota. Sem ajuste = 4 (como antes). Com ajuste = as casas dele, ou mais
     * se a quantidade gravada tiver mais (até 4).
     */
    public static function daQuantidadeNaNota(?int $ajuste, float|int|string $valor): int
    {
        if ($ajuste === null) {
            return self::QUANTIDADE_MAX;
        }
        $ajuste = max(0, min(self::QUANTIDADE_MAX, $ajuste));

        return max($ajuste, self::casasUsadas($valor, self::QUANTIDADE_MAX));
    }

    /** Quantas casas o valor usa de fato, até o teto (zeros à direita não contam). */
    public static function casasUsadas(float|int|string $valor, int $teto): int
    {
        // Arredonda no teto antes de contar: 0,1 + 0,2 em float não vira 10 casas.
        $texto = sprintf('%.'.$teto.'F', round((float) $valor, $teto));
        $partes = explode('.', $texto);
        $decimais = rtrim($partes[1] ?? '', '0');

        return min(strlen($decimais), $teto);
    }
}
