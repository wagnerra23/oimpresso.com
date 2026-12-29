<?php

declare(strict_types=1);

namespace App\Services\Loja;

/**
 * Prop `precoDaLoja` da tela da venda (Sells/Create.tsx › tabelaPorLoja.ts): o que a tela precisa para refazer o preço
 * ao trocar de loja ou de cliente. Nula com as regras `tabela_por_loja` e `promocao_no_caixa` desligadas.
 */
final class PrecoDaLojaNaTela
{
    public function __construct(private readonly RegrasDaLoja $regras) {}

    /**
     * @param  array<int, array<string, mixed>>  $atributosDasLojas  de `BusinessLocation::forDropdown`: só lojas e
     *                                                               tabelas da empresa que o usuário pode usar
     * @return array{tabelaPorLoja: array<int, int|null>|null, promocaoNoCaixa: bool}|null
     */
    public function props(int $businessId, array $atributosDasLojas): ?array
    {
        $tabelas = null;
        if ($this->regras->ligada($businessId, 'tabela_por_loja')) {
            $tabelas = array_map(fn (array $loja) => ((int) ($loja['data-default_price_group'] ?? 0)) ?: null, $atributosDasLojas);
        }
        $promocao = $this->regras->ligada($businessId, 'promocao_no_caixa');

        return $tabelas === null && ! $promocao ? null : ['tabelaPorLoja' => $tabelas, 'promocaoNoCaixa' => $promocao];
    }
}
