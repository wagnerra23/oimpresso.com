// Frente de caixa (US-SELL-090): o carrinho, a conta e o pedido que vai para `POST /pos`.
//
// TIER 0 — VALOR. O desconto da peça é em %, mas vira centavos por unidade, e a linha fecha sozinha. O total é a soma das
// linhas, arredondada uma vez; a linha mostrada é a diferença entre somas arredondadas, então as partes sempre dão o total.
// Preço, limite, promoção e estoque são conferidos de novo no servidor.
import type { ParcelaDoCrediario } from '../../../_components/crediario';
import { linhaDoCredito } from '../../../_components/adiantamentoSugerido';
import { brl } from '../pos';

export interface Peca { id: number; nome: string; tamanho: string | null; cor: string | null; sku: string; ean: string; preco: number; cheio: number | null; saldo: number }
export interface Produto { id: number; nome: string; sku: string; foto: string | null; controla_estoque: boolean; pecas: Peca[] }
export interface Item {
  product_id: number; variation_id: number; nome: string; variacao: string; sku: string; foto: string | null;
  preco: number; cheio: number | null; saldo: number; controla: boolean; quantidade: number;
  /** Percentual de desconto desta peça. */
  desconto: number;
}
export interface Cliente { id: number; nome: string; telefone: string; consumidor: boolean; credito: number; tabela: number | null; aviso: string }
export interface Pagamento { metodo: string; centavos: number; cartao?: 'debit' | 'credit'; nota?: string }

export type Forma = 'dinheiro' | 'cartao' | 'pix' | 'prazo' | 'dividir';
export type Acao = 'desconto' | 'troca' | 'suspender' | 'orcamento' | 'cancelar';
export const FORMAS_DO_CAIXA: { id: Forma; nome: string; tecla: string }[] = [
  { id: 'dinheiro', nome: 'Dinheiro', tecla: 'F6' }, { id: 'cartao', nome: 'Cartão', tecla: 'F7' }, { id: 'pix', nome: 'Pix', tecla: 'F8' },
  { id: 'prazo', nome: 'A prazo', tecla: 'F9' }, { id: 'dividir', nome: 'Dividir', tecla: 'F10' },
];

export const deCentavos = (c: number) => brl.format(c / 100);
export const campo = (c: number) => (c / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: false });
/** O `toFixed` tira o resíduo do ponto flutuante: 1,15 × 50% é meio centavo certo, e não 57,4999. */
const centavos = (v: number) => Math.round(Number((v * 100).toFixed(6)));
export const quantas = (n: number) => (n === 1 ? '1 peça' : `${n.toLocaleString('pt-BR', { maximumFractionDigits: 3 })} peças`);

/** Em reais, já no centavo: 15% de 59,90 = 8,99. Nunca passa do preço. */
export const descontoPorUnidade = (i: Pick<Item, 'preco' | 'desconto'>) => Math.min(i.preco, centavos((i.preco * Math.min(100, Math.max(0, i.desconto))) / 100) / 100);

export interface Conta { pecas: number; linhas: number[]; soma: number; desconto: number; total: number }

/** Tudo em centavos. `tirar` é o que sai do pedido inteiro (desconto da venda, leve e pague e cupom). */
export function fazerConta(itens: Item[], descontoDaVenda: number, outros = 0): Conta {
  let corrido = 0;
  let antes = 0;
  const linhas = itens.map((i) => {
    corrido += i.quantidade * (i.preco - descontoPorUnidade(i));
    const agora = centavos(corrido);
    const linha = agora - antes;
    antes = agora;
    return linha;
  });
  const desconto = Math.min(antes, Math.max(0, descontoDaVenda) + Math.max(0, outros));
  return { pecas: itens.reduce((n, i) => n + i.quantidade, 0), linhas, soma: antes, desconto, total: antes - desconto };
}

export function itemDe(p: Produto, v: Peca, quantidade = 1): Item {
  return { product_id: p.id, variation_id: v.id, nome: p.nome, variacao: v.nome, sku: v.sku || p.sku, foto: p.foto, preco: v.preco, cheio: v.cheio, saldo: v.saldo, controla: p.controla_estoque, quantidade, desconto: 0 };
}

/** Quanto ainda cabe no carrinho. Infinito quando a peça não controla estoque ou a empresa vende sem saldo. */
export const limiteDe = (i: Pick<Item, 'controla' | 'saldo'>, vendeSemSaldo: boolean) => (vendeSemSaldo || !i.controla ? Infinity : Math.max(0, i.saldo));

/** Preço e saldo novos nas mesmas linhas (trocou o cliente ou a loja). Peça que a loja não tem sai, e a tela avisa quais. */
export function comPrecosDe(itens: Item[], produtos: Produto[]): { itens: Item[]; saiu: string[] } {
  const novas = new Map(produtos.flatMap((p) => p.pecas.map((v) => [v.id, { p, v }] as const)));
  const saiu: string[] = [];
  return {
    itens: itens.flatMap((i) => {
      const n = novas.get(i.variation_id);
      if (!n) { saiu.push(i.nome); return []; }
      return [{ ...itemDe(n.p, n.v, i.quantidade), desconto: i.desconto }];
    }),
    saiu,
  };
}

