// Peças comuns das telas de consignação (roteiro Devolução V3.2, onda 8).
// Tipos com paridade ConsignacaoController (index, acerto) e os rótulos de estado.

export interface RemessaLinha {
  id: number;
  numero: string;
  estado: string;
  revendedor: string;
  rota: string | null;
  com_nota: boolean;
  local: string;
  saida_em: string;
  saiu: number;
  em_poder: number;
  valor_em_poder: number;
  acertos: number;
}

export interface RemessaCabecalho {
  id: number;
  numero: string;
  estado: string;
  revendedor: string;
  contact_id: number;
  rota: string | null;
  com_nota: boolean;
  local: string;
  location_id: number;
  saida_em: string;
  observacao: string | null;
  encerrada_em: string | null;
  pode_cancelar: boolean;
}

export interface RemessaItem {
  id: number;
  produto: string;
  sku: string;
  unidade: string;
  saiu: number;
  vendido: number;
  devolvido: number;
  em_poder: number;
  preco: number;
}

export interface AcertoResumo {
  id: number;
  numero: string;
  estado: string;
  data: string;
  vendeu: number;
  voltou: number;
  valor: number;
  forma: string | null;
  documento: string;
  venda_id: number | null;
  venda_numero: string | null;
  situacao_pagamento: string | null;
}

export interface DetalheRemessa {
  remessa: RemessaCabecalho;
  itens: RemessaItem[];
  acertos: AcertoResumo[];
}

export interface Local {
  id: number;
  nome: string;
}

/** Estado da remessa → rótulo e tom do StatusBadge. */
export const ESTADOS_REMESSA: Record<string, { rotulo: string; tom: 'warning' | 'success' | 'outline' }> = {
  aberta: { rotulo: 'Aberta', tom: 'warning' },
  encerrada: { rotulo: 'Encerrada', tom: 'success' },
  cancelada: { rotulo: 'Cancelada', tom: 'outline' },
};

export const NAV_VENDAS = [
  { label: 'Vendas', href: '/sells', inertia: true },
  { label: 'Caixa do dia', href: '/vendas/caixa', inertia: true },
  { label: 'Devoluções', href: '/vendas/devolucoes', inertia: true },
  { label: 'Consignações', href: '/vendas/consignacoes', inertia: true },
];

/** "12,5" / "12.5" / "1.234,5" → número (vazio = 0). */
export const lerNumero = (s: string): number => {
  const t = String(s ?? '').trim();
  if (t === '') return 0;
  const n = t.includes(',') ? Number(t.replace(/\./g, '').replace(',', '.')) : Number(t);
  return Number.isFinite(n) ? n : 0;
};

export const fmtQtdC = (n: number): string => new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 4 }).format(n || 0);
