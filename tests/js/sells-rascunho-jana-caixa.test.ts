import { describe, expect, it } from 'vitest';
import { linhaDoBanco, linhaParaEnvio, subtotalLinha } from '../../resources/js/Pages/Sells/_components/edicaoVenda';
import { aplicarItens, type RascunhoJanaVenda } from '../../resources/js/Pages/Sells/_components/rascunhoJanaVenda';

// UC-JUNICA-36 (Jana/TelaUnica.casos.md) — a Jana fala na unidade da linha (caixas), e a tela aplica o rascunho
// nessa unidade: o Salvar manda caixas com a unidade e o multiplicador (UC-SEDIT-19), e o servidor grava na base.
// O lado do servidor é tests/Feature/Sells/SellsItemDaJanaContratoTest.php (mesmas contas).
describe('UC-JUNICA-36 · rascunho da Jana em item vendido em caixa', () => {
  // 24 unidades a 5,00 com 0,50 fixo por unidade, gravadas como 2 caixas de 12 (108,00).
  const caixa = linhaDoBanco({
    transaction_sell_lines_id: 9, product_id: 1, variation_id: 2, quantity_ordered: 2,
    unit_price_before_discount: 60, sell_price_inc_tax: 54, line_discount_amount: '0.5000',
    line_discount_type: 'fixed' as const, item_tax: 0, sub_unit_id: 7, unit_id: 3, sub_unit_multiplier: '12.0000',
    unit_details: { '3': { name: 'Unidade' }, '7': { name: 'Caixa' } },
  });
  const rascunho = (r: Partial<RascunhoJanaVenda>): RascunhoJanaVenda => ({ id: 1, itens: [], precos: [], total: { de: '108.00', para: '0' }, vencido: false, erro: null, ...r });

  it('3 caixas: o Salvar manda 3 caixas de 12 e a linha soma 162,00 (36 × 4,50)', () => {
    const [l] = aplicarItens([caixa], rascunho({ itens: [{ linha: 9, rotulo: '', de: '2', para: '3' }] }), 'para');
    expect(subtotalLinha(l)).toBe(162);
    expect(linhaParaEnvio(l)).toMatchObject({ quantity: '3,0000', sub_unit_id: 7, product_unit_id: 3, base_unit_multiplier: 12 });
  });

  it('caixa a 72,00: a linha soma 132,00 (24 × 5,50) e o lado de antes volta aos valores gravados', () => {
    const r = rascunho({ precos: [{ linha: 9, rotulo: '', de: '60.00', para: '72.00', de_rotulo: '', para_rotulo: '' }] });
    const [l] = aplicarItens([caixa], r, 'para');
    const [antes] = aplicarItens([caixa], r, 'de');
    expect(subtotalLinha(l)).toBe(132);
    expect(linhaParaEnvio(l)).toMatchObject({ unit_price: '72,0000', unit_price_inc_tax: '66,0000', line_discount_amount: '6,0000' });
    expect(linhaParaEnvio(antes)).toEqual(linhaParaEnvio(caixa));
  });
});
