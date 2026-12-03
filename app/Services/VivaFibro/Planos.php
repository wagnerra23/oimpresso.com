<?php

declare(strict_types=1);

namespace App\Services\VivaFibro;

use InvalidArgumentException;

/**
 * Tabela de planos VivaFibro, lida SÓ de config('vivafibro') (C1-03/04 · ADR 0476 D2).
 *
 * Faixa pelos associados ativos (limites em config/vivafibro.php; acima da última, sob consulta),
 * anual com desconto (multiplicador em config/vivafibro.php),
 * sem fidelidade. Nenhum preço mora em código: quem precisa de valor pergunta aqui.
 */
final class Planos
{
    /** Índice da faixa (0, 1, 2…) ou null acima da última (sob consulta). */
    public static function faixa(int $ativos): ?int
    {
        foreach (self::faixas() as $i => $limite) {
            if ($ativos <= $limite) {
                return $i;
            }
        }

        return null;
    }

    /** @return list<int> */
    public static function faixas(): array
    {
        return array_values(array_map('intval', (array) config('vivafibro.faixas', [])));
    }

    public static function mensal(string $plano, int $faixa): int
    {
        $tabela = config("vivafibro.planos.{$plano}.mensal");
        if (! is_array($tabela) || ! array_key_exists($faixa, $tabela)) {
            throw new InvalidArgumentException("Plano ou faixa fora da tabela aprovada: {$plano}/{$faixa}");
        }

        return (int) $tabela[$faixa];
    }

    public static function meses(string $ciclo): int
    {
        $meses = config("vivafibro.ciclos.{$ciclo}");
        if (! is_int($meses) || $meses < 1) {
            throw new InvalidArgumentException("Ciclo desconhecido: {$ciclo}");
        }

        return $meses;
    }

    /** Valor cobrado no ciclo; null quando é sob consulta. */
    public static function valor(string $plano, int $ativos, string $ciclo): ?float
    {
        $f = self::faixa($ativos);
        if ($f === null) {
            return null;
        }

        return (float) (self::mensal($plano, $f) * self::meses($ciclo));
    }

    /** @return list<array{chave: string, nome: string, faixas: list<array{ate: int, mensal: int, anual: int}>}> */
    public static function paraTela(): array
    {
        $out = [];
        foreach ((array) config('vivafibro.planos') as $chave => $p) {
            $faixas = [];
            foreach (self::faixas() as $i => $ate) {
                $faixas[] = ['ate' => $ate, 'mensal' => self::mensal((string) $chave, $i), 'anual' => self::mensal((string) $chave, $i) * self::meses('anual')];
            }
            $out[] = ['chave' => (string) $chave, 'nome' => (string) $p['nome'], 'faixas' => $faixas];
        }

        return $out;
    }
}
