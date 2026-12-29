<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

/** Lê `repair_job_sheets.parts`. Mora no núcleo porque o estoque também precisa ler, e o núcleo não importa módulo. */
final class PecasDaOs
{
    /**
     * Peças da OS por variação. `parts` chega em dois formatos: o Blade grava `[variação => [quantity]]`
     * e a tela React grava uma lista de `[variation_id, quantity]`. Lendo a posição da lista como se
     * fosse a variação, a OS mostrava (e a venda cobraria) outra peça, ou nenhuma.
     *
     * @param  mixed  $parts  a lista, ou o JSON como está na coluna
     * @return array<int, float>
     */
    public static function quantidades(mixed $parts): array
    {
        $saida = [];
        foreach ((array) (is_string($parts) ? json_decode($parts, true) : $parts) as $chave => $peca) {
            $variacao = (int) ($peca['variation_id'] ?? $chave);
            $quantidade = self::digitada($peca['quantity'] ?? 0);
            if ($variacao > 0 && $quantidade > 0) {
                $saida[$variacao] = ($saida[$variacao] ?? 0.0) + $quantidade;
            }
        }

        return $saida;
    }

    /** O Blade manda "1.500,50"; o React manda 1500.5. Vírgula é decimal, a não ser em "1,500.50". */
    private static function digitada(mixed $valor): float
    {
        $texto = trim((string) $valor);
        if (str_contains($texto, ',')) {
            $texto = strrpos($texto, '.') > strrpos($texto, ',')
                ? str_replace(',', '', $texto)
                : str_replace(',', '.', str_replace('.', '', $texto));
        }

        return is_numeric($texto) ? (float) $texto : 0.0;
    }
}
