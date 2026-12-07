// Gravar a venda da V3 — monta o MESMO payload que `Sells/Create.tsx` posta em `/pos`.
//
// POR QUE NÃO HÁ CÁLCULO NOVO NO SERVIDOR
// `SellPosController@store` já é o caminho de produção (ROTA LIVRE, biz=4). A V3 só
// troca a tela: o pedido sai no formato do `transform()` do Create.tsx (linhas
// 699-779 em main @ e322a8117a) e o servidor faz o resto — linhas, estoque, pagamento.
//
// ⚠️ O `final_total` NÃO é recalculado pelo servidor: `TransactionUtil::createSellTransaction`
// grava `num_uf($input['final_total'])`. Por isso o total daqui segue a fórmula do
// Create.tsx (linhas 323-360) ao pé da letra, e sai arredondado a 2 casas
// (incidente `num_uf` de 2026-06-05: float de 5 casas virou milhar e inflou o total).
//
// Escopo desta primeira versão: venda NOVA, final, simples. O que a tela permite e o
// Create não sabe gravar (acréscimo, imposto do pedido, PIX/boleto, plano de parcelas,
// comissão por beneficiário) RECUSA com motivo em vez de sumir em silêncio — perder um
// acréscimo seria gravar valor errado. O que o store grava (as notas) vai no payload.

import {
  abaixoDoPrecoMinimo,
  arredondarTotal,
  bloqueioDaConfig,
  descontoDaVendaEfetivo,
  estoqueInsuficiente,
  type ConfigVenda,
} from './config-business-dominio';
import { parseBR, submitSafe } from './numeros';
import { camposDoTransporte, type TransporteDaVenda } from './entrega-dominio';

export type ItemParaGravar = {
  productId: number | null;
  variationId: number | null;
  nome: string;
  sku: string;
  qtd: string; // texto pt-BR, como na tela
  preco: string;
  desc: string; // % da linha
  acr: string; // % da linha — não suportado pelo store
  enableStock: boolean;
  tipoProduto: string;
  /** Preço de venda do cadastro (piso com `enable_msp`) e saldo na busca; só com config. */
  precoVenda?: number | null;
  estoque?: number | null;
};

export type VendaParaGravar = {
  locationId: number;
  contactId: number;
  transactionDate: string; // d/m/Y H:i — o formato que o store parseia explicitamente
  itens: ItemParaGravar[];
  descTipo: 'percentual' | 'fixo';
  descVal: string;
  acr: string;
  frete: string;
  pagamentos: { m: string; v: string }[];
  /** Teto de desconto da venda do usuário (`users.max_sales_discount_percent`); null = sem teto. */
  descontoMaximo?: number | null;
  /** Prazo do cliente (`pay_term_number`/`pay_term_type`); ausente = vai vazio, como antes. */
  prazo?: { numero: number | string | null; tipo: string | null };
  /** Configurações do business (UC-V386..V392). Ausente = regras de antes, sem config. */
  config?: ConfigVenda;
  /** Comissionado escolhido (UC-V395); null = nenhum. */
  comissionadoId?: number | null;
  /** Sinal mínimo do cliente, em % ('' = sem sinal) — o Create preenche com o do cliente. */
  sinal?: string;
  /** Tabela de preço da venda (UC-V397): vai como `price_group`; null = preço padrão. */
  tabelaId?: number | null;
  /**
   * "Salvar como orçamento" (UC-V401): grava com `status: 'quotation'`, como o Create, sem
   * pagamento e sem conferir estoque — o store não baixa estoque nem lança pagamento de orçamento.
   */
  orcamento?: boolean;
  /**
   * Crédito do cliente (saldo de Adiantamento) para conferir a forma "Adiantamento do cliente"
   * (UC-V3ADI-01). Ausente = 0: sem crédito, a forma não grava.
   */
  creditoCliente?: number;
  /**
   * Notas da gaveta "Observações e produção" (UC-V403), como o Create: a nota da venda vai em
   * `sale_note` e `additional_notes` (o store grava `sale_note` em `transactions.additional_notes`,
   * que sai no documento) e a nota interna em `staff_note`. Ausente = vazias, como antes.
   */
  notas?: { venda: string; interna: string };
  /** Parcelas do plano montado no fechamento. O store não grava plano: com alguma, recusa (UC-V381). */
  parcelas?: number;
  /** Beneficiários da comissão dividida. O store só grava um comissionado: com algum, recusa (UC-V381). */
  beneficiarios?: number;
  /** Transporte da gaveta "Entrega e frete" (UC-V409). Ausente = só o valor do frete, como antes. */
  transporte?: TransporteDaVenda;
};

/**
 * Desconto da venda acima do teto do usuário — a regra do `validateDiscount` do Create.tsx:
 * em % compara direto; em R$ compara com teto% do subtotal dos produtos. Teto nulo ou 0 = livre.
 * Devolve o texto do aviso, ou null quando está dentro.
 */
