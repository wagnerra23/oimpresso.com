/**
 * US-SELL-080 — venda aberta com cliente e produto já escolhidos.
 *
 * `/sells/create?contact_id=&product_id=&variation_id=&qty=&origem=` (e o mesmo em
 * `/pos/create`). O servidor (`App\Services\Sells\VendaPreenchida`) resolve tudo no business
 * da sessão e entrega a prop `prefill`; id de outra empresa ou inexistente não chega aqui
 * (vira aviso genérico). É a porta do "Renovar pacote" do Fisio (US-FISIO-022).
 *
 * VALOR — a linha chega com o preço que o operador teria ao adicionar o produto à mão
 * (`filterProduct` + `precoDaBusca`, a mesma regra das peças da OS em `reparoVenda.ts`).
 * Este arquivo não calcula nada: só monta o estado inicial e o campo `origem` do envio.
 *
 * Sem `prefill` (null/undefined) tudo devolve o estado de sempre: carrinho vazio, sem origem.
 */

import type { LinhaDoPedido, PedidoDaVenda } from './pedidoAEntregar';

export interface ClientePreenchido {
  id: number;
  text: string;
  pay_term_number?: number | string | null;
  pay_term_type?: string | null;
  shipping_address?: string | null;
  selling_price_group_id?: number | null;
  /** Crédito do cliente (saldo de Adiantamento), para o abatimento automático (UC-SADI-02). */
  balance?: number | string | null;
}

export interface ItemPreenchido {
  product_id: number;
  variation_id: number | null;
  name: string;
  variation: string | null;
  sku: string;
  quantity: number;
  unit_price: number;
  discount: number;
  discount_type: 'fixed' | 'percentage';
  imei_number?: string;
  /** Só na venda aberta por um pedido a entregar (US-ESTOQUE-094). */
  do_pedido?: LinhaDoPedido;
}

export interface VendaPreenchidaProps {
  cliente: ClientePreenchido | null;
  itens: ItemPreenchido[];
  origem: string | null;
  /** Já vem escrito nas notas; a pessoa pode mudar. */
  nota?: string | null;
  avisos: string[];
  /** Venda aberta por um pedido a entregar: a loja e o pedido. */
  location_id?: number;
  pedido?: PedidoDaVenda;
}

/** Linhas iniciais do carrinho a partir do prefill (cópia, nunca a referência da prop). */
export function itensIniciais(prefill: VendaPreenchidaProps | null | undefined): ItemPreenchido[] {
  if (!prefill || !Array.isArray(prefill.itens)) return [];
  return prefill.itens.map((i) => ({
    product_id: i.product_id,
    variation_id: i.variation_id ?? null,
    name: i.name,
    variation: i.variation ?? null,
    sku: i.sku,
    quantity: Number(i.quantity) || 1,
    unit_price: Number(i.unit_price) || 0,
    discount: 0,
    discount_type: 'fixed' as const,
    imei_number: '',
    ...(i.do_pedido ? { do_pedido: i.do_pedido } : {}),
  }));
}

/** Campo `origem` do envio — só quando o servidor validou um. */
export function camposDeOrigem(prefill: VendaPreenchidaProps | null | undefined): { origem?: string } {
  return prefill?.origem ? { origem: prefill.origem } : {};
}

/** Venda aberta por link não recupera rascunho por cima (misturaria cliente/carrinho de origens diferentes). */
export function temPrefill(prefill: VendaPreenchidaProps | null | undefined): boolean {
  return !!prefill && (!!prefill.cliente || (prefill.itens?.length ?? 0) > 0 || !!prefill.origem);
}
