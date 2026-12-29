// Preço unitário de uma linha vinda de `/products/list` (ProductUtil::filterProduct).
//
// Com `price_group` na busca, o backend devolve `variation_group_price` (fixed → o valor;
// percentage → % × sell_price_inc_tax). Sem preço de grupo para a variação, o campo vem
// `null` e vale o preço base (`selling_price` = variations.sell_price_inc_tax).
//
// Regra única do Create.tsx: usada ao ADICIONAR produto e ao TROCAR o grupo. Antes do
// conserto (2026-10-01) só a troca de grupo aplicava o preço do grupo; o produto
// adicionado com um grupo já escolhido entrava pelo preço base.
//
// Preço de grupo 0 (alinhado ao Blade em 2026-10-02, medido no MySQL): o `getProductRow`
// aplica o grupo quando `!empty($price_inc_tax)`. FIXO 0 chega como "0.0000" e vale (linha
// em 0); PERCENTUAL 0 sai de calc_percentage como float 0 e não vale (linha no preço base).
// A regra daqui não precisou mudar: o `filterProduct` devolve NULL no percentual que dá 0,
// e NULL já é "sem preço de grupo". O contrato está em BuscaProdutoPrecoDeGrupoContratoTest.
export interface LinhaDeBusca {
  selling_price?: number | string | null;
  variation_group_price?: number | string | null;
}

export function precoDaBusca(linha: LinhaDeBusca, fallback = 0): number {
  if (linha.variation_group_price !== undefined && linha.variation_group_price !== null) {
    return Number(linha.variation_group_price);
  }
  return Number(linha.selling_price ?? fallback);
}

/** O tamanho ou a cor para mostrar na linha. 'DUMMY' é o nome interno da variação única do produto simples. */
export function variacaoDaBusca(variacao: string | null | undefined): string | null {
  return variacao && variacao !== 'DUMMY' ? variacao : null;
}

/** O código da linha. A busca (`/products/list`) manda só o da variação, que no produto simples é o do próprio produto. */
export function skuDaBusca(linha: { sku?: string; sub_sku?: string }): string {
  return linha.sub_sku ?? linha.sku ?? '';
}

/** A linha pede o número de série? Produto que marca "controla série", ou que já tem peça registrada (UC-SEDIT-50). */
export function pedeSerieDaBusca(p: { enable_sr_no?: number | string | null; pede_serie?: number | string | null }): boolean {
  return Number(p.enable_sr_no ?? 0) !== 0 || Number(p.pede_serie ?? 0) !== 0;
}
