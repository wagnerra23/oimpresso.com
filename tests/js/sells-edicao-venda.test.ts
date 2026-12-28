import { describe, expect, it } from 'vitest';
import {
  linhaDoBanco,
  linhaParaEnvio,
  numeroParaEnvio,
  precoComDesconto,
  quantidadeDaPeca,
  subtotalLinha,
} from '../../resources/js/Pages/Sells/_components/edicaoVenda';

// UC-SEDIT-09 (Sells/Edit.casos.md) — regras de valor da edição React. O lado do servidor
// (total por diferença, salvar sem mexer não muda nada) é tests/Feature/Sells/SellsEditContratoTest.php.
describe('UC-SEDIT-09 · edicaoVenda', () => {
  it('número vai em pt-BR com 4 casas — 1.125 nunca vira "1.125" (que o num_uf leria como milhar)', () => {
    expect(numeroParaEnvio(1.125)).toBe('1,1250');
    expect(numeroParaEnvio(1250)).toBe('1250,0000');
    expect(numeroParaEnvio(Number.NaN)).toBe('0,0000');
  });

  it('desconto fixo é POR UNIDADE; % sobre o preço; nunca negativo', () => {
    expect(precoComDesconto(100, 10, 'fixed')).toBe(90);
    expect(precoComDesconto(100, 10, 'percentage')).toBe(90);
    expect(precoComDesconto(5, 10, 'fixed')).toBe(0);
  });

  it('pré-fill usa o preço ANTES do desconto, não o já descontado (antes reaplicava o desconto)', () => {
    const l = linhaDoBanco({
      transaction_sell_lines_id: 7, product_id: 1, variation_id: 2, quantity_ordered: '2.0000',
      unit_price_before_discount: '100.0000', sell_price_inc_tax: '90.0000',
      line_discount_amount: '10.0000', line_discount_type: 'fixed', item_tax: '0.0000',
    });
    expect(l.unit_price).toBe(100);
    expect(l.discount).toBe(10);
    expect(subtotalLinha(l)).toBe(180); // 2 × (100 − 10)
  });

  it('linha NÃO mexida volta com os valores gravados — mesmo os inconsistentes da tela de criação', () => {
    // Venda da criação React: inc gravado SEM o desconto da linha.
    const l = linhaDoBanco({
      product_id: 1, variation_id: 2, quantity_ordered: '1', unit_price_before_discount: '100',
      sell_price_inc_tax: '100', line_discount_amount: '10', line_discount_type: 'percentage', item_tax: '0',
    });
    expect(linhaParaEnvio(l)).toMatchObject({ unit_price: '100,0000', unit_price_inc_tax: '100,0000', line_discount_amount: '10,0000' });
  });

  it('mudar só a quantidade mantém o preço unitário gravado', () => {
    const l = { ...linhaDoBanco({ product_id: 1, quantity_ordered: '1', unit_price_before_discount: '50', sell_price_inc_tax: '50', item_tax: '0' }), quantity: 3 };
    expect(linhaParaEnvio(l)).toMatchObject({ quantity: '3,0000', unit_price_inc_tax: '50,0000' });
  });

  it('mudar preço ou desconto recalcula na regra do servidor', () => {
    const base = linhaDoBanco({ product_id: 1, quantity_ordered: '2', unit_price_before_discount: '100', sell_price_inc_tax: '100', line_discount_amount: '0', line_discount_type: 'fixed', item_tax: '0' });
    expect(linhaParaEnvio({ ...base, discount: 15 })).toMatchObject({ unit_price_inc_tax: '85,0000', line_discount_amount: '15,0000' });
    expect(linhaParaEnvio({ ...base, unit_price: 80 })).toMatchObject({ unit_price_inc_tax: '80,0000' });
  });

  it('imposto da linha mantém a proporção quando o preço muda', () => {
    const l = linhaDoBanco({ product_id: 1, quantity_ordered: '1', unit_price_before_discount: '100', sell_price_inc_tax: '110', item_tax: '10', tax_id: 3 });
    expect(linhaParaEnvio({ ...l, unit_price: 200 })).toMatchObject({ item_tax: '20,0000', unit_price_inc_tax: '220,0000', tax_id: 3 });
  });
});

// UC-SEDIT-19 (Sells/Edit.casos.md) — item vendido em unidade secundária (caixa de 12). O edit manda
// quantidade e preços já na caixa; a tela devolve a unidade e o multiplicador para o servidor
// gravar na unidade base. O lado do servidor é tests/Feature/Sells/SellsEditContratoTest.php.
describe('UC-SEDIT-19 · item em unidade secundária', () => {
  // 24 unidades a 5,00 com 0,50 de desconto fixo por unidade, gravadas como 2 caixas de 12.
  const caixa = {
    transaction_sell_lines_id: 9, product_id: 1, variation_id: 2, quantity_ordered: 2,
    unit_price_before_discount: 60, sell_price_inc_tax: 54, line_discount_amount: '0.5000',
    line_discount_type: 'fixed' as const, item_tax: 0, sub_unit_id: 7, unit_id: 3, sub_unit_multiplier: '12.0000',
    unit_details: { '3': { name: 'Unidade' }, '7': { name: 'Caixa' } },
  };

  it('a linha guarda a unidade e o desconto fixo vai para a caixa (0,50/un × 12 = 6,00)', () => {
    const l = linhaDoBanco(caixa);
    expect(l.unidade).toEqual({ sub_unit_id: 7, product_unit_id: 3, multiplicador: 12, nome: 'Caixa' });
    expect(l.discount).toBe(6);
    expect(subtotalLinha(l)).toBe(108); // 2 × (60 − 6) = 24 × (5 − 0,5)
  });

  it('salvar sem mexer devolve a unidade, o multiplicador (número) e os valores gravados', () => {
    const e = linhaParaEnvio(linhaDoBanco(caixa));
    expect(e).toMatchObject({
      sub_unit_id: 7, product_unit_id: 3, base_unit_multiplier: 12,
      quantity: '2,0000', unit_price: '60,0000', unit_price_inc_tax: '54,0000', line_discount_amount: '6,0000',
    });
  });

  it('linha na unidade do produto não manda unidade', () => {
    const e = linhaParaEnvio(linhaDoBanco({ ...caixa, sub_unit_id: 3, sub_unit_multiplier: null }));
    expect(e).not.toHaveProperty('sub_unit_id');
    expect(e).not.toHaveProperty('base_unit_multiplier');
    expect(linhaDoBanco({ ...caixa, sub_unit_id: null }).discount).toBe(0.5);
  });
});

