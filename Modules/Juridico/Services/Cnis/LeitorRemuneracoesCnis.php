<?php

namespace Modules\Juridico\Services\Cnis;

/**
 * Lê as remunerações MÊS A MÊS do texto do extrato do CNIS (US-JURIDICO-009). O LeitorCnis (US-JURIDICO-004) lê
 * os vínculos e só a última remuneração; este lê as tabelas que o Meu INSS imprime abaixo de cada vínculo:
 *
 *  - empregado:               "Competência Remuneração Indicadores"   → 01/2010 1.234,56 [IND] (às vezes 2–3 por linha)
 *  - contribuinte individual: "Competência Data Pgto. Contribuição Salário Contribuição Indicadores"
 *                             → 01/2010 15/02/2010 220,00 1.100,00 [IND]  (vale o salário de contribuição)
 *
 * Soma a mesma competência de vínculos concomitantes (atividades simultâneas — Lei 8.213 art. 32, na redação da
 * Lei 13.846/2019); o limite ao teto é feito no cálculo. Puro: sem Carbon, sem banco.
 */
final class LeitorRemuneracoesCnis
{
    private const VALOR = '\d{1,3}(?:\.\d{3})*,\d{2}';

    /**
     * @return array{competencias: array<string, float>, por_vinculo: array<int, array<string, float>>, indicadores: array<string, list<string>>, linhas_lidas: int}
     */
    public function ler(string $texto): array
    {
        $texto = str_replace(["\r\n", "\r", "\u{00A0}", "\t"], ["\n", "\n", ' ', ' '], $texto);
        $seq = 0;
        $porVinculo = [];
        $indicadores = [];
        $lidas = 0;
        foreach (explode("\n", $texto) as $linha) {
            $linha = trim((string) preg_replace('/ {2,}/', ' ', $linha));
            if (preg_match('/^(\d{1,3}) \d{3}\.\d{5}\.\d{2}-\d\b/u', $linha, $m)) {
                $seq = (int) $m[1];

                continue;
            }
            $achou = false;
            // Contribuinte individual: competência, data de pagamento, contribuição, salário de contribuição.
            if (preg_match_all('/(?<!\d)(\d{2})\/(\d{4}) \d{2}\/\d{2}\/\d{4} ('.self::VALOR.') ('.self::VALOR.')((?: [A-Z][A-Z0-9\-]+)*)/u', $linha, $ms, PREG_SET_ORDER)) {
                foreach ($ms as $x) {
                    $achou = $this->guardar($porVinculo, $indicadores, $seq, $x[1], $x[2], $x[4], $x[5]) || $achou;
                }
            } elseif (preg_match_all('/(?<![\d\/])(\d{2})\/(\d{4}) ('.self::VALOR.')((?: (?!\d)[A-Z][A-Z0-9\-]+)*)/u', $linha, $ms, PREG_SET_ORDER)) {
                foreach ($ms as $x) {
                    $achou = $this->guardar($porVinculo, $indicadores, $seq, $x[1], $x[2], $x[3], $x[4]) || $achou;
                }
            }
            $lidas += $achou ? 1 : 0;
        }

        $total = [];
        foreach ($porVinculo as $comps) {
            foreach ($comps as $c => $v) {
                $total[$c] = round(($total[$c] ?? 0) + $v, 2);
            }
        }
        ksort($total);

        return ['competencias' => $total, 'por_vinculo' => $porVinculo, 'indicadores' => $indicadores, 'linhas_lidas' => $lidas];
    }

    /** @param array<int, array<string, float>> $porVinculo @param array<string, list<string>> $indicadores */
    private function guardar(array &$porVinculo, array &$indicadores, int $seq, string $mes, string $ano, string $valor, string $ind): bool
    {
        if ((int) $mes < 1 || (int) $mes > 12) {
            return false;
        }
        $c = $ano.'-'.$mes;
        $v = (float) str_replace(['.', ','], ['', '.'], $valor);
        $porVinculo[$seq][$c] = round(($porVinculo[$seq][$c] ?? 0) + $v, 2);
        foreach (array_filter(explode(' ', trim($ind))) as $i) {
            $indicadores[$c][] = $i;
        }

        return true;
    }
}
