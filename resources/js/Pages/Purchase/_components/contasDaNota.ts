// US-COM-003: tipos e contas da nota do fornecedor (XML) que preenche a Nova compra. Fora do .tsx porque o
// arquivo de componente só exporta componente (react-refresh/only-export-components).

export interface LinhaDaNota {
  product_name: string;
  product_id: number;
  variation_id: number;
  unit_id: null;
  unit_name: string;
  quantity: number;
  pp_without_discount: number;
  discount_percent: number;
  item_tax: number;
  tax_id: null;
  purchase_price: number;
  purchase_price_inc_tax: number;
  lot_number: string | null;
  exp_date: string | null;
  mfg_date: string | null;
  /** Posição do item na nota (a mesma nota pode dar duas linhas: por lote ou por pedido). */
  item_da_nota: number;
  nota_quantidade: number;
  nota_unidade: string;
  nota_fator: number;
  /** US-ESTOQUE-040: a nota veio em kg e a linha já está em folhas, com o custo de mais casas. */
  papel_em_kg?: boolean;
  bonificacao: boolean;
  /** Quanto o custo passa do último pago, em %. */
  acima_do_ultimo: number;
  purchase_order_line_id?: number;
  purchase_order_id?: number;
  pedido_ref?: string | null;
  po_pedido?: number;
  po_recebido?: number;
  pedido_custo?: number;
}

export interface SugestaoDaNota {
  variation_id: number;
  nome: string;
  unidade: string;
  motivo: string;
}

export interface ItemALigar {
  item: number;
  codigo: string | null;
  descricao: string;
  unidade: string;
  quantidade: number;
  valor: number;
  sugestoes: SugestaoDaNota[];
}

export interface NotaDaCompra {
  id: number;
  numero: string;
  serie: string;
  data: string | null;
  fornecedor: { id: number; nome: string } | null;
  fornecedor_na_nota: string;
  valor_da_nota: number;
  bonificado: number;
  valor_a_pagar: number;
  compra_id: number | null;
  /** Do valor a pagar, o que não está nas linhas: item sem produto e arredondamento. */
  fora_dos_itens: number;
  vencimentos: { numero: string; data: string; valor: number }[];
  itens_a_ligar: ItemALigar[];
  linhas: LinhaDaNota[];
  pedidos: number[];
}

export interface NotaPendente {
  id: number;
  fornecedor: string;
  numero: string;
  data: string;
  valor: number;
  compra_id: number | null;
}

/** Junta as linhas da nota às da tela: guarda o que a pessoa já ajustou e só acrescenta o item que entrou agora. */
export function juntarLinhas<T extends { item_da_nota?: number }>(naTela: T[], nota: NotaDaCompra): (T | LinhaDaNota)[] {
  const daNota = new Set(nota.linhas.map((l) => l.item_da_nota));
  const ficam = naTela.filter((l) => l.item_da_nota == null || daNota.has(l.item_da_nota));
  const jaEstao = new Set(ficam.map((l) => l.item_da_nota));
  return [...ficam, ...nota.linhas.filter((l) => !jaEstao.has(l.item_da_nota))];
}

const DIA = 86_400_000;
const meiaNoite = (iso: string) => Date.parse(`${iso.slice(0, 10)}T00:00:00Z`);

/** Prazo da compra em dias até o primeiro vencimento da nota. Nulo quando a nota não traz vencimento. */
export function prazoDaNota(nota: NotaDaCompra, dataDaCompra: string): number | null {
  const datas = nota.vencimentos.map((v) => v.data).filter(Boolean).sort();
  if (!datas[0]) return null;
  const dias = Math.round((meiaNoite(datas[0]) - meiaNoite(dataDaCompra)) / DIA);
  return Number.isFinite(dias) ? Math.max(0, dias) : null;
}

export const dataCurta = (iso: string | null) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '');
export const numero = (v: number, casas = 4) => v.toLocaleString('pt-BR', { maximumFractionDigits: casas });
export const dinheiroDaNota = (v: number, casas = 2) =>
  v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: casas });
