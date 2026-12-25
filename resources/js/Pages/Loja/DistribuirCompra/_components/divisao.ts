// A divisão digitada e o corpo de POST /loja/distribuir-compra/{compra}. Sem JSX, para o teste ler direto.
export interface LinhaDaCompra {
  variation_id: number; produto: string; grade: string; sku: string; chegou: number; para_dividir: number;
  lojas: Record<string, { tem: number; vem: number; vendeu: number }>;
  vendas: Record<string, number>; minimo: Record<string, number>;
}
export interface CompraAberta { id: number; ref: string; origem: { id: number; nome: string }; temMinimo: boolean; linhas: LinhaDaCompra[] }
/** variação => loja => peças */
export type Divisao = Record<number, Record<string, number>>;

const arredondar = (n: number) => Math.round(n * 10000) / 10000;
export const dividido = (d: Divisao, l: LinhaDaCompra) => arredondar(Object.values(d[l.variation_id] ?? {}).reduce((s, q) => s + q, 0));
export const fica = (d: Divisao, l: LinhaDaCompra) => arredondar(l.para_dividir - dividido(d, l));
export const sugerida = (linhas: LinhaDaCompra[], qual: 'vendas' | 'minimo'): Divisao => Object.fromEntries(linhas.map((l) => [l.variation_id, { ...l[qual] }]));
export const daLoja = (d: Divisao, loja: number) => arredondar(Object.values(d).reduce((s, x) => s + (x[loja] ?? 0), 0));
export const celulas = (d: Divisao) => Object.entries(d).flatMap(([v, lojas]) => Object.entries(lojas).filter(([, q]) => q > 0)
  .map(([loja, quantidade]) => ({ location_id: Number(loja), variation_id: Number(v), quantidade })));
