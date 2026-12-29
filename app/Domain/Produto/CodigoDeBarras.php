<?php

declare(strict_types=1);

namespace App\Domain\Produto;

use NFePHP\Gtin\Gtin;

/**
 * O EAN (GTIN) da variação: o código de barras que vem de fábrica, em `variations.ean`.
 *
 * O SKU é o código da empresa; o EAN, o do fabricante. Até 2026-12-28 só existia o SKU, e quem tinha
 * código de barras o digitava ali. Por isso, com o EAN em branco, ainda vale o SKU que já é um EAN
 * válido: nenhum produto antigo precisou mudar, e a nota dele sai igual.
 */
final class CodigoDeBarras
{
    /**
     * O código, se for um GTIN de 8, 12, 13 ou 14 dígitos com dígito verificador e prefixo GS1 certos (o
     * mesmo validador que o sped-nfe usa no `tagprod`); senão, nulo.
     */
    public static function valido(mixed $codigo): ?string
    {
        $codigo = is_scalar($codigo) ? trim((string) $codigo) : '';
        if (! preg_match('/^\d{8}$|^\d{12,14}$/', $codigo) || ! class_exists(Gtin::class)) {
            return null;
        }
        try {
            return Gtin::check($codigo)->isValid() ? $codigo : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** O EAN que vale para a variação: o do campo; em branco, o primeiro SKU que já é um EAN válido. */
    public static function daVariacao(?string $ean, ?string ...$skus): ?string
    {
        foreach ([$ean, ...$skus] as $codigo) {
            $valido = self::valido($codigo);
            if ($valido !== null) {
                return $valido;
            }
        }

        return null;
    }
}
