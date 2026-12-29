// Histórico de faturas dos últimos 12 meses (UC-RBSUB-17): tipos e textos, sem JSX.
// O dado vem de SubscriptionIndexPresenter::historico12Meses; aqui só se descreve o que foi contado.

export type EstadoMes = 'paga' | 'vencida' | 'aberta' | 'cancelada' | 'sem';

export interface HistoricoMes {
  /** 'YYYY-MM' */
  mes: string;
  estado: EstadoMes;
  pagas: number;
  vencidas: number;
  abertas: number;
  canceladas: number;
}

const plural = (n: number, um: string, varios: string) => `${n} ${n === 1 ? um : varios}`;

/** "dezembro de 2026" a partir de 'YYYY-MM' (sem fuso: monta a data local no dia 1). */
export function nomeDoMes(mes: string, formato: 'long' | 'short' = 'long'): string {
  const [a = 1970, m = 1] = mes.split('-').map(Number);
  const d = new Date(a, m - 1, 1);
  return formato === 'long'
    ? d.toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' })
    : d.toLocaleDateString('pt-BR', { month: 'short' }).replace('.', '');
}

/** O que o mês teve, só com o que foi contado: "1 paga", "1 vencida sem pagamento", "sem fatura". */
export function descreverMes(h: HistoricoMes): string {
  const partes: string[] = [];
  if (h.pagas) partes.push(plural(h.pagas, 'paga', 'pagas'));
  if (h.vencidas) partes.push(plural(h.vencidas, 'vencida sem pagamento', 'vencidas sem pagamento'));
  if (h.abertas) partes.push(plural(h.abertas, 'em aberto', 'em aberto'));
  if (h.canceladas) partes.push(plural(h.canceladas, 'cancelada', 'canceladas'));
  if (partes.length === 0) return 'sem fatura';
  const total = h.pagas + h.vencidas + h.abertas + h.canceladas;
  return `${plural(total, 'fatura', 'faturas')}: ${partes.join(', ')}`;
}
