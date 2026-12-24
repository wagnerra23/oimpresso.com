<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Support;

use Illuminate\Support\Carbon;
use Modules\RecurringBilling\Models\Subscription;

/**
 * O ciclo da assinatura num nome só. O plano guarda em inglês (`rb_plans.ciclo`), a assinatura e a tela
 * em português (`metadata.ciclo`): comparar um com o outro dizia que "monthly" virou "mensal".
 */
final class CicloDaAssinatura
{
    /** nome na tela => [nome no plano, meses] */
    private const CICLOS = [
        'mensal' => ['monthly', 1],
        'trimestral' => ['quarterly', 3],
        'semestral' => ['semiannual', 6],
        'anual' => ['yearly', 12],
    ];

    /** Qualquer um dos dois nomes → o da tela. O que não é ciclo conhecido volta como veio. */
    public static function daTela(?string $ciclo): ?string
    {
        foreach (self::CICLOS as $tela => [$plano]) {
            if ($ciclo === $plano) {
                return $tela;
            }
        }

        return $ciclo === null || $ciclo === '' ? null : $ciclo;
    }

    /** Qualquer um dos dois nomes → o do plano; null quando não é ciclo conhecido. */
    public static function doPlano(?string $ciclo): ?string
    {
        return self::CICLOS[self::daTela($ciclo) ?? ''][0] ?? null;
    }

    /** O ciclo gravado na assinatura; sem ele, o do plano. No nome da tela. */
    public static function de(Subscription $sub): ?string
    {
        $meta = (array) ($sub->getAttribute('metadata') ?? []);

        return self::daTela(is_string($meta['ciclo'] ?? null) ? $meta['ciclo'] : null)
            ?? self::daTela($sub->plan?->getAttribute('ciclo'));
    }

    public static function meses(?string $ciclo): int
    {
        return self::CICLOS[self::daTela($ciclo) ?? ''][1] ?? 1;
    }

    /**
     * O primeiro vencimento de hoje em diante, no mesmo dia do mês. Conta sempre a partir da data
     * original: dia 31 volta a ser 31 depois de fevereiro.
     */
    public static function primeiroDeHojeEmDiante(Carbon $vencimento, ?string $ciclo, Carbon $hoje): Carbon
    {
        $meses = self::meses($ciclo);
        $proximo = $vencimento->copy()->startOfDay();
        for ($n = 1; $proximo->lt($hoje->copy()->startOfDay()); $n++) {
            $proximo = $vencimento->copy()->startOfDay()->addMonthsNoOverflow($meses * $n);
        }

        return $proximo;
    }
}
