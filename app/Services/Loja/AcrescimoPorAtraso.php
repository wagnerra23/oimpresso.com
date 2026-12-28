<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Carbon;

/**
 * Multa e juros da parcela vencida, recebida pelo Financeiro (chave `juros_no_crediario`).
 *
 * ⚠️ TIER 0 — VALOR. Tudo em centavos inteiros, sobre o que falta do principal (nunca juros sobre juros):
 *   multa = principal × multa%, uma vez só;
 *   juros = principal × juros% ao mês ÷ 30 × dias de atraso (juro simples).
 *
 * Recebimento em partes paga primeiro a multa e os juros e só depois o principal (Código Civil, art. 354).
 * O que sobra do principal guarda até que dia já pagou (`metadata.acrescimo_ate`): dali em diante contam só os
 * juros dos dias novos, e a multa não volta.
 *
 * Só calcula; quem grava é o Financeiro, nas colunas `juros` e `multa` da baixa, as mesmas do boleto.
 */
final class AcrescimoPorAtraso
{
    /** Chave no `metadata` do título: até que dia a multa e os juros já foram recebidos. */
    public const PAGO_ATE = 'acrescimo_ate';

    public function __construct(private readonly RegrasDaLoja $regras) {}

    /** @return array{multa_pct: float, juros_mes_pct: float}|null null = desligada (tudo como antes) */
    public function taxas(int $businessId): ?array
    {
        $regras = $this->regras->todas($businessId);
        if (empty($regras['juros_no_crediario'])) {
            return null;
        }
        $pct = fn (string $k): float => min(100.0, max(0.0, round((float) ($regras[$k] ?? 0), 2)));

        return ['multa_pct' => $pct('crediario_multa_pct'), 'juros_mes_pct' => $pct('crediario_juros_mes_pct')];
    }

    /**
     * Quanto a parcela deve de multa e juros em `$em`.
     *
     * @param  array{multa_pct: float, juros_mes_pct: float}  $taxas
     * @return array{dias: int, multa: int, juros: int} valores em centavos
     */
    public static function calcular(int $principal, string $vencimento, string $em, array $taxas, ?string $pagoAte = null): array
    {
        $dia = fn (string $d) => Carbon::parse(substr($d, 0, 10))->startOfDay();
        $atraso = max(0, (int) round($dia($vencimento)->diffInDays($dia($em), false)));
        if ($atraso === 0 || $principal <= 0) {
            return ['dias' => 0, 'multa' => 0, 'juros' => 0];
        }
        $desde = $pagoAte !== null && $pagoAte > $vencimento ? $pagoAte : $vencimento;
        $diasDeJuros = max(0, (int) round($dia($desde)->diffInDays($dia($em), false)));
        // Percentual em centésimos de ponto: 1,99% = 199. Conta inteira até a divisão final.
        $multaPct = (int) round($taxas['multa_pct'] * 100);
        $jurosPct = (int) round($taxas['juros_mes_pct'] * 100);

        return [
            'dias' => $atraso,
            'multa' => $pagoAte === null ? (int) round($principal * $multaPct / 10000) : 0,
            'juros' => (int) round($principal * $jurosPct * $diasDeJuros / (10000 * 30)),
        ];
    }

    /**
     * Reparte o valor recebido: multa, juros e só então o principal. null = não dá para repartir
     * (passou do devido, ou não cobre nem a multa e os juros).
     *
     * @return array{principal: int, multa: int, juros: int}|null centavos
     */
    public static function repartir(int $recebido, int $principal, int $multa, int $juros): ?array
    {
        $doPrincipal = $recebido - $multa - $juros;

        return $doPrincipal < 1 || $doPrincipal > $principal ? null
            : ['principal' => $doPrincipal, 'multa' => $multa, 'juros' => $juros];
    }

    /** Frase do carnê e da promissória. Vazia quando a loja não cobra acréscimo. */
    public function frase(int $businessId): string
    {
        $t = $this->taxas($businessId);
        if ($t === null) {
            return '';
        }
        $n = fn (float $v) => number_format($v, 2, ',', '.').'%';
        $partes = array_filter([
            $t['multa_pct'] > 0 ? 'multa de '.$n($t['multa_pct']) : null,
            $t['juros_mes_pct'] > 0 ? 'juros de '.$n($t['juros_mes_pct']).' ao mês, por dia de atraso' : null,
        ]);

        return $partes === [] ? '' : 'Depois do vencimento: '.implode(' e ', $partes).'.';
    }
}
