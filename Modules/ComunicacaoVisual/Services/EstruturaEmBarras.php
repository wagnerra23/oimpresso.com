<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

/**
 * Quantas barras inteiras uma estrutura gasta (US-COMVIS-066). Contas em milímetros inteiros, sem float.
 *
 * Cortes de um quadro: 2 larguras, 2 alturas e as travessas na altura, uma a cada `$passo` metros de largura.
 * Corte maior que a barra usa barras inteiras e deixa o resto para encaixar. Encaixe: do maior corte para o menor, cada
 * um na primeira barra em que cabe. É uma conta de compra, sem a perda da serra.
 */
final class EstruturaEmBarras
{
    /** @return array{cortes: list<int>, metros: float} cortes em mm, de `$qtd` quadros */
    public static function cortes(float $largura, float $altura, int $qtd, float $passo): array
    {
        [$l, $a] = [(int) round($largura * 1000), (int) round($altura * 1000)];
        $travessas = $passo > 0 ? max(0, (int) ceil(round($largura / $passo, 6)) - 1) : 0;
        $um = [$l, $l, ...array_fill(0, 2 + $travessas, $a)];
        $todos = array_merge(...array_fill(0, max(1, $qtd), $um));

        return ['cortes' => $todos, 'metros' => (float) (array_sum($todos) / 1000)];
    }

    /** @param list<int> $cortes em mm @return array{barras: int, sobra_m: float} */
    public static function encaixar(array $cortes, float $barraM): array
    {
        $barra = (int) round($barraM * 1000);
        if ($barra <= 0) {
            throw new \InvalidArgumentException('Informe o comprimento da barra na regra da estrutura.');
        }
        $inteiras = 0;
        $restos = [];
        foreach ($cortes as $c) {
            $inteiras += intdiv($c, $barra);
            if ($c % $barra > 0) {
                $restos[] = $c % $barra;
            }
        }
        rsort($restos);
        $livres = [];
        foreach ($restos as $r) {
            foreach ($livres as $k => $livre) {
                if ($livre >= $r) {
                    $livres[$k] -= $r;

                    continue 2;
                }
            }
            $livres[] = $barra - $r;
        }

        return ['barras' => $inteiras + count($livres), 'sobra_m' => (float) (array_sum($livres) / 1000)];
    }
}