export interface Matriz { tamanhos: string[]; cores: string[]; peca: (cor: string, tamanho: string) => Peca | undefined }

/** Cor nas linhas e tamanho nas colunas. Nulo quando a grade não fecha (peça sem cor e tamanho, ou par repetido): aí vale a lista. */
export function matrizDe(pecas: Peca[]): Matriz | null {
  if (pecas.length < 2 || pecas.some((p) => !p.tamanho && !p.cor)) return null;
  const pares = new Map(pecas.map((p) => [`${p.cor ?? ''}|${p.tamanho ?? ''}`, p]));
  if (pares.size !== pecas.length) return null;
  const tamanhos = [...new Set(pecas.map((p) => p.tamanho ?? ''))];
  const cores = [...new Set(pecas.map((p) => p.cor ?? ''))];
  if (tamanhos.length < 2 || tamanhos.length > 8) return null;
  return { tamanhos, cores, peca: (c, t) => pares.get(`${c}|${t}`) };
}

/** Notas que o cliente costuma entregar: a próxima cédula redonda acima do total. */
export const notasPara = (total: number) => [...new Set([1000, 2000, 5000, 10000, 20000].map((n) => Math.ceil(total / n) * n))].filter((v) => v > total).slice(0, 3);

/** Divisão entre formas: o troco só sai do dinheiro. Devolve o que gravar (sem o troco), ou nulo se não fecha. */
export function fecharDivisao(formas: Pagamento[], total: number): { pagamentos: Pagamento[]; troco: number } | null {
  const soma = formas.reduce((s, f) => s + f.centavos, 0);
  const dinheiro = formas.filter((f) => f.metodo === 'cash').reduce((s, f) => s + f.centavos, 0);
  const troco = soma - total;
  if (formas.length === 0 || formas.some((f) => f.centavos <= 0) || troco < 0 || troco > dinheiro) return null;
  let resto = troco;
  const pagamentos = formas.map((f) => {
    const tira = f.metodo === 'cash' ? Math.min(f.centavos, resto) : 0;
    resto -= tira;
    return { ...f, centavos: f.centavos - tira };
  }).filter((f) => f.centavos > 0);
  return { pagamentos, troco };
}

export interface Venda {
  loja: number; cliente: Cliente; tabela: number | null; itens: Item[]; descontoDaVenda: number; vendedora: number | null; cpf: string;
  /** Centavos. */
  total: number; credito: number; pagamentos: Pagamento[]; orcamento: boolean; agora: string;
  parcelas?: ParcelaDoCrediario[]; venceEmDias?: number; campanhas: Record<string, unknown>; pix?: number | 'sem_confirmacao';
}

/** O pedido de `POST /pos`, com os mesmos campos da venda completa (Create.tsx). */
export function pedidoDaVenda(v: Venda): Record<string, unknown> {
  const credito = v.orcamento ? null : linhaDoCredito(v.credito / 100, '');
  const pagos = v.orcamento ? [] : v.pagamentos.map((p) => ({ method: p.metodo, amount: p.centavos / 100, paid_on: '', account_id: null, note: p.nota ?? '', ...(p.cartao ? { card_type: p.cartao } : {}) }));
  return {
    origem_tela: 'frente_de_caixa', is_direct_sale: 1, is_recurring: 0, is_save_and_print: 0,
    location_id: v.loja, contact_id: v.cliente.id, transaction_date: v.agora, status: v.orcamento ? 'quotation' : 'final',
    invoice_scheme_id: null, invoice_no: '', pay_term_number: v.venceEmDias ?? '', pay_term_type: 'days', tax_rate_id: null,
    price_group: v.tabela, default_price_group: v.tabela,
    products: v.itens.map((i) => ({
      product_id: i.product_id, variation_id: i.variation_id, name: i.nome, variation: i.variacao, sku: i.sku, quantity: i.quantidade,
      unit_price: i.preco, unit_price_inc_tax: i.preco, item_tax: 0, tax_id: null, line_discount_type: 'fixed', line_discount_amount: descontoPorUnidade(i),
      imei_number: '', enable_stock: 1, product_type: 'single',
    })),
    discount_type: 'fixed', discount_amount: v.descontoDaVenda / 100, rp_redeemed: 0, rp_redeemed_amount: '0.00',
    payment: credito ? [credito, ...pagos] : pagos,
    commission_agent: v.vendedora, sale_note: '', staff_note: '', shipping_details: '', shipping_address: '', shipping_charges: 0, shipping_status: '', delivered_to: '',
    final_total: v.total / 100, cpf_nota: v.cpf.replace(/\D/g, ''),
    ...v.campanhas,
    ...(v.parcelas && v.parcelas.length > 0 && !v.orcamento ? { parcelas_plano: v.parcelas } : {}),
    ...(v.pix === 'sem_confirmacao' ? { pix_sem_confirmacao: 1 } : v.pix ? { pix_confirmado: v.pix } : {}),
  };
}

/** "02/01/2027 14:05", o formato que a venda completa envia. */
export function agoraDaVenda(d = new Date()): string {
  const z = (n: number) => String(n).padStart(2, '0');
  return `${z(d.getDate())}/${z(d.getMonth() + 1)}/${d.getFullYear()} ${z(d.getHours())}:${z(d.getMinutes())}`;
}
