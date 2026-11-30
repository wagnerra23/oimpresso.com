<?php

declare(strict_types=1);

namespace Modules\DiagnosticoFibro\Core;

/**
 * Cálculo WPI, SSS e verificação dos critérios ACR 2016 (Wolfe et al. 2016) — núcleo regulado
 * (ADR 0458 D3/D5 · US-DFIB-006/007). PHP puro: sem banco, sessão, request nem Laravel.
 *
 * Migrado de `Modules\Fisio\Services\Questionarios\PontuacaoQuestionario::acr2016()` sem mudar a
 * regra (software legado, qms/02 §5). Itens 1–19 = áreas do WPI (0/1); 20–22 = fadiga, sono não
 * reparador e sintomas cognitivos (0–3); 23–25 = cefaleia, dor ou cólica abdominal baixa e
 * depressão nos últimos 6 meses (0/1); 26 = sintomas há 3 meses ou mais (0/1).
 *
 * Critério: [(WPI ≥ 7 e SSS ≥ 5) ou (WPI 4–6 e SSS ≥ 9)] e dor generalizada (≥ 4 de 5 regiões,
 * mandíbula, tórax e abdome fora) e sintomas há ≥ 3 meses. Entrada = itens JÁ CONFIRMADOS pelo médico.
 */
final class CalculoAcr2016
{
    public const ITENS = 26;

    /** @param  array<int|string, mixed>  $itens  número do item (1–26) → valor confirmado */
    public function calcular(array $itens): ResultadoAcr2016
    {
        $v = $this->validar($itens);

        $wpi = 0;
        $regioes = [];
        foreach (AreasAcr2016::AREAS as $n => $a) {
            if ($v[$n] === 1) {
                $wpi++;
                if (! in_array($a['area'], AreasAcr2016::FORA_DA_DOR_GENERALIZADA, true)) {
                    $regioes[$a['regiao']] = true;
                }
            }
        }
        $sss = $v[20] + $v[21] + $v[22] + $v[23] + $v[24] + $v[25];

        $limiares = ($wpi >= 7 && $sss >= 5) || ($wpi >= 4 && $wpi <= 6 && $sss >= 9);
        $generalizada = count($regioes) >= 4;
        $duracao = $v[26] === 1;

        return new ResultadoAcr2016($wpi, $sss, array_keys($regioes), $limiares, $generalizada, $duracao, $limiares && $generalizada && $duracao);
    }

    /**
     * Mesma validação do Fisio: todos os 26 itens, inteiros na faixa (bool vira 0/1; string
     * numérica aceita), sem item extra.
     *
     * @param  array<int|string, mixed>  $entrada
     * @return array<int, int>
     */
    private function validar(array $entrada): array
    {
        $itens = [];
        for ($n = 1; $n <= self::ITENS; $n++) {
            $valor = $entrada[$n] ?? $entrada[(string) $n] ?? null;
            if (is_bool($valor)) {
                $valor = $valor ? 1 : 0;
            }
            $max = ($n >= 20 && $n <= 22) ? 3 : 1;
            $ok = is_int($valor) || is_float($valor) || (is_string($valor) && is_numeric($valor));
            $num = $ok ? (float) $valor : null;
            if ($num === null || $num < 0 || $num > $max || floor($num) !== $num) {
                throw new EntradaInvalida("itens.{$n}", "Informe um número inteiro de 0 a {$max}.");
            }
            $itens[$n] = (int) $num;
        }
        $extras = array_diff(array_map('strval', array_keys($entrada)), array_map('strval', range(1, self::ITENS)));
        if ($extras !== []) {
            throw new EntradaInvalida('itens', 'O questionário tem 26 itens.');
        }

        return $itens;
    }
}
