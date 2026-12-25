// O que a pessoa viu em cada linha, e a sugestão de reprovar o lote. Sem JSX, para o teste ler direto.
export interface LinhaParaOlhar {
  id: number; nome: string; entrou: number; na_loja: number; olhar: number;
  feita: { resultado: 'aprovado' | 'reprovado' | 'parcial'; reprovadas: number; amostra: number | null; motivo: string | null } | null;
}
export interface Visto { amostra: number; defeitos: number; motivo: string; /** nulo: segue a sugestão */ lote: boolean | null }

export const inicial = (l: LinhaParaOlhar): Visto => ({ amostra: l.olhar, defeitos: 0, motivo: '', lote: null });
/** Mais defeitos que o aceito na amostra: o lote inteiro volta, a não ser que a pessoa diga outra coisa. */
export const reprovaOLote = (v: Visto, aceita: number) => v.defeitos > 0 && (v.lote ?? v.defeitos > aceita);
export const voltam = (l: LinhaParaOlhar, v: Visto, aceita: number) => (reprovaOLote(v, aceita) ? l.na_loja : v.defeitos);
export function problema(l: LinhaParaOlhar, v: Visto): string | null {
  if (v.amostra <= 0 || v.amostra > l.entrou) return `${l.nome}: olhe de 1 a ${l.entrou} peças.`;
  if (v.defeitos > v.amostra) return `${l.nome}: há mais defeitos do que peças olhadas.`;
  if (v.defeitos > 0 && !v.motivo.trim()) return `${l.nome}: diga qual foi o defeito.`;
  return null;
}
export const corpo = (linhas: LinhaParaOlhar[], vistos: Record<number, Visto>, aceita: number) => ({
  linhas: linhas.filter((l) => !l.feita).map((l) => { const v = vistos[l.id] ?? inicial(l); return { id: l.id, amostra: v.amostra, defeitos: v.defeitos, lote: reprovaOLote(v, aceita), motivo: v.motivo.trim() || null }; }),
});
