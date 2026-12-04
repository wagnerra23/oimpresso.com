<?php

namespace Modules\Juridico\Tests\Support;

/**
 * Extrato do CNIS FICTÍCIO com as tabelas de remuneração mês a mês (US-JURIDICO-009): o mesmo texto do
 * CnisFixture (vínculos inventados) mais remunerações inventadas do vínculo 4 (empregado, 03/2005 em diante) e um
 * recolhimento de contribuinte individual. Nada corresponde a pessoa ou empresa real.
 */
final class CalculoFixture
{
    public static function texto(): string
    {
        $linhas = ['Remunerações do vínculo 4', 'Competência Remuneração Indicadores'];
        for ($a = 2005; $a <= 2026; $a++) {
            $meses = [];
            for ($m = 1; $m <= 12; $m++) {
                if (($a === 2005 && $m < 3) || ($a === 2026 && $m > 10)) {
                    continue;
                }
                $meses[] = sprintf('%02d/%d %s', $m, $a, number_format(1500 + ($a - 2005) * 150, 2, ',', '.'));
            }
            foreach (array_chunk($meses, 3) as $tres) {
                $linhas[] = implode(' ', $tres);
            }
        }

        return CnisFixture::texto().implode("\n", $linhas)."\n";
    }
}
