<?php

declare(strict_types=1);

namespace App\Services\Loja;

/**
 * Preço de venda sugerido na compra (chave `markup_na_compra`, que guarda o markup da loja em %).
 * Preço = custo × (1 + markup ÷ 100), subindo até o próximo valor que termina em ,90. Só sugere: quem muda o preço é a
 * pessoa, aceitando a proposta. A tela faz a mesma conta em `precoPeloMarkup` (markup.ts).
 */
final class MarkupNaCompra
{
    public const REGRA = 'markup_na_compra';

    public static function preco(float $custo, float $markup, bool $terminaEm90 = true): float
    {
        $centavos = (int) round($custo * (100 + $markup));
        if ($centavos <= 0) {
            return 0.0;
        }

        return ($terminaEm90 ? intdiv(max(0, $centavos - 90) + 99, 100) * 100 + 90 : $centavos) / 100;
    }
}
