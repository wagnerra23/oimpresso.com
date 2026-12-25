<?php

declare(strict_types=1);

namespace App\Services\Loja;

/**
 * Lê o tamanho e a cor no nome da variação ("M/Preto"), com os mesmos separadores da grade da compra
 * (`GradeLayoutBuilder`). Nome sem duas partes é só tamanho ("M") ou só o nome que tiver.
 */
final class TamanhoECor
{
    private const SEPARADORES = ['/', '|', '·', '×', ' x ', '-'];

    private const LETRAS = ['RN', 'PP', 'P', 'M', 'G', 'GG', 'XG', 'XGG', 'XXG', 'XXGG', 'EG', 'EGG', 'EXG', 'U', 'UN', 'UNICO', 'ÚNICO', 'G1', 'G2', 'G3', 'G4', 'XS', 'S', 'L', 'XL', 'XXL'];

    /** @return array{0: string, 1: string} [tamanho, cor] */
    public static function separar(string $nome): array
    {
        $nome = trim($nome);
        if ($nome === 'DUMMY') {
            return ['', ''];
        }
        foreach (self::SEPARADORES as $s) {
            if (! str_contains($nome, $s)) {
                continue;
            }
            $partes = array_values(array_filter(array_map('trim', explode($s, $nome)), fn ($p) => $p !== ''));
            if (count($partes) !== 2) {
                break;
            }

            // "Preto/M" também existe: quem parece tamanho é o tamanho.
            return self::pareceTamanho($partes[1]) && ! self::pareceTamanho($partes[0]) ? [$partes[1], $partes[0]] : [$partes[0], $partes[1]];
        }

        return self::pareceTamanho($nome) ? [$nome, ''] : ['', $nome];
    }

    /** Ordem de vitrine: PP, P, M, G…; depois os números; depois o resto. */
    public static function ordem(string $tamanho): string
    {
        $i = array_search(mb_strtoupper($tamanho), self::LETRAS, true);

        return match (true) {
            $i !== false => sprintf('0%03d', $i),
            is_numeric($tamanho) => sprintf('1%06.1f', (float) $tamanho),
            default => '2'.$tamanho,
        };
    }

    public static function pareceTamanho(string $texto): bool
    {
        return in_array(mb_strtoupper(trim($texto)), self::LETRAS, true) || preg_match('/^\d{1,3}([\/.,]\d{1,2})?( ?(anos?|meses|m))?$/iu', trim($texto)) === 1;
    }
}
