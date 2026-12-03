// Mensalidade da associada — tipos e formatadores (separados do componente para o fast refresh).

export type SituacaoMensalidade = 'em_dia' | 'atrasada' | 'sem_mensalidade';

export interface Mensalidade {
  situacao: SituacaoMensalidade;
  meses: number;
}

const moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
export const moedaBR = (v: number | null | undefined) => (v === null || v === undefined ? '—' : moeda.format(v));

/** "Em dia" · "Atrasada · 3 meses" · "Sem mensalidade". */
export function rotuloMensalidade(m: Mensalidade): string {
  if (m.situacao === 'atrasada') return `Atrasada · ${m.meses} ${m.meses === 1 ? 'mês' : 'meses'}`;
  if (m.situacao === 'em_dia') return 'Em dia';
  return 'Sem mensalidade';
}

/** Situação de um título da mensalidade no histórico (servidor: aberta, paga, atrasada, cancelada, sem_titulo). */
export const ROTULO_TITULO: Record<string, { texto: string; tom: 'success' | 'danger' | 'warning' | 'neutral' }> = {
  paga: { texto: 'Pago', tom: 'success' },
  aberta: { texto: 'A vencer', tom: 'warning' },
  atrasada: { texto: 'Vencido', tom: 'danger' },
  cancelada: { texto: 'Cancelado', tom: 'neutral' },
  sem_titulo: { texto: 'Sem título', tom: 'neutral' },
};
