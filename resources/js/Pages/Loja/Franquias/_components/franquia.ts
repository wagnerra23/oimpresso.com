// O que a tela de franquias recebe do servidor. As contas de dinheiro são todas de lá.
export interface Franqueado {
  id: number; nome: string; lojas: { id: number; nome: string }[]; de_fora: boolean;
  /** O contrato só vem para a rede e para quem vê relatório. */
  contact_id?: number; royalties_pct?: number; fundo_pct?: number; minimo?: number; dia_vencimento?: number; tabela?: number | null; inicio?: string; fim?: string | null;
}
export interface ContaDoMes {
  franqueado_id: number; nome: string; vendas: number; devolucoes: number; base: number; royalties_pct: number; fundo_pct: number; minimo: number; pelo_minimo: boolean; royalties: number; fundo: number; total: number;
  partes: { de: string; vendas: number; devolucoes: number }[]; vencimento: string; pode_fechar: boolean; falta_relatorio: boolean; relatorio: { vendas: number; devolucoes: number; origem: string } | null;
  fechado: { id: number; quando: string; conta: string | null; mudou: number } | null;
}
export interface PedidoNaLista { id: number; situacao: string; nome: string; loja: string | null; total: number; quando: string }
export interface ItemDoPedido { id: number; nome: string; sku: string; pedida: number; aprovada: number | null; separada: number | null; preco: number; saldos: Record<string, number> }
export interface PedidoAberto { id: number; franqueado_id: number; situacao: string; total: number; observacao: string | null; motivo: string | null; de_fora: boolean; origem_id: number | null; venda_id: number | null; transferencia_id: number | null; conta: string | null; itens: ItemDoPedido[] }

export const CONTA: Record<string, string> = { aberto: 'A receber', parcial: 'Paga em parte', quitado: 'Paga', cancelado: 'Cobrança cancelada no Financeiro' };
export const mesDaFranquia = (m: string) => new Date(`${m}-15T12:00:00`).toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' });
export const taxaDaFranquia = (v: number) => `${v.toLocaleString('pt-BR', { maximumFractionDigits: 2 })}%`;

/** De onde partem as quantidades de cada passo: aprovar parte do pedido, separar parte do aprovado e do que a loja tem. */
export function quantidadesDoPasso(itens: ItemDoPedido[], passo: 'aprovar' | 'separar', origem: string | null): Record<number, number> {
  return Object.fromEntries(itens.map((i) => {
    if (passo === 'aprovar') return [i.id, i.pedida];
    const aprovada = i.aprovada ?? 0;
    return [i.id, origem ? Math.min(aprovada, Math.max(0, i.saldos[origem] ?? 0)) : aprovada];
  }));
}
