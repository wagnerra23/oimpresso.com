<?php

namespace Modules\Juridico\Services\Calculo;

/**
 * Salário de benefício (SB): salários de contribuição desde 07/1994 até o mês anterior à DIB, cada um limitado ao
 * teto da sua competência e corrigido mês a mês até a DIB (Lei 8.213 art. 29-B; Decreto 3.048 art. 33), e a média:
 *
 *  - EC 103/2019 art. 26: média aritmética de 100% dos salários;
 *  - Lei 9.876/99 art. 3º (direito adquirido até 13/11/2019 e incapacidade anterior): média dos 80% maiores
 *    (quantidade = 80% do número de competências, fração desprezada); para aposentadoria por idade e por tempo,
 *    divisor não inferior a 60% do período de 07/1994 até a DIB, limitado ao número de competências (§2º).
 *
 * Arredondamento: salário corrigido e média no centavo (meio para cima); fator de correção em 6 casas.
 */
final class SalarioDeBeneficio
{
    public const INICIO_PBC = '1994-07';

    public function __construct(private readonly Tabelas $tabelas) {}

    /**
     * Corrige e limita cada salário. @param array<string, float|int|string> $salarios 'AAAA-MM' => valor nominal
     *
     * @return list<array{competencia: string, nominal: float, teto: float, limitado: float, fator: float, corrigido: float}>
     */
    public function corrigidos(array $salarios, string $dib): array
    {
        $mesDib = substr($dib, 0, 7);
        $linhas = [];
        ksort($salarios);
        foreach ($salarios as $comp => $valor) {
            $comp = (string) $comp;
            if ($comp < self::INICIO_PBC || $comp >= $mesDib) {
                continue;
            }
            $nominal = (float) $valor;
            if ($nominal <= 0) {
                continue;
            }
            $teto = $this->tabelas->teto($comp);
            $limitado = min($nominal, $teto);
            $fator = $this->tabelas->fatorCorrecao($comp, $mesDib)['fator'];
            $linhas[] = [
                'competencia' => $comp,
                'nominal' => round($nominal, 2),
                'teto' => $teto,
                'limitado' => round($limitado, 2),
                'fator' => $fator,
                'corrigido' => self::centavos($limitado * $fator),
            ];
        }

        return $linhas;
    }

    /**
     * Média de 100% (EC 103) dos valores corrigidos.
     *
     * @param  list<float>  $valores
     */
    public static function media100(array $valores): float
    {
        return $valores === [] ? 0.0 : self::centavos(array_sum($valores) / count($valores));
    }

    /**
     * Média dos 80% maiores (Lei 9.876/99). Com $divisorMinimo, o divisor é ao menos 60% dos meses de 07/1994 até a
     * DIB (limitado ao número de salários).
     *
     * @param  list<float>  $valores
     * @return array{media: float, usados: int, divisor: int}
     */
    public static function media80(array $valores, ?string $dib = null, bool $divisorMinimo = false): array
    {
        $n = count($valores);
        if ($n === 0) {
            return ['media' => 0.0, 'usados' => 0, 'divisor' => 0];
        }
        rsort($valores);
        $usados = max(1, (int) floor($n * 0.8 + 1e-9));
        $soma = array_sum(array_slice($valores, 0, $usados));
        $divisor = $usados;
        if ($divisorMinimo && $dib !== null) {
            $periodo = self::mesesDoPeriodo(substr($dib, 0, 7));
            $divisor = min($n, max($usados, (int) floor($periodo * 0.6 + 1e-9)));
        }

        return ['media' => self::centavos($soma / $divisor), 'usados' => $usados, 'divisor' => $divisor];
    }

    /** Média simples dos 12 últimos salários (ou de todos, se menos) — Lei 8.213 art. 29 §10. @param list<array{competencia: string, corrigido: float}> $linhas */
    public static function mediaUltimos(array $linhas, int $quantos = 12): float
    {
        usort($linhas, static fn ($a, $b) => strcmp($a['competencia'], $b['competencia']));
        $ultimos = array_slice(array_column($linhas, 'corrigido'), -$quantos);

        return self::media100($ultimos);
    }

    /** Meses de 07/1994 até o mês anterior à DIB. */
    public static function mesesDoPeriodo(string $mesDib): int
    {
        [$a, $m] = array_map('intval', explode('-', $mesDib));

        return max(0, ($a - 1994) * 12 + ($m - 7));
    }

    public static function centavos(float $v): float
    {
        return round($v + ($v >= 0 ? 1e-9 : -1e-9), 2, PHP_ROUND_HALF_UP);
    }
}
