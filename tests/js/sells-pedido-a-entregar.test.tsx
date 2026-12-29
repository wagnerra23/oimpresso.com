// Nova venda aberta com um pedido a entregar (US-ESTOQUE-094). O servidor é tests/Feature/Estoque/PedidosAEntregarTest.php.
// Cobre UC-SUPRI-261.
// @covers-us US-ESTOQUE-094
import { act, renderHook } from '@testing-library/react';
import { useState } from 'react';
import { expect, it } from 'vitest';

import { camposDaLinhaDoPedido, camposDoPedido, descontoDestaParte, descontoDoPedidoAoAbrir, impostoDoPedido, useDescontoDoPedido, type PedidoDaVenda } from '@/Pages/Sells/_components/pedidoAEntregar';
import { itensIniciais } from '@/Pages/Sells/_components/vendaPreenchida';
import { marcarPrecoDaTabela, precoVeioDaTabela } from '@/Pages/Sells/_components/tabelaPorLoja';

const pedido: PedidoDaVenda = { id: 5, numero: 'PV-5', comissao: null, desconto_tipo: 'fixed', desconto: 100, valor_que_falta: 1900, imposto: { id: 3, nome: 'Taxa', pct: 10 } };
const linha = (quantity: number) => ({
  product_id: 1, variation_id: 2, name: 'Peça', variation: null, sku: 'P', quantity, unit_price: 19, discount: 0, discount_type: 'fixed' as const,
  do_pedido: { so_line_id: 9, falta: 100, preco: 19, cheio: 20, desconto: 1, desconto_tipo: 'fixed', imposto: 0, tax_id: null },
});

it('UC-SUPRI-261 · sem mexer no preço, vão as partes do pedido; preço digitado vale, e a linha segue ligada', () => {
  expect(camposDaLinhaDoPedido(linha(60))).toEqual({ do_pedido: undefined, so_line_id: 9, discount: undefined, discount_type: undefined, unit_price: 20, unit_price_inc_tax: 19, item_tax: 0, tax_id: null, line_discount_type: 'fixed', line_discount_amount: 1 });
  expect(camposDaLinhaDoPedido({ ...linha(60), unit_price: 18 })).toEqual({ do_pedido: undefined, so_line_id: 9 });
  expect(camposDaLinhaDoPedido({ quantity: 1, unit_price: 5, discount: 0 })).toEqual({});
  expect(camposDoPedido(pedido, [linha(1)])).toEqual({ sales_order_ids: [5] });
  expect(camposDoPedido(pedido, [])).toEqual({});
  expect(camposDoPedido(null, [linha(1)])).toEqual({});
});

it('UC-SUPRI-261 · o desconto em reais é repartido e fecha no centavo; o imposto sai do que vai agora', () => {
  expect(descontoDoPedidoAoAbrir(pedido, [linha(60)])).toEqual({ discount_type: 'fixed', discount_amount: 60 });
  expect(descontoDoPedidoAoAbrir(null, [])).toEqual({ discount_type: 'percentage', discount_amount: 0 });
  expect(descontoDoPedidoAoAbrir({ ...pedido, desconto_tipo: 'percentage', desconto: 5 }, [linha(60)])).toEqual({ discount_type: 'percentage', discount_amount: 5 });
  // 10,00 em três entregas iguais de 1 peça: a última leva o que sobrou.
  let [resta, soma] = [10, 0];
  for (const falta of [3, 2, 1]) {
    const d = descontoDestaParte({ ...pedido, desconto: resta, valor_que_falta: falta * 19 }, [linha(1)]);
    soma += d;
    resta = Math.round((resta - d) * 100) / 100;
  }
  expect(Math.round(soma * 100)).toBe(1000);
  expect(impostoDoPedido(pedido, [linha(60)], 3, 1080)).toBe(108);
  expect(impostoDoPedido(pedido, [linha(60)], null, 1080)).toBe(0);
  expect(impostoDoPedido(pedido, [], 3, 1080)).toBe(0);
});

it('UC-SUPRI-261 · mudou a quantidade, o desconto acompanha; o que a pessoa digitou fica', () => {
  const { result } = renderHook(() => {
    const [qtd, setQtd] = useState(60);
    const [valor, setValor] = useState(60);
    useDescontoDoPedido(pedido, [linha(qtd)], 'fixed', valor, setValor);
    return { valor, setQtd, setValor };
  });
  act(() => result.current.setQtd(30));
  expect(result.current.valor).toBe(30);
  act(() => result.current.setValor(12));
  act(() => result.current.setQtd(40));
  expect(result.current.valor).toBe(12);
});

it('UC-SUPRI-261 · trocar loja ou cliente não refaz o preço combinado no pedido', () => {
  const itens = marcarPrecoDaTabela(itensIniciais({ cliente: null, itens: [linha(60)], origem: null, avisos: [] }));
  expect(itens[0]!.do_pedido?.so_line_id).toBe(9);
  expect(precoVeioDaTabela(itens[0]!)).toBe(false);
});
