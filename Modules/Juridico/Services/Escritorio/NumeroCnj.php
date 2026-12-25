<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Escritorio;

use DomainException;

/** Número único do processo (Resolução CNJ 65/2008): NNNNNNN-DD.AAAA.J.TR.OOOO, com dígito pelo módulo 97. */
final class NumeroCnj
{
    private const ESTADOS = [1 => 'AC', 2 => 'AL', 3 => 'AP', 4 => 'AM', 5 => 'BA', 6 => 'CE', 7 => 'DFT', 8 => 'ES', 9 => 'GO', 10 => 'MA', 11 => 'MT', 12 => 'MS', 13 => 'MG', 14 => 'PA', 15 => 'PB', 16 => 'PR', 17 => 'PE', 18 => 'PI', 19 => 'RJ', 20 => 'RN', 21 => 'RS', 22 => 'RO', 23 => 'RR', 24 => 'SC', 25 => 'SE', 26 => 'SP', 27 => 'TO'];

    /** @return string só os 20 números, ou recusa */
    public static function limpar(string $n): string
    {
        $d = (string) preg_replace('/\D/', '', $n);
        if (strlen($d) !== 20 || ! self::confere($d)) {
            throw new DomainException('O número do processo não confere. Copie os 20 números do tribunal, como 0000000-00.0000.0.00.0000.');
        }

        return $d;
    }

    public static function confere(string $d): bool
    {
        if (preg_match('/^\d{20}$/', $d) !== 1) {
            return false;
        }

        return self::resto(substr($d, 0, 7).substr($d, 9).substr($d, 7, 2)) === 1;
    }

    /** Dígito verificador para os 18 números sem ele. */
    public static function digito(string $sequencial, string $resto): string
    {
        return str_pad((string) (98 - self::resto($sequencial.$resto.'00')), 2, '0', STR_PAD_LEFT);
    }

    public static function formatar(?string $d): string
    {
        return $d !== null && strlen($d) === 20 ? substr($d, 0, 7).'-'.substr($d, 7, 2).'.'.substr($d, 9, 4).'.'.$d[13].'.'.substr($d, 14, 2).'.'.substr($d, 16) : (string) $d;
    }

    /** Sigla do tribunal: TJSC, TRF4, TRT12, STJ… */
    public static function tribunal(string $d): ?string
    {
        $tr = (int) substr($d, 14, 2);

        return match ((int) $d[13]) {
            1 => 'STF', 3 => 'STJ', 4 => $tr > 0 ? 'TRF'.$tr : 'CJF', 5 => $tr > 0 ? 'TRT'.$tr : 'TST',
            6 => isset(self::ESTADOS[$tr]) ? 'TRE-'.substr(self::ESTADOS[$tr], 0, 2) : 'TSE', 7 => 'STM', 8 => isset(self::ESTADOS[$tr]) ? 'TJ'.self::ESTADOS[$tr] : null,
            9 => isset(self::ESTADOS[$tr]) ? 'TJM'.self::ESTADOS[$tr] : null, default => null,
        };
    }

    private static function resto(string $n): int
    {
        $r = 0;
        foreach (str_split($n) as $c) {
            $r = ($r * 10 + (int) $c) % 97;
        }

        return $r;
    }
}