export function descontoAcimaDoTeto(v: Pick<VendaParaGravar, 'itens' | 'descTipo' | 'descVal' | 'descontoMaximo'>): string | null {
  const teto = v.descontoMaximo ?? null;
  if (teto === null || teto <= 0) return null;
  const valor = parseBR(v.descVal);
  const tetoBR = String(teto).replace('.', ',');
  if (v.descTipo === 'percentual') return valor > teto ? `Desconto acima do seu teto de ${tetoBR}%.` : null;
  const subtotal = v.itens.reduce((s, l) => s + linhaCreate(parseBR(l.qtd), parseBR(l.preco), parseBR(l.desc)), 0);
  return valor > (subtotal * teto) / 100 ? `Desconto acima do seu teto de ${tetoBR}% do subtotal.` : null;
}

/** Rótulo da tela → chave de `Util::payment_types`. Só o que é à vista sem integração. */
/** Forma de pagamento que usa o crédito do cliente (rótulo do protótipo `venda-v3.jsx`). */
export const METODO_CREDITO = 'Adiantamento do cliente';

export const METODO_DO_PAGAMENTO: Record<string, string> = {
  Dinheiro: 'cash',
  'Cartão de crédito': 'card',
  // UC-V3ADI-01: o crédito do cliente (saldo de Adiantamento, vale-troca) — o rótulo é o do protótipo.
  [METODO_CREDITO]: 'advance',
};

/** Total da linha como o Create.tsx: bruto − desconto da linha, nunca negativo. */
function linhaCreate(qtd: number, preco: number, descPct: number): number {
  return Math.max(qtd * preco - (qtd * preco * descPct) / 100, 0);
}

/** Total da venda pela fórmula do Create.tsx (`totalGeral`), arredondado a 2 casas. */
export function totalParaGravar(v: Pick<VendaParaGravar, 'itens' | 'descTipo' | 'descVal' | 'frete' | 'config'>): number {
  return totalEArredondamento(v).total;
}

/**
 * Total com as configurações aplicadas: desconto da venda zerado com `disable_discount` e
 * arredondamento por `amount_rounding_method` SÓ NO FIM, sobre o total de 2 casas (UC-V392).
 */
function totalEArredondamento(v: Pick<VendaParaGravar, 'itens' | 'descTipo' | 'descVal' | 'frete' | 'config'>): { total: number; diferenca: number } {
  const efetivo = v.config ? { ...v, ...descontoDaVendaEfetivo(v.config, v.descTipo, v.descVal) } : v;
  const base = totalSemArredondar(efetivo);
  return v.config ? arredondarTotal(base, v.config.arredondamento) : { total: base, diferenca: 0 };
}

function totalSemArredondar(v: Pick<VendaParaGravar, 'itens' | 'descTipo' | 'descVal' | 'frete'>): number {
  const subtotal = v.itens.reduce((s, l) => s + linhaCreate(parseBR(l.qtd), parseBR(l.preco), parseBR(l.desc)), 0);
  const desconto = v.descTipo === 'percentual' ? (subtotal * parseBR(v.descVal)) / 100 : parseBR(v.descVal);
  return submitSafe(Math.max(subtotal - desconto + parseBR(v.frete), 0));
}

export type ResultadoGravacao =
  | { ok: true; total: number; payload: Record<string, unknown> }
  | { ok: false; motivo: string };