// UC-SEDIT-20 (Sells/Edit.casos.md) — kit (combo) e adicional. As linhas filhas não aparecem na tela,
// mas têm de ir de volta ao salvar: sem elas o servidor apaga as peças (devolvendo-as ao estoque) e os
// adicionais. O lado do servidor é tests/Feature/Sells/SellsEditContratoTest.php.
describe('UC-SEDIT-20 · kit e adicional', () => {
  // 2 kits a 30,00; cada kit leva 3 peças (6 gravadas).
  const kit = {
    transaction_sell_lines_id: 20, product_id: 5, variation_id: 6, quantity_ordered: '2.0000',
    unit_price_before_discount: 30, sell_price_inc_tax: 30, line_discount_amount: 0, line_discount_type: 'fixed' as const,
    item_tax: 0, product_type: 'combo',
    combo_products: [{ id: 21, product_id: 7, variation_id: 8, quantity: '6.0000', unit_price_inc_tax: '10.0000' }],
  };

  it('salvar sem mexer devolve as peças com a quantidade gravada', () => {
    const e = linhaParaEnvio(linhaDoBanco(kit));
    expect(e).toMatchObject({ product_type: 'combo', combo: [{ transaction_sell_lines_id: 21, product_id: 7, variation_id: 8, quantity: 6 }] });
  });

  it('mudar para 3 kits leva as peças para 9 (3 por kit)', () => {
    const l = { ...linhaDoBanco(kit), quantity: 3 };
    expect(linhaParaEnvio(l)).toMatchObject({ combo: [{ quantity: 9 }] });
    expect(quantidadeDaPeca({ sell_line_id: 1, product_id: 1, variation_id: 1, quantidade: 1, kits: 3 }, 2)).toBe(0.6667);
  });

  it('item que não é kit não manda peças', () => {
    expect(linhaParaEnvio(linhaDoBanco({ ...kit, product_type: 'single' }))).not.toHaveProperty('combo');
  });

  it('adicional volta com a linha, a quantidade e o preço gravados', () => {
    const l = linhaDoBanco({
      ...kit, product_type: 'single', combo_products: null,
      modifiers: [{ id: 31, product_id: 9, variation_id: 10, quantity: '2.0000', unit_price_inc_tax: '3.0000' }],
    });
    expect(linhaParaEnvio(l)).toMatchObject({
      modifier: [10], modifier_sell_line_id: [31], modifier_quantity: [2], modifier_price: ['3,0000'], modifier_set_id: [9],
    });
  });
});

// UC-SEDIT-42 (Sells/Edit.casos.md) · @covers-us US-ESTOQUE-018 — o número de série mora na observação do item. O lado do servidor é
// tests/Feature/Sells/NumeroDeSerieNaVendaTest.php.
describe('UC-SEDIT-42 · número de série do item', () => {
  const gravada = { transaction_sell_lines_id: 7, product_id: 1, variation_id: 2, quantity_ordered: '2', unit_price_before_discount: '10', sell_price_inc_tax: '10', sell_line_note: 'A1\nA2' };

  it('o que está gravado volta no campo, e sem mexer a observação não vai no envio', () => {
    const l = linhaDoBanco(gravada);
    expect(l.imei_number).toBe('A1\nA2');
    expect(linhaParaEnvio(l)).not.toHaveProperty('sell_line_note');
    // Com anexo o navegador troca a quebra de linha: o que a pessoa não mudou não vai.
    expect(linhaParaEnvio(l)).not.toHaveProperty('imei_number');
  });

  it('trocar ou apagar manda a observação inteira; item novo manda só o número', () => {
    const l = linhaDoBanco(gravada);
    expect(linhaParaEnvio({ ...l, imei_number: 'A3' })).toMatchObject({ sell_line_note: 'A3' });
    expect(linhaParaEnvio({ ...l, imei_number: '' })).toMatchObject({ sell_line_note: '' });
    const { nota_gravada: _, ...nova } = linhaDoBanco({ product_id: 1 });
    expect(linhaParaEnvio({ ...nova, sell_line_id: null, imei_number: 'B1' })).toMatchObject({ imei_number: 'B1' });
    expect(linhaParaEnvio({ ...nova, sell_line_id: null, imei_number: 'B1' })).not.toHaveProperty('sell_line_note');
  });
});
