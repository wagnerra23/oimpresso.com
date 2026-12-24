<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Carbon\Carbon;

/** Conta de dias úteis (segunda a sexta) da implantação. */
final class DiasUteis
{
    /** O dia em que termina uma tarefa de `$dias` dias úteis que começa em `$inicio` (1 = termina no próprio dia). */
    public static function terminaEm(Carbon $inicio, int $dias): Carbon
    {
        $d = self::proximo($inicio);
        for ($i = 1; $i < max(1, $dias); $i++) {
            $d = self::proximo($d->copy()->addDay());
        }

        return $d;
    }

    public static function proximo(Carbon $d): Carbon
    {
        $d = $d->copy()->startOfDay();
        while ($d->isWeekend()) {
            $d->addDay();
        }

        return $d;
    }

    /** Quantos dias úteis há de `$de` (conta) até `$ate` (não conta). */
    public static function entre(Carbon $de, Carbon $ate): int
    {
        $n = 0;
        for ($d = $de->copy()->startOfDay(); $d->lt($ate->copy()->startOfDay()); $d->addDay()) {
            $n += $d->isWeekend() ? 0 : 1;
        }

        return $n;
    }

    public static function somar(Carbon $d, int $dias): Carbon
    {
        return $dias <= 0 ? self::proximo($d) : self::terminaEm(self::proximo($d)->addDay(), $dias);
    }
}