export function montarPayloadVenda(v: VendaParaGravar): ResultadoGravacao {
  if (v.itens.length === 0) return { ok: false, motivo: 'A venda não tem item.' };
  const semId = v.itens.find((l) => !l.productId || !l.variationId);
  if (semId) return { ok: false, motivo: `${semId.nome} não veio do cadastro de produtos.` };
  const invalida = v.itens.find((l) => parseBR(l.qtd) <= 0 || parseBR(l.preco) < 0);
  if (invalida) return { ok: false, motivo: `${invalida.nome} está com quantidade ou preço inválido.` };
  if (v.itens.some((l) => parseBR(l.acr || '0') !== 0) || parseBR(v.acr) !== 0) {
    return { ok: false, motivo: 'Acréscimo ainda não é gravado — zere o acréscimo para salvar.' };
  }
  if ((v.parcelas ?? 0) > 0) {
    return { ok: false, motivo: 'O plano de parcelas ainda não é gravado — remova as parcelas para salvar.' };
  }
  if ((v.beneficiarios ?? 0) > 0) {
    return { ok: false, motivo: 'A comissão por beneficiário ainda não é gravada — remova os beneficiários para salvar.' };
  }
  // Com o desconto da venda desligado ele vale 0, e o teto não tem o que conferir.
  const acimaDoTeto = descontoAcimaDoTeto(v.config ? { ...v, ...descontoDaVendaEfetivo(v.config, v.descTipo, v.descVal) } : v);
  if (acimaDoTeto) return { ok: false, motivo: acimaDoTeto };
  if (v.config) {
    const motivo =
      bloqueioDaConfig(v.config, v.prazo ?? { numero: null, tipo: null }, v.comissionadoId ?? null) ??
      abaixoDoPrecoMinimo(v.config, v.itens) ??
      (v.orcamento ? null : estoqueInsuficiente(v.config, v.itens.map((l) => ({ ...l, estoque: l.estoque ?? null }))));
    if (motivo) return { ok: false, motivo };
  }
  const pagamentosDaVenda = v.orcamento ? [] : v.pagamentos;
  const metodoDesconhecido = pagamentosDaVenda.find((p) => !METODO_DO_PAGAMENTO[p.m]);
  if (metodoDesconhecido) {
    return { ok: false, motivo: `${metodoDesconhecido.m} ainda não é gravado — use Dinheiro ou Cartão.` };
  }

  // UC-V3ADI-01: a soma das linhas de crédito não passa do crédito do cliente (em centavos).
  // O servidor confere de novo ao gravar; aqui a venda nem sai, com o motivo na tela.
  const centavos = (n: number) => Math.round(n * 100);
  const creditoUsado = pagamentosDaVenda.filter((p) => p.m === METODO_CREDITO).reduce((s, p) => s + centavos(parseBR(p.v)), 0);
  if (creditoUsado > centavos(Math.max(v.creditoCliente ?? 0, 0))) {
    return { ok: false, motivo: 'O Adiantamento do cliente passa do crédito que ele tem.' };
  }

  const { total, diferenca } = totalEArredondamento(v);
  const frete = submitSafe(parseBR(v.frete));
  const pagamentos = pagamentosDaVenda.length
    ? pagamentosDaVenda.map((p) => ({
        amount: submitSafe(parseBR(p.v)),
        method: METODO_DO_PAGAMENTO[p.m],
        paid_on: '',
        account_id: null,
        note: '',
      }))
    : [{ amount: 0, method: 'cash', paid_on: '', account_id: null, note: '' }];

  const products = v.itens.map((l) => {
    // Sem arredondar: o total usa o valor cheio, e a linha gravada tem de ser a mesma conta
    // (3,333% arredondado a 3,33 na linha divergiria do final_total). Só o total arredonda.
    const descPct = parseBR(l.desc);
    const preco = parseBR(l.preco);
    return {
      product_id: l.productId,
      variation_id: l.variationId,
      name: l.nome,
      variation: null,
      sku: l.sku,
      quantity: parseBR(l.qtd),
      unit_price: preco,
      discount: descPct,
      discount_type: 'percentage',
      imei_number: '',
      unit_price_inc_tax: preco,
      item_tax: 0,
      tax_id: null,
      line_discount_type: 'percentage',
      line_discount_amount: descPct,
      enable_stock: l.enableStock ? 1 : 0,
      product_type: l.tipoProduto,
    };
  });

  const desconto = v.config ? descontoDaVendaEfetivo(v.config, v.descTipo, v.descVal) : v;
  const discountType = desconto.descTipo === 'percentual' ? 'percentage' : 'fixed';
  const discountAmount = submitSafe(parseBR(desconto.descVal));

  return {
    ok: true,
    total,
    payload: {
      location_id: v.locationId,
      contact_id: v.contactId,
      transaction_date: v.transactionDate,
      status: v.orcamento ? 'quotation' : 'final',
      invoice_no: '',
      pay_term_number: v.prazo?.numero ?? '',
      pay_term_type: v.prazo?.tipo || 'days',
      sinal_minimo_pct: v.sinal ? Number(v.sinal) : null,
      commission_agent: v.comissionadoId ?? null,
      // O Create manda o mesmo grupo nas duas chaves; o store grava em selling_price_group_id.
      price_group: v.tabelaId ?? null,
      default_price_group: v.tabelaId ?? null,
      tax_rate_id: null,
      vehicle_id: null,
      products,
      payment: pagamentos,
      discount_type: discountType,
      discount_amount: discountAmount,
      rp_redeemed: 0,
      rp_redeemed_amount: '0.00',
      sale_note: v.notas?.venda ?? '',
      additional_notes: v.notas?.venda ?? '',
      staff_note: v.notas?.interna ?? '',
      is_recurring: 0,
      customer_secondary_address: '',
      shipping_details: '',
      shipping_address: '',
      shipping_charges: frete,
      shipping_status: '',
      delivered_to: '',
      ...(v.transporte ? camposDoTransporte(v.transporte) : {}),
      is_direct_sale: 1,
      is_save_and_print: 0,
      final_total: total,
      // Marca a venda como da V3: o store põe ela no pipeline FSM (UC-V400). Sells/Create não manda.
      origem_tela: 'venda_v3',
      // Só com arredondamento: o store grava round_off_amount (TransactionUtil:131).
      ...(diferenca !== 0 ? { round_off_amount: diferenca } : {}),
    },
  };
}
