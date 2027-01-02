/**
 * O servidor recusa a linha com a chave `purchases.0.quantity`. Nenhum campo da tela lê essa chave, e a compra voltava sem dizer por quê:
 * aqui o motivo sai com o nome do item (UC-PURCRE-28).
 */
export function erroDosItens(erros: object, linhas: ReadonlyArray<{ product_name?: string | null }>): string | undefined {
  const achado = Object.entries(erros as Record<string, string | undefined>).find(([chave, msg]) => /^purchases\.\d+\./.test(chave) && !!msg);
  if (!achado) return undefined;
  const n = Number(achado[0].split('.')[1]);
  return `${linhas[n]?.product_name?.trim() || `Item ${n + 1}`}: ${achado[1]}`;
}
