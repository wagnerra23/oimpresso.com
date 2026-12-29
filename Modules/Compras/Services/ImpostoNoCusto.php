<?php

declare(strict_types=1);

namespace Modules\Compras\Services;

/**
 * O imposto do item da nota no custo dele, igual nos dois caminhos que transformam nota em compra: a tela Nova compra
 * (PreencherCompraPelaNota) e a entrada por XML da loja (CompraPelaNota).
 *
 * IPI e ICMS retido são cobrados por fora do preço e entram no custo. ICMS, PIS e Cofins já estão dentro do preço. O que a
 * empresa recupera sai do custo, conforme `impostos_fora_do_custo` (soma: 1 ICMS, 2 PIS e Cofins, 4 IPI), e continua no
 * valor a pagar.
 */
final class ImpostoNoCusto
{
    /**
     * @param  array<string, mixed>  $item  item do LeitorNfeEntrada
     * @return array{por_fora: float, recuperado: float, no_item: float} `no_item` = imposto por fora que fica no custo
     */
    public static function doItem(array $item, int $foraDoCusto): array
    {
        $r = $item['recuperaveis'] ?? ['icms' => 0.0, 'pis_cofins' => 0.0, 'ipi' => 0.0];
        $ipi = $foraDoCusto & 4 ? (float) $r['ipi'] : 0.0;
        $porFora = (float) $item['imposto_por_fora'];

        return [
            'por_fora' => $porFora,
            'recuperado' => ($foraDoCusto & 1 ? (float) $r['icms'] : 0.0) + ($foraDoCusto & 2 ? (float) $r['pis_cofins'] : 0.0) + $ipi,
            'no_item' => $porFora - $ipi,
        ];
    }
}
