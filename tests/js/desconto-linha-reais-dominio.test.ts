/**
 * UC-V441 — desconto da linha em R$ por unidade na V3 (Sells/CreateV3.casos.md · US-SELL-081).
 *
 * @covers-us US-SELL-081
 *
 * REGRA MESTRE (valor): conta à mão, independente do código.
 *   Camisa 3 × 50,00 com 5,00 por unidade (em reais) = 3 × 45,00 = 135,00
 *   Calça  2 × 80,00 com 10%                 = 160,00 − 16,00 = 144,00
 *   subtotal 279,00 − desconto da venda de 9,00 = 270,00
 * O Pest (`SellsEditV3RascunhoCondicionalTest`) grava esse mesmo pedido e confere o banco: o
 * `unit_price` da linha em R$ é 45,00 (o TransactionUtil subtrai o valor de cada unidade).
 */

import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

import { precoComDescontoDaLinha, unitarioLiquido } from '@/Pages/Sells/_components/v3/calculo-item';
import { linhaParaSomar } from '@/Pages/Sells/_components/v3/config-business-dominio';
import {
  montarPayloadEdicaoVenda,
  montarPayloadVenda,
  totalParaGravar,
  type ItemParaGravar,
  type VendaParaGravar,
} from '@/Pages/Sells/_components/v3/gravacao-dominio';

const fixture = JSON.parse(readFileSync('tests/fixtures/sells-v3/venda-simples.json', 'utf8')) as {
  entrada: VendaParaGravar;
};

const camisa: ItemParaGravar = {
  ...fixture.entrada.itens[0], nome: 'Camisa', qtd: '3', preco: '50,00', desc: '5,00', descTipo: 'fixo',
};
const calca: ItemParaGravar = { ...fixture.entrada.itens[1], nome: 'Calça', qtd: '2', preco: '80,00', desc: '10' };
const venda: VendaParaGravar = {
  ...fixture.entrada, itens: [camisa, calca], descTipo: 'fixo', descVal: '9,00', frete: '0,00', pagamentos: [],
};

describe('UC-V441 · a conta do desconto em R$ por unidade', () => {
  it('UC-V441 · o preço da unidade cai o valor em R$, e o % segue como antes', () => {
    expect(precoComDescontoDaLinha(50, 5, 'fixo')).toBe(45);
    expect(precoComDescontoDaLinha(80, 10, 'percentual')).toBe(72);
    expect(precoComDescontoDaLinha(80, 10)).toBe(72);
    expect(unitarioLiquido(50, 5, 0, 'fixo')).toBe(45);
    expect(unitarioLiquido(19.9, 10, 0)).toBe(17.91);
  });

  it('UC-V441 · o total da venda bate com a conta à mão (270,00)', () => {
    expect(totalParaGravar(venda)).toBe(270);
    // Controle: a mesma camisa em % (5%) daria 142,50 na linha — o tipo muda o número.
    expect(totalParaGravar({ ...venda, itens: [{ ...camisa, descTipo: 'percentual', desc: '5' }, calca] })).toBe(277.5);
  });
});

describe('UC-V441 · o payload leva o tipo que o servidor entende', () => {
  it('UC-V441 · linha em R$ vai como fixed com o valor por unidade; a linha em % não muda', () => {
    const r = montarPayloadVenda(venda);
    expect(r.ok).toBe(true);
    if (!r.ok) return;
    expect(r.total).toBe(270);
    expect(r.payload.final_total).toBe(270);
    const [p0, p1] = r.payload.products as Record<string, unknown>[];
    expect(p0).toMatchObject({ line_discount_type: 'fixed', line_discount_amount: 5, discount_type: 'fixed', discount: 5, unit_price: 50 });
    expect(p1).toMatchObject({ line_discount_type: 'percentage', line_discount_amount: 10, discount_type: 'percentage', discount: 10 });
  });

  it('UC-V441 · reaberta, a linha em R$ vai em texto pt-BR com o id da linha', () => {
    const r = montarPayloadEdicaoVenda(
      { ...venda, itens: [{ ...camisa, sellLineId: 61 }, { ...calca, sellLineId: 62 }] },
      { saleId: 40, base: { status: 'draft', invoice_no: 'R-1' }, converter: true },
    );
    expect(r.ok).toBe(true);
    if (!r.ok) return;
    const [p0] = r.payload.products as Record<string, unknown>[];
    expect(p0).toMatchObject({ transaction_sell_lines_id: 61, line_discount_type: 'fixed', line_discount_amount: '5,0000' });
    expect(r.payload.final_total).toBe(270);
  });

  it('UC-V441 · desconto maior que o preço (R$) ou que 100% recusa com o nome do item', () => {
    const alto = montarPayloadVenda({ ...venda, itens: [{ ...camisa, desc: '50,01' }, calca] });
    expect(alto.ok).toBe(false);
    if (!alto.ok) expect(alto.motivo).toContain('Camisa');
    expect(montarPayloadVenda({ ...venda, itens: [camisa, { ...calca, desc: '101' }] }).ok).toBe(false);
    // No limite: 50,00 de desconto numa camisa de 50,00 é brinde, não erro.
    expect(montarPayloadVenda({ ...venda, descVal: '0,00', itens: [{ ...camisa, desc: '50,00' }, calca] }).ok).toBe(true);
  });
});

describe('UC-V441 · somar na linha respeita o tipo do desconto', () => {
  it('UC-V441 · o mesmo número em R$ e em % não é a mesma linha', () => {
    const linhas = [{ variationId: 7, medidas: null, qtd: '1', preco: '50,00', desc: '5', descTipo: 'fixo' as const, acr: '0' }];
    expect(linhaParaSomar(linhas, { variationId: 7, medidas: null, qtd: '1', preco: '50,00', desc: '5', acr: '0' }, true)).toBe(-1);
    expect(linhaParaSomar(linhas, { ...linhas[0] }, true)).toBe(0);
  });
});
