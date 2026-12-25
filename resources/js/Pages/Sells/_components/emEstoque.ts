// "10 Un em estoque" na busca e no carrinho da venda. O servidor manda "10.0000" (decimal do MySQL).
export function emEstoque(qtd: number | string | null | undefined, unidade?: string | null): string {
  const n = Number(qtd ?? 0);
  const texto = (Number.isFinite(n) ? n : 0).toLocaleString('pt-BR', { maximumFractionDigits: 3 });
  return `${texto}${unidade ? ` ${unidade}` : ''} em estoque`;
}
