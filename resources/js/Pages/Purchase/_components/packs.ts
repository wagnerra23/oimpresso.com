// Pack de fábrica (chave `pack_na_compra`): caixas × peças de cada tamanho, na cor escolhida, somadas ao que já está na grade.
import type { GradeCell, GradeCol, GradeRow } from './GradeMatrixInput';
import type { SugestaoNaGrade } from './curvaDeCompra';

export interface Pack {
  id: number;
  nome: string;
  pecas: number;
  composicao: { tamanho: string; pecas: number }[];
}

export type PackAberto = { ok: true; sugestao: SugestaoNaGrade } | { ok: false; erro: string };

const igual = (a: string, b: string) => a.trim().toLocaleLowerCase('pt-BR') === b.trim().toLocaleLowerCase('pt-BR');

export function abrirPack(pack: Pack, caixas: number, colId: GradeCol['id'], rows: GradeRow[], cols: GradeCol[], mapa: Record<string, number>, atuais: GradeCell[]): PackAberto {
  const soma = new Map(atuais.map((c) => [`${c.rowId}__${c.colId}`, c.qty]));
  const faltam: string[] = [];
  for (const { tamanho, pecas } of pack.composicao) {
    const linha = rows.find((r) => igual(r.label, tamanho));
    const chave = linha ? `${linha.id}__${colId}` : '';
    if (mapa[chave] == null) faltam.push(tamanho);
    else soma.set(chave, (soma.get(chave) ?? 0) + pecas * caixas);
  }
  // Tamanho que a peça não tem: nada entra, senão a caixa chegaria com peça a menos.
  if (faltam.length > 0) return { ok: false, erro: `Esta peça não tem ${faltam.length === 1 ? 'o tamanho' : 'os tamanhos'} ${faltam.join(', ')} do pack. Cadastre antes ou preencha à mão.` };

  const cells: GradeCell[] = [];
  rows.forEach((r) => cols.forEach((c) => {
    const chave = `${r.id}__${c.id}`;
    const qty = soma.get(chave) ?? 0;
    const variationId = mapa[chave];
    if (qty > 0 && variationId != null) cells.push({ rowId: r.id, colId: c.id, variationId, qty });
  }));
  return { ok: true, sugestao: { initialQty: Object.fromEntries(soma), cells, pecasFora: 0 } };
}

/** O preço da caixa dividido pelas peças dela. */
export const custoPorPeca = (precoDaCaixa: number, pack: Pack): number => Number((precoDaCaixa / pack.pecas).toFixed(4));
