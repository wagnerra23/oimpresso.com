// O estado e o envio da grade de mínimo e máximo: só vão as células que a pessoa mudou.
import { formatDecimalPtBR, parseDecimalPtBR } from '@/Lib/numberPtBR';

export interface Celula { minimo: number | null; maximo: number | null; saldo: number; vendeu: number }
export interface LinhaDaGrade { variation_id: number; grade: string; lojas: Record<string, Celula> }
export interface GradeDoProduto { produto: { id: number; nome: string }; linhas: LinhaDaGrade[] }
export interface Digitado { minimo: string; maximo: string }
export type Rascunho = Record<string, Digitado>;
export interface CelulaEnviada { location_id: number; variation_id: number; minimo: number | null; maximo: number | null }

export const chave = (loja: number | string, variacao: number) => `${loja}:${variacao}`;
const texto = (n: number | null) => (n === null ? '' : formatDecimalPtBR(n, Number.isInteger(n) ? 0 : 2));

export function rascunhoInicial(g: GradeDoProduto): Rascunho {
  const saida: Rascunho = {};
  for (const l of g.linhas) for (const [loja, c] of Object.entries(l.lojas)) saida[chave(loja, l.variation_id)] = { minimo: texto(c.minimo), maximo: texto(c.maximo) };
  return saida;
}

/** A linha (todas as lojas) repetida nos outros tamanhos e cores. */
export function repetirLinha(r: Rascunho, g: GradeDoProduto, variacao: number): Rascunho {
  const nova = { ...r };
  for (const l of g.linhas) for (const loja of Object.keys(l.lojas)) nova[chave(loja, l.variation_id)] = r[chave(loja, variacao)] ?? { minimo: '', maximo: '' };
  return nova;
}

const numero = (t: string): number | null => (t.trim() === '' ? null : parseDecimalPtBR(t));

/** As células mudadas, ou o motivo de não poder enviar (a mesma regra do servidor). */
export function celulasMudadas(g: GradeDoProduto, r: Rascunho): { celulas: CelulaEnviada[]; erro: string | null } {
  const inicial = rascunhoInicial(g);
  const celulas: CelulaEnviada[] = [];
  for (const l of g.linhas) {
    for (const loja of Object.keys(l.lojas)) {
      const k = chave(loja, l.variation_id);
      const d = r[k] ?? { minimo: '', maximo: '' };
      if (d.minimo === inicial[k]?.minimo && d.maximo === inicial[k]?.maximo) continue;
      const [minimo, maximo] = [numero(d.minimo), numero(d.maximo)];
      if ((minimo !== null && !Number.isFinite(minimo)) || (maximo !== null && !Number.isFinite(maximo))) return { celulas: [], erro: `${l.grade}: digite só números.` };
      if ((minimo === null) !== (maximo === null)) return { celulas: [], erro: `${l.grade}: preencha o mínimo e o máximo, ou deixe os dois vazios.` };
      if (minimo !== null && maximo !== null && (minimo < 0 || maximo <= 0 || minimo > maximo)) return { celulas: [], erro: `${l.grade}: o máximo não pode ser menor que o mínimo, nem zero.` };
      celulas.push({ location_id: Number(loja), variation_id: l.variation_id, minimo, maximo });
    }
  }
  return { celulas, erro: null };
}
