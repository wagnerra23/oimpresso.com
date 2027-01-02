// UC-VALC-09: número com três casas num envio com anexo não pode virar milhar.
import { expect, it } from 'vitest';
import { numerosDoFormulario } from '@/Lib/numero-em-formulario';

it('UC-VALC-09 · três casas ganham mais uma; o resto vai como está', () => {
  const anexo = new File(['x'], 'pedido.pdf');
  expect(numerosDoFormulario({ discount_amount: 5.093, final_total: 203.01, products: [{ quantity: 1.125, unit_price: 50, discount: -0.125 }], sell_document: anexo, sale_note: '1.125', tax_id: null })).toEqual({
    discount_amount: '5.0930', final_total: 203.01, products: [{ quantity: '1.1250', unit_price: 50, discount: '-0.1250' }], sell_document: anexo, sale_note: '1.125', tax_id: null,
  });
});
