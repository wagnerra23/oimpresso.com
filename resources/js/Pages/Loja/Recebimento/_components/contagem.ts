// Contagem da transferência que chegou.
export interface Linha { linha: number; produto: string; grade: string; sku: string; enviada: number }

/** Quanto falta pela contagem; nulo enquanto houver peça sem contar ou contada acima do que foi enviado. */
export function faltaNaContagem(linhas: Linha[], contadas: Record<number, string>): number | null {
  let falta = 0;
  for (const l of linhas) {
    const texto = (contadas[l.linha] ?? '').trim().replace(',', '.');
    const n = Number(texto);
    if (texto === '' || !Number.isFinite(n) || n < 0 || n > l.enviada) return null;
    falta += l.enviada - n;
  }
  return Math.round(falta * 10000) / 10000;
}
