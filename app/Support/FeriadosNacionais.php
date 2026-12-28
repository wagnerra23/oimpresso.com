<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Carbon;

/** Feriados nacionais do Brasil: os de data fixa (Leis 662/1949, 6.802/1980 e 14.759/2023) e a Sexta-feira Santa. Carnaval e Corpus Christi são ponto facultativo. */
final class FeriadosNacionais
{
    private const FIXOS = ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25'];

    public static function cai(Carbon $dia): bool
    {
        return in_array($dia->format('m-d'), self::FIXOS, true) || $dia->isSameDay(self::pascoa($dia->year)->subDays(2));
    }

    /** Domingo de Páscoa pelo calendário gregoriano, sem depender da extensão `calendar`. */
    private static function pascoa(int $ano): Carbon
    {
        $g = $ano % 19;
        $c = intdiv($ano, 100);
        $h = (19 * $g + $c - intdiv($c, 4) - intdiv($c - intdiv($c + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($c % 4) + 2 * intdiv($ano % 100, 4) - $h - ($ano % 100) % 4) % 7;
        $m = intdiv($g + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return Carbon::create($ano, intdiv($n, 31), $n % 31 + 1);
    }
}
