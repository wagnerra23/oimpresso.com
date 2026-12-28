<?php

declare(strict_types=1);

namespace App\Support\BR;

/**
 * O "complemento" que os Correios (ViaCEP) devolvem quase sempre é a faixa da rua que o CEP cobre: "até 477/478",
 * "de 612 a 1510 - lado par". Não é o complemento de ninguém: gravada no cadastro, vai para a nota e para a rota.
 */
final class FaixaDoCep
{
    private const FAIXA = '/^\W*(at[ée]\s+(o\s+)?(km\s*)?\d|de\s+[\d.]+(\/\d+)?\s+(a|ao|at[ée])\b|a\s+partir\s+d|d[oe]\s+km\b|lado\s+([íi]mpar|par|direito|esquerdo)\b)/iu';

    /** O complemento de verdade ("Bloco B"), ou vazio quando o texto é a faixa da rua. */
    public static function tirar(?string $complemento): string
    {
        $c = trim((string) $complemento);

        return preg_match(self::FAIXA, $c) === 1 ? '' : $c;
    }
}
