// Peças comuns das telas de consignação (roteiro Devolução V3.2, onda 8).
// Tipos com paridade ConsignacaoController (index, acerto) e os rótulos de estado.

import type { Nota } from '@/Pages/Loja/_shared/nota';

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
  /** Só na condicional. */
  devolver_ate?: string | null;
  vencida?: boolean;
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
  /** Só na condicional. */
  devolver_ate?: string | null;
  vencida?: boolean;
  vendedora?: string | null;
  celular?: string | null;
  lembrete?: string | null;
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
  /** Só na condicional, com a chave `nota_da_condicional` (UC-VLOJ-650). */
  fiscal?: { notas: (Nota & { nome: string })[]; prazo: { ate: string; dias: number; texto: string } | null; abrir?: boolean };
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

/** Consignação (revendedor) ou condicional (o cliente leva para provar em casa). O servidor só manda `tipo` na condicional. */
export type TipoDaRemessa = 'consignacao' | 'condicional';

const CONSIGNACAO = {
  base: '/vendas/consignacoes',
  buscaDePessoas: 'revendedores',
  titulo: 'Consignações',
  documento: 'Remessa',
  documentos: 'remessas',
  quem: 'revendedor',
  Quem: 'Revendedor',
  comQuem: 'com os revendedores',
  emPoderDe: 'em poder de revendedores',
  buscaNaLista: 'Número, revendedor ou rota',
  legenda: 'Remessas em consignação',
  nova: 'Nova remessa',
  novaTitulo: 'Nova remessa em consignação',
  novaDescricao: 'A mercadoria sai do estoque da loja e fica em poder do revendedor até o acerto.',
  vazio: 'Use "Nova remessa" para mandar mercadoria em consignação a um revendedor.',
  acerto: 'Acerto da consignação',
  voltar: 'Voltar às consignações',
  origem: 'Remessa em consignação',
  acertoDescricao: 'Para cada item: quanto o revendedor vendeu (é cobrado) e quanto sobrou e volta (entra no estoque).',
  vendeu: 'Vendeu',
  fica: 'Fica com ele',
  tudoVendido: 'Tudo vendido',
  observacoes: ['Não vendido na rota', 'Fim da rota', 'Produto avariado na rota'],
  observacaoPadrao: 'Não vendido na rota',
};

const CONDICIONAL: typeof CONSIGNACAO = {
  base: '/vendas/condicionais',
  buscaDePessoas: 'clientes',
  titulo: 'Condicionais',
  documento: 'Condicional',
  documentos: 'condicionais',
  quem: 'cliente',
  Quem: 'Cliente',
  comQuem: 'com os clientes',
  emPoderDe: 'com os clientes',
  buscaNaLista: 'Número ou cliente',
  legenda: 'Condicionais',
  nova: 'Nova condicional',
  novaTitulo: 'Nova condicional',
  novaDescricao: 'O cliente leva as peças para provar. Elas saem do estoque da loja e não vendem no balcão até voltarem.',
  vazio: 'Use "Nova condicional" para registrar as peças que o cliente vai provar em casa.',
  acerto: 'Acerto da condicional',
  voltar: 'Voltar às condicionais',
  origem: 'Condicional',
  acertoDescricao: 'Para cada peça: quantas voltaram (entram no estoque) e com quantas o cliente ficou (viram venda).',
  vendeu: 'Ficou',
  fica: 'Continua fora',
  tudoVendido: 'O que não voltou vira venda',
  observacoes: ['Não serviu', 'Não gostou', 'Veio com defeito'],
  observacaoPadrao: '',
};

export type TextosDaRemessa = typeof CONSIGNACAO;

export const textosDe = (tipo?: TipoDaRemessa): TextosDaRemessa => (tipo === 'condicional' ? CONDICIONAL : CONSIGNACAO);

/** Menu de cima: a condicional não leva para a consignação, que pode estar desligada. */
export const navDe = (tipo?: TipoDaRemessa) =>
  tipo === 'condicional' ? [...NAV_VENDAS.slice(0, 3), { label: 'Condicionais', href: '/vendas/condicionais', inertia: true }] : NAV_VENDAS;

/** Identifica um envio: reenviado por clique duplo ou falha de rede, o servidor não cria outra venda. */
export const novaChave = (): string =>
  typeof crypto !== 'undefined' && 'randomUUID' in crypto ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2)}`;
