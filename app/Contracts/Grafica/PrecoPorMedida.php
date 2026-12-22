<?php

declare(strict_types=1);

namespace App\Contracts\Grafica;

/**
 * Preço da linha da venda pelo cadastro da gráfica (US-SELL-087): mínimo por peça, perda, emenda e
 * acabamentos do material ligado ao produto.
 *
 * O núcleo (Venda V3) pergunta; quem calcula é o módulo Comunicação Visual, com a MESMA conta do
 * orçamento dele (OrcamentoCalculator). Não há segunda fórmula. Sem o módulo, ou sem o pacote dele,
 * nada muda na venda: `Nulo\SemPrecoPorMedida`.
 *
 * Tier 0 (ADR 0093): tudo pelo `$businessId` recebido.
 */
interface PrecoPorMedida
{
    /**
     * Materiais ligados a produto (chave = id do produto) e acabamentos ativos, ou null quando a
     * empresa não usa o cadastro (sem módulo, sem pacote ou nenhum produto ligado).
     *
     * @return array{materiais: array<int, array{id:int, nome:string, preco:float}>, acabamentos: list<array{id:int, nome:string, tipo:string, preco:float}>}|null
     */
    public function catalogo(int $businessId): ?array;

    /**
     * A conta de uma linha, ou null quando o produto não tem material ligado nesta empresa.
     *
     * `quantidade` é a área cobrada (3 casas) e `unitario` o preço efetivo por m² com acabamentos e
     * emenda dentro, com as casas que fazem quantidade × unitário fechar em `total`.
     *
     * @param  array{pecas:int, largura_m:float, altura_m:float, preco_m2?:float|null, acabamentos?:list<array{acabamento_id:int, quantidade?:float|null, metros?:float|null}>}  $entrada
     * @return array{material_id:int, material:string, preco_m2:float, area_m2:float, minimo_m2:float|null, perda_pct:float|null, quantidade:float, unitario:string, subtotal:float, valor_acabamentos:float, total:float, acabamentos:list<array{acabamento_id:int|null, nome:string, tipo:string, preco:float, base:float, valor:float}>}|null
     *
     * @throws \InvalidArgumentException medida, preço ou acabamento inválido (mensagem em PT-BR)
     */
    public function calcular(int $businessId, int $productId, array $entrada): ?array;
}
