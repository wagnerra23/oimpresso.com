<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Carbon\Carbon;

/**
 * Prazo do primeiro retorno contado só no horário de atendimento (US-CRM-103): pedido que chega à noite
 * ou no domingo começa a contar quando a empresa abre.
 */
final class PrazoDeRetorno
{
    /** @param array{horas: float|int, abre: string, fecha: string, dias: list<int>} $ajuste */
    public static function calcular(Carbon $chegou, array $ajuste): Carbon
    {
        $minutos = (int) round(((float) $ajuste['horas']) * 60);
        $em = $chegou->copy();
        for ($i = 0; $i < 400; $i++) {
            $abre = $em->copy()->setTimeFromTimeString($ajuste['abre']);
            $fecha = $em->copy()->setTimeFromTimeString($ajuste['fecha']);
            if (! in_array($em->isoWeekday(), $ajuste['dias'], true) || $em->gte($fecha)) {
                $em = $em->copy()->addDay()->startOfDay();

                continue;
            }
            if ($em->lt($abre)) {
                $em = $abre;
            }
            $cabem = (int) $em->diffInMinutes($fecha, true);
            if ($cabem >= $minutos) {
                return $em->copy()->addMinutes($minutos);
            }
            $minutos -= $cabem;
            $em = $em->copy()->addDay()->startOfDay();
        }

        return $em;
    }
}
