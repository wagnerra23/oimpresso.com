// @covers-us US-SELL-080
import { describe, expect, it } from 'vitest';
import {
  camposDeOrigem,
  itensIniciais,
  temPrefill,
  type VendaPreenchidaProps,
} from '../../resources/js/Pages/Sells/_components/vendaPreenchida';

// US-SELL-080 (Sells/Create.casos.md, UC-SPRE-*) — lado da tela. O lado do servidor (Tier 0,
// preço, origem gravada) é tests/Feature/Sells/VendaPreenchidaContratoTest.php.
const prefill: VendaPreenchidaProps = {
  cliente: { id: 7, text: 'Paciente', selling_price_group_id: null },
  itens: [
    {
      product_id: 3,
      variation_id: 9,
      name: 'Pacote 10 sessões',
      variation: null,
      sku: 'PCT10',
      quantity: 2,
      unit_price: 450,
      discount: 0,
      discount_type: 'fixed',
    },
  ],
  origem: 'fisio_pacote:12',
  avisos: [],
};

describe('UC-SPRE-01 · sem prefill a tela é a de sempre', () => {
  it('carrinho vazio, sem origem, rascunho liberado', () => {
    expect(itensIniciais(null)).toEqual([]);
    expect(itensIniciais(undefined)).toEqual([]);
    expect(camposDeOrigem(null)).toEqual({});
    expect(temPrefill(null)).toBe(false);
    expect(temPrefill({ cliente: null, itens: [], origem: null, avisos: ['x'] })).toBe(false);
  });
});

describe('UC-SPRE-02 · produto do link entra no carrinho como veio do servidor', () => {
  it('mesma quantidade e mesmo preço, sem desconto', () => {
    expect(itensIniciais(prefill)).toEqual([
      {
        product_id: 3,
        variation_id: 9,
        name: 'Pacote 10 sessões',
        variation: null,
        sku: 'PCT10',
        quantity: 2,
        unit_price: 450,
        discount: 0,
        discount_type: 'fixed',
        imei_number: '',
      },
    ]);
  });

  it('não devolve a referência da prop (o carrinho é editável)', () => {
    expect(itensIniciais(prefill)[0]).not.toBe(prefill.itens[0]);
  });

  it('venda aberta por link não recupera rascunho por cima', () => {
    expect(temPrefill(prefill)).toBe(true);
  });
});

describe('UC-SPRE-06 · origem vai no envio só quando o servidor validou', () => {
  it('envia origem', () => {
    expect(camposDeOrigem(prefill)).toEqual({ origem: 'fisio_pacote:12' });
    expect(camposDeOrigem({ ...prefill, origem: null })).toEqual({});
  });
});
