<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use Carbon\CarbonImmutable;

/**
 * Multa e juros de uma conta vencida (US-FIN-099). Padrão de mercado: multa de 2% uma vez e juros simples de 1% ao mês,
 * por dia de atraso; a empresa pode mudar os dois em `opcoes`. A multa não passa de 2% (Código de Defesa do Consumidor,
 * art. 52, § 1º).
 */
final class AcrescimoDoAtraso
{
    public const PADRAO = ['multa_pct' => 2.0, 'juros_mes_pct' => 1.0];

    public function __construct(private readonly RecursosDoFinanceiro $recursos)
    {
    }

    /** O mesmo, só na empresa que ligou a função. @return array{dias: int, multa: int, juros: int, total: int} */
    public function seLigado(int $businessId, int $abertoCentavos, string $vencimento): array
    {
        return $this->recursos->ligado($businessId, 'acrescimos_na_segunda_via') ? $this->calcular($businessId, $abertoCentavos, $vencimento) : ['dias' => 0, 'multa' => 0, 'juros' => 0, 'total' => 0];
    }

    /** @return array{dias: int, multa: int, juros: int, total: int} em centavos; tudo zero se a conta não venceu */
    public function calcular(int $businessId, int $abertoCentavos, string $vencimento, ?CarbonImmutable $em = null): array
    {
        $dias = max(0, (int) CarbonImmutable::parse($vencimento)->startOfDay()->diffInDays(($em ?? CarbonImmutable::today())->startOfDay(), false));
        if ($dias === 0 || $abertoCentavos <= 0) {
            return ['dias' => 0, 'multa' => 0, 'juros' => 0, 'total' => 0];
        }
        $o = $this->recursos->opcoes($businessId, 'acrescimos_na_segunda_via') + self::PADRAO;
        $multa = (int) round($abertoCentavos * min(2.0, max(0.0, (float) $o['multa_pct'])) / 100);
        $juros = (int) round($abertoCentavos * max(0.0, (float) $o['juros_mes_pct']) / 100 / 30 * $dias);

        return ['dias' => $dias, 'multa' => $multa, 'juros' => $juros, 'total' => $multa + $juros];
    }
}
