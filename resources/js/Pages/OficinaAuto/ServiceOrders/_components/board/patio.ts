// Regras de leitura do Pátio (sem componente): prazo, aviso do cartão e a faixa "agora".
// Tudo sai do payload do quadro; nada aqui decide etapa nem calcula valor.

import type { ServiceOrderCardData } from './ServiceOrderKanbanCard';

/** Etapa FSM de cada OS, pelo id. */
export type StageInfoMap = Map<number, { key: string; name: string; color: string | null; index: number }>;

export type Tom = 'neutro' | 'neg' | 'warn' | 'pos';

export const TOM_TEXTO: Record<Tom, string> = {
  neutro: 'text-muted-foreground',
  neg: 'text-destructive-fg',
  warn: 'text-warning-fg',
  pos: 'text-success-fg',
};

const DIA = 24 * 60 * 60 * 1000;
const inicioDoDia = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
const dias = (n: number) => (n === 1 ? '1 dia' : `${n} dias`);
const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

export function prazoDoCartao(card: Pick<ServiceOrderCardData, 'expected_completion' | 'is_overdue'>, agora = new Date()): { txt: string; tom: Tom } {
  const d = card.expected_completion ? new Date(card.expected_completion) : null;
  if (!d || Number.isNaN(d.getTime())) return { txt: 'Sem prazo', tom: 'neutro' };
  const hora = d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
  const distancia = Math.round((inicioDoDia(d) - inicioDoDia(agora)) / DIA);
  if (card.is_overdue) {
    return { txt: distancia < 0 ? `Atrasada ${dias(-distancia)}` : `Atrasada desde ${hora}`, tom: 'neg' };
  }
  if (distancia === 0) return { txt: `Hoje ${hora}`, tom: 'warn' };
  if (distancia === 1) return { txt: `Amanhã ${hora}`, tom: 'neutro' };
  return { txt: d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' }), tom: 'neutro' };
}

/** Uma linha por cartão: o que está segurando a OS nesta etapa. */
export function avisoDoCartao(card: ServiceOrderCardData): { txt: string; tom: Tom } | null {
  if (!card.in_pipeline) return { txt: 'Ainda não entrou no fluxo', tom: 'warn' };
  if (card.aprovacao === 'approved') return { txt: 'Cliente aprovou', tom: 'pos' };
  if (card.aprovacao === 'declined') return { txt: 'Cliente recusou', tom: 'neg' };
  if (card.aprovacao === 'pending') return { txt: 'Esperando o cliente', tom: 'neutro' };
  if (card.aprovacao === 'none') return { txt: 'Link ainda não enviado', tom: 'warn' };
  if (card.cobranca?.situacao === 'paga') return { txt: 'Pago', tom: 'pos' };
  if (card.cobranca?.situacao === 'aberta') {
    return { txt: card.cobranca.aberto !== null ? `A receber ${brl(card.cobranca.aberto)}` : 'A receber', tom: 'neutro' };
  }
  if (card.dvi_critico > 0) {
    return { txt: `${card.dvi_critico} ${card.dvi_critico === 1 ? 'item crítico' : 'itens críticos'} na vistoria`, tom: 'neg' };
  }
  return null;
}

export const faltaNaConferencia = (card: ServiceOrderCardData): string[] => card.conferencia?.falta ?? [];

export const textoDaFalta = (falta: string[]): string =>
  falta.length === 0 ? 'Tudo certo para avançar' : `Falta: ${falta.join(' · ')}`;

export type AtencaoKey = 'atraso' | 'cliente' | 'receber';

/** Faixa do topo: o que pede ação agora. Cada item conta e filtra pelo mesmo teste. */
export const ATENCAO: ReadonlyArray<{ id: AtencaoKey; label: string; tom: Tom; testa: (c: ServiceOrderCardData) => boolean }> = [
  { id: 'atraso', label: 'atrasadas', tom: 'neg', testa: (c) => c.is_overdue },
  { id: 'cliente', label: 'esperando o cliente', tom: 'warn', testa: (c) => c.aprovacao === 'pending' },
  { id: 'receber', label: 'prontas a receber', tom: 'neutro', testa: (c) => c.cobranca?.situacao === 'aberta' },
];

/** Atrasadas primeiro, depois o prazo mais próximo; sem prazo por último. */
export function ordenarPorUrgencia(rows: ServiceOrderCardData[]): ServiceOrderCardData[] {
  const prazo = (c: ServiceOrderCardData) => (c.expected_completion ? new Date(c.expected_completion).getTime() : Infinity);
  return [...rows].sort((a, b) => Number(b.is_overdue) - Number(a.is_overdue) || (prazo(a) === prazo(b) ? 0 : prazo(a) - prazo(b)));
}

/** Boxes cadastrados com pelo menos uma OS. Duas OS no mesmo box ocupam um box só. */
export function boxesEmUso(cards: ServiceOrderCardData[], boxes: string[]): number {
  return boxes.filter((b) => cards.some((c) => c.box === b)).length;
}
