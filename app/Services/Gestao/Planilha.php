<?php

declare(strict_types=1);

namespace App\Services\Gestao;

/** CSV que o Excel em português abre certo: `;`, vírgula decimal, UTF-8 com BOM e sem fórmula escondida. */
final class Planilha
{
    /**
     * @param list<string> $cabecalho
     * @param iterable<array<int, scalar|null>> $linhas
     */
    public static function csv(array $cabecalho, iterable $linhas): string
    {
        $s = "\u{FEFF}" . implode(';', array_map([self::class, 'celula'], $cabecalho)) . "\r\n";
        foreach ($linhas as $l) {
            $s .= implode(';', array_map([self::class, 'celula'], $l)) . "\r\n";
        }

        return $s;
    }

    public static function celula(mixed $v): string
    {
        if (is_float($v)) {
            return number_format($v, 2, ',', '');
        }
        if (is_bool($v)) {
            return $v ? 'sim' : 'não';
        }
        $v = (string) $v;
        if ($v !== '' && in_array($v[0], ['=', '+', '@', '-'], true) && ! is_numeric(str_replace(',', '.', $v)) && ! preg_match('/^-\d+:\d{2}$/', $v)) {
            $v = "'" . $v;
        }

        return strpbrk($v, ";\"\r\n") !== false ? '"' . str_replace('"', '""', $v) . '"' : $v;
    }
}
