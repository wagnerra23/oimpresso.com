/** O saldo que a busca mostrou quando a peça entrou no carrinho, e de qual loja. */
export interface SaldoVisto {
  loja: number | null;
  qtd: number;
}

/** `null` = a peça não controla estoque (ou a busca não disse): não há o que avisar. */
export function saldoVisto(peca: { enable_stock?: number | string; qty_available?: number | string | null }, loja: number | null): SaldoVisto | null {
  if (peca.enable_stock === undefined || Number(peca.enable_stock) !== 1) return null;
  const qtd = Number(peca.qty_available ?? 0);
  return Number.isFinite(qtd) ? { loja, qtd } : null;
}
