<?php

namespace Modules\Juridico\Services\Calculo;

/**
 * Fator previdenciário (Lei 8.213/91 art. 29 §§7º–9º, anexo da Lei 9.876/99):
 *
 *     f = (Tc × a ÷ Es) × [1 + (Id + Tc × a) ÷ 100],   a = 0,31
 *
 * Tc = tempo de contribuição em anos (mulher +5, §9º I); Id = idade na DIB em anos (decimal); Es = expectativa de
 * sobrevida na idade inteira, tábua do IBGE vigente na DIB (ambos os sexos). Resultado com 4 casas (meio para
 * cima), sem arredondar etapas intermediárias.
 */
final class FatorPrevidenciario
{
    public const A = 0.31;

    /** @return array{fator: float, tc: float, id: float, es: float, passos: list<string>} */
    public static function calcular(float $idade, float $tcAnos, float $es, string $sexo): array
    {
        $tc = $tcAnos + (strtoupper($sexo) === 'F' ? 5 : 0);
        $f = ($tc * self::A / $es) * (1 + ($idade + $tc * self::A) / 100);
        $fator = round($f + 1e-12, 4, PHP_ROUND_HALF_UP);

        return [
            'fator' => $fator,
            'tc' => $tc,
            'id' => $idade,
            'es' => $es,
            'passos' => [
                sprintf('Tc = %.4f anos%s; Id = %.4f; Es = %.1f; a = 0,31', $tc, strtoupper($sexo) === 'F' ? ' (inclui +5 da mulher)' : '', $idade, $es),
                sprintf('f = (%.4f × 0,31 ÷ %.1f) × [1 + (%.4f + %.4f × 0,31) ÷ 100] = %.6f → %.4f', $tc, $es, $idade, $tc, $f, $fator),
            ],
        ];
    }
}
