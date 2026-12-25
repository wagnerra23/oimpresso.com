<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Support;

use Illuminate\Support\Carbon;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;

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

    /**
     * "A cada N dias" do plano (`ciclo = custom`), quando é ele que vale; null nos ciclos por mês. Contrato de antes segue
     * cobrado por mês, como sempre foi, até a empresa ligar `ciclo_em_dias`.
     */
    public static function dias(Subscription $sub, ?bool $ligada = null): ?int
    {
        $dias = self::diasDoPlano($sub);

        return $dias !== null && ($sub->getAttribute('preco_proprio') || ($ligada ?? app(FuncoesDaMensalidade::class)->ligada((int) $sub->getAttribute('business_id'), 'ciclo_em_dias'))) ? $dias : null;
    }

    /**
     * O prazo em que a fatura sai, no nome do plano. Contrato de antes que sai pelo preço do plano sai também no prazo do
     * plano, mesmo com outro gravado nele. `$peloContrato`: quem confere muitos contratos já sabe, e não lê a função de novo.
     */
    public static function cobrado(Subscription $sub, ?bool $peloContrato = null, ?bool $emDias = null): string
    {
        $gravado = self::doPlano(self::de($sub));
        $plano = $sub->plan?->getAttribute('ciclo');
        if ($plano === null || $plano === '') {
            return $gravado ?? 'monthly';
        }
        if ($plano === $gravado || ! ($peloContrato ?? app(FuncoesDaMensalidade::class)->cobraPeloContrato($sub))) {
            return (string) $plano;
        }

        return self::dias($sub, $emDias) !== null ? 'custom' : ($gravado ?? (string) $plano);
    }

    /** Os dois saem no mesmo prazo, e podem ir na mesma fatura? "A cada tantos dias" fatura sempre sozinho. */
    public static function mesmoPrazo(Subscription $a, Subscription $b): bool
    {
        return ($prazo = self::cobrado($a)) !== 'custom' && $prazo === self::cobrado($b);
    }

    /** O que está escrito no plano, valha ou não para este contrato. */
    public static function diasDoPlano(Subscription $sub): ?int
    {
        if ($sub->plan?->getAttribute('ciclo') !== 'custom') {
            return null;
        }
        $dias = (int) $sub->plan->getAttribute('ciclo_dias');

        return $dias > 0 ? $dias : null;
    }

    /** O valor de um ciclo dividido por mês: a anual por 12, a de 45 dias por 1,5. */
    public static function porMes(Subscription $sub, float $valor, ?bool $peloContrato = null, ?bool $emDias = null): float
    {
        $dias = self::dias($sub, $emDias);

        return $dias !== null ? $valor * 30 / $dias : $valor / self::meses(self::cobrado($sub, $peloContrato, $emDias));
    }

    public static function meses(?string $ciclo): int
    {
        return self::CICLOS[self::daTela($ciclo) ?? ''][1] ?? 1;
    }

    /**
     * O primeiro vencimento de hoje em diante, no dia do cliente. Conta sempre a partir da data
     * original: dia 31 volta a ser 31 depois de fevereiro. `$dia` vem de `DiaDoVencimento::de`.
     */
    public static function primeiroDeHojeEmDiante(Carbon $vencimento, ?string $ciclo, Carbon $hoje, ?int $dia = null): Carbon
    {
        $meses = self::meses($ciclo);
        $proximo = $vencimento->copy()->startOfDay();
        for ($n = 1; $proximo->lt($hoje->copy()->startOfDay()); $n++) {
            $proximo = self::avancar($vencimento, $meses * $n, $dia);
        }

        return $proximo;
    }

    /** `$meses` depois, no dia pedido, ou no último dia do mês que não tem esse dia. */
    public static function avancar(Carbon $vencimento, int $meses, ?int $dia = null): Carbon
    {
        $proximo = $vencimento->copy()->startOfDay()->addMonthsNoOverflow($meses);

        return $dia === null ? $proximo : $proximo->day(min($dia, $proximo->daysInMonth));
    }
}
