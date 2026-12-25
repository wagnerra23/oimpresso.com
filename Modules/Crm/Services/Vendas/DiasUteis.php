<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use App\Contracts\Rh\CalendarioDaEmpresa;
use Carbon\Carbon;

/** Conta de dias úteis da implantação: segunda a sexta, sem os feriados que a empresa cadastrou no RH (`folgas`). */
final class DiasUteis
{
    /**
     * Feriados da empresa, do cadastro do RH, de `$de` até dois anos depois. Sem o módulo ou sem feriado cadastrado, só conta o fim de semana.
     *
     * @return list<string> datas Y-m-d
     */
    public static function folgas(int $businessId, Carbon $de): array
    {
        return app()->bound(CalendarioDaEmpresa::class) ? app(CalendarioDaEmpresa::class)->diasNaoUteis($businessId, null, $de->copy()->startOfDay(), $de->copy()->addYears(2)) : [];
    }

    /** O dia em que termina uma tarefa de `$dias` dias úteis que começa em `$inicio` (1 = termina no próprio dia). */
    public static function terminaEm(Carbon $inicio, int $dias, array $folgas = []): Carbon
    {
        $d = self::proximo($inicio, $folgas);
        for ($i = 1; $i < max(1, $dias); $i++) {
            $d = self::proximo($d->copy()->addDay(), $folgas);
        }

        return $d;
    }

    public static function proximo(Carbon $d, array $folgas = []): Carbon
    {
        $d = $d->copy()->startOfDay();
        while ($d->isWeekend() || in_array($d->toDateString(), $folgas, true)) {
            $d->addDay();
        }

        return $d;
    }

    /** Quantos dias úteis há de `$de` (conta) até `$ate` (não conta). */
    public static function entre(Carbon $de, Carbon $ate, array $folgas = []): int
    {
        $n = 0;
        for ($d = $de->copy()->startOfDay(); $d->lt($ate->copy()->startOfDay()); $d->addDay()) {
            $n += $d->isWeekend() || in_array($d->toDateString(), $folgas, true) ? 0 : 1;
        }

        return $n;
    }

    public static function somar(Carbon $d, int $dias, array $folgas = []): Carbon
    {
        return $dias <= 0 ? self::proximo($d, $folgas) : self::terminaEm(self::proximo($d, $folgas)->addDay(), $dias, $folgas);
    }
}
