<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;

/**
 * Abatimento da devolução dentro da base da comissão (Devolução V3.2 onda 4, 2026-12-09).
 *
 * A comissão soma `(quantity - quantity_returned) * unit_price` de cada linha da venda. Devolver
 * reduz `quantity_returned`, mas abater não devolve quantidade: o cliente fica com a peça e paga
 * menos. Sem isto, um abatimento de 20% seguia pagando comissão cheia sobre o que a loja não
 * recebeu (achado da comparação com o Protheus, que reduz a comissão pela devolução).
 *
 * O `total` do item abatido está no preço da venda (com imposto); a comissão usa o preço sem
 * imposto, então a parte abatida é convertida pela razão `unit_price / unit_price_inc_tax` da linha.
 *
 * Só conta ocorrência efetivada e não cancelada. Tier 0: o item é casado pela linha da venda e pelo
 * `business_id` da venda.
 */
final class AbatimentoNaComissao
{
    /**
     * Expressão SQL (subconsulta correlacionada) com o abatimento, sem imposto, de UMA linha da
     * venda. Use dentro de um SUM, subtraindo da base: `... * unit_price - <esta expressão>`.
     *
     * @param  string  $linha  alias da `transaction_sell_lines` na consulta de fora
     * @param  string  $venda  alias da `transactions` (a venda) na consulta de fora
     */
    public static function porLinha(string $linha, string $venda): string
    {
        foreach ([$linha, $venda] as $alias) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias) !== 1) {
                throw new \InvalidArgumentException('Alias inválido.');
            }
        }

        $abater = DevolucaoOcorrenciaItem::RESOLUCAO_ABATER;
        $rascunho = DevolucaoOcorrencia::ESTADO_RASCUNHO;
        $cancelada = DevolucaoOcorrencia::ESTADO_CANCELADA;

        return "(SELECT COALESCE(SUM(dvi.total * IF({$linha}.unit_price_inc_tax > 0, {$linha}.unit_price / {$linha}.unit_price_inc_tax, 1)), 0)"
            .' FROM devolucao_ocorrencia_itens dvi'
            .' JOIN devolucao_ocorrencias dvo ON dvo.id = dvi.ocorrencia_id AND dvo.business_id = dvi.business_id'
            ." WHERE dvi.transaction_sell_line_id = {$linha}.id"
            ." AND dvi.business_id = {$venda}.business_id"
            ." AND dvi.resolucao = '{$abater}'"
            .' AND dvo.efetivada_em IS NOT NULL'
            ." AND dvo.estado NOT IN ('{$rascunho}', '{$cancelada}'))";
    }
}
