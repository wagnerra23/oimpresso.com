// US-ESTOQUE-094 — Nova venda aberta com um pedido de venda a entregar (`/sells/create?pedido=`).
//
// O servidor (App\Services\Suprimentos\PedidoAEntregar) manda os itens com o preço final do pedido. Aqui se decide só o que vai
// no envio: enquanto a pessoa não muda o preço, a venda grava as mesmas partes do pedido (cheio, desconto e imposto do item).
// Passar do que falta é recusado no servidor.
import { useEffect, useRef } from 'react';

export interface LinhaDoPedido {
  so_line_id: number;
  falta: number;
  /** Preço final por unidade: com o desconto e o imposto do item. */
  preco: number;
  cheio: number;
  /** Por unidade quando em reais. */
  desconto: number;
  desconto_tipo: string | null;
  imposto: number;
  tax_id: number | null;
}

export interface PedidoDaVenda {
  id: number;
  numero: string;
  comissao: number | null;
  desconto_tipo: 'fixed' | 'percentage';
  /** Em %, ou o que ainda falta dar em reais. */
  desconto: number;
  valor_que_falta: number;
  imposto: { id: number; nome: string; pct: number } | null;
}

interface Linha { quantity: number; unit_price: number; discount: number; do_pedido?: LinhaDoPedido }

const centavos = (n: number) => Math.round((n + Number.EPSILON) * 100) / 100;

/** O que a linha do pedido muda no envio. Preço ou desconto digitado: vale o digitado, e a linha segue ligada ao pedido. */
export function camposDaLinhaDoPedido(p: Linha): Record<string, unknown> {
  const o = p.do_pedido;
  if (!o) return {};
  const ligada = { do_pedido: undefined, so_line_id: o.so_line_id };
  if (Math.abs(p.unit_price - o.preco) >= 0.005 || Number(p.discount) !== 0) return ligada;
  return {
    ...ligada, discount: undefined, discount_type: undefined, unit_price: o.cheio, unit_price_inc_tax: o.preco, item_tax: o.imposto, tax_id: o.tax_id,
    line_discount_type: o.desconto_tipo ?? 'fixed', line_discount_amount: o.desconto,
  };
}

/** O pedido vai junto enquanto houver item dele na venda. */
export function camposDoPedido(pedido: PedidoDaVenda | null, linhas: Linha[]): { sales_order_ids?: number[] } {
  return pedido && linhas.some((l) => l.do_pedido) ? { sales_order_ids: [pedido.id] } : {};
}

/** Desconto em reais desta parte: na proporção do que falta entregar; na última, o que sobrou, para fechar no centavo. */
export function descontoDestaParte(pedido: PedidoDaVenda, linhas: Linha[]): number {
  const vai = linhas.reduce((n, l) => (l.do_pedido ? n + Math.min(l.quantity, l.do_pedido.falta) * l.do_pedido.preco : n), 0);
  if (vai <= 0 || pedido.valor_que_falta <= 0) return 0;
  return centavos(pedido.desconto * Math.min(1, vai / pedido.valor_que_falta));
}

/** Com que desconto a venda abre. */
export function descontoDoPedidoAoAbrir(pedido: PedidoDaVenda | null, linhas: Linha[]): { discount_type: 'fixed' | 'percentage'; discount_amount: number } {
  if (!pedido || pedido.desconto <= 0) return { discount_type: 'percentage', discount_amount: 0 };
  return pedido.desconto_tipo === 'percentage'
    ? { discount_type: 'percentage', discount_amount: pedido.desconto }
    : { discount_type: 'fixed', discount_amount: descontoDestaParte(pedido, linhas) };
}

/** Mudou a quantidade: o desconto em reais acompanha, a não ser que a pessoa tenha digitado outro. */
export function useDescontoDoPedido(pedido: PedidoDaVenda | null, linhas: Linha[], tipo: string, valor: number, mudar: (v: number) => void) {
  const nosso = useRef(valor);
  const novo = pedido && pedido.desconto_tipo === 'fixed' && pedido.desconto > 0 ? descontoDestaParte(pedido, linhas) : null;
  useEffect(() => {
    if (novo === null || tipo !== 'fixed' || valor !== nosso.current || novo === valor) return;
    nosso.current = novo;
    mudar(novo);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- só a quantidade dispara
  }, [novo]);
}

/** Imposto do pedido sobre o que está nesta venda, já com o desconto; a mesma conta de ProductUtil::calculateInvoiceTotal. */
export function impostoDoPedido(pedido: PedidoDaVenda | null, linhas: Linha[], escolhido: number | null, base: number): number {
  if (!pedido?.imposto || escolhido !== pedido.imposto.id || !linhas.some((l) => l.do_pedido)) return 0;
  return centavos((Math.max(base, 0) * pedido.imposto.pct) / 100);
}
