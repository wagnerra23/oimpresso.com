// @covers-us US-ESTOQUE-006
// numerosDaCompra: US-ESTOQUE-006 · UC-PURCRE-23 (resources/js/Pages/Purchase/Create.casos.md).
//
// Contrato (memory/requisitos/Estoque/SPEC.md): o que a tela mostra é o que o banco grava. O formulário
// vai como texto e o servidor lê "ponto + 3 dígitos" como milhar.

import { describe, it, expect } from 'vitest';

import { linhaDaCompraParaServidor, valoresDaCompraParaServidor } from '@/Pages/Purchase/_components/numerosDaCompra';

/** A leitura do servidor (`Util::num_uf`), repetida aqui para a prova fechar dos dois lados. */
function lidoPeloServidor(texto: string | number): number {
  const s = String(texto);
  if (s.includes(',')) return Number(s.replace(/\./g, '').replace(',', '.'));
  const partes = s.split('.');
  return partes.length === 2 && partes[1].length !== 3 ? Number(s) : Number(partes.join(''));
}

const linha = {
  product_name: 'Lona 440g',
  variation_id: 9,
  quantity: 2.125,
  pp_without_discount: 22.5,
  discount_percent: 5,
  purchase_price: 22.5 * 0.95,
  purchase_price_inc_tax: 22.5 * 0.95,
  item_tax: 0,
};

describe('linhaDaCompraParaServidor', () => {
  it('UC-PURCRE-23 · UC-PUREDT-10 · quantidade e custo com 3 casas chegam ao servidor iguais à tela', () => {
    // Controle: o texto cru do número é lido mil vezes maior.
    expect(lidoPeloServidor(String(linha.quantity))).toBe(2125);

    const l = linhaDaCompraParaServidor(linha);
    expect(l.quantity).toBe('2,125');
    expect(lidoPeloServidor(l.quantity)).toBe(2.125);
    expect(lidoPeloServidor(l.purchase_price)).toBe(21.375);
    expect(lidoPeloServidor(l.purchase_price_inc_tax)).toBe(21.375);
    expect(lidoPeloServidor(l.pp_without_discount)).toBe(22.5);
    expect(lidoPeloServidor(l.discount_percent)).toBe(5);
  });

  it('UC-PURCRE-23 · o resto da linha passa sem mudança e campo vazio vira zero', () => {
    const l = linhaDaCompraParaServidor({ ...linha, item_tax: Number.NaN });
    expect(l.product_name).toBe('Lona 440g');
    expect(l.variation_id).toBe(9);
    expect(l.item_tax).toBe('0');
  });
});

describe('valoresDaCompraParaServidor', () => {
  it('UC-PURCRE-23 · desconto, imposto, frete e total com 3 casas chegam iguais à tela', () => {
    const v = valoresDaCompraParaServidor(
      { discount_amount: 1.125, tax_amount: 0, shipping_charges: 10.5 },
      { subtotal: 45.421, final: 54.796 }
    );
    expect(lidoPeloServidor(v.discount_amount)).toBe(1.125);
    expect(lidoPeloServidor(v.shipping_charges)).toBe(10.5);
    expect(lidoPeloServidor(v.total_before_tax)).toBe(45.421);
    expect(lidoPeloServidor(v.final_total)).toBe(54.796);
  });
});
