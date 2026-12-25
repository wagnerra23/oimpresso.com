// Divisão da venda entre vendedoras.
export type Linha = { id: string; pct: number };

/** O que falta para as partes fecharem 100%; zero = pode gravar. */
export const faltaNaDivisao = (partes: Linha[]) => Math.round((100 - partes.reduce((s, p) => s + p.pct, 0)) * 100) / 100;
