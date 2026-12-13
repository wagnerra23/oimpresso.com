/**
 * UC-V417 / UC-V419 / UC-V420 — medidas e produção da linha na gravação da V3, e o orçamento reaberto
 * gravado pelo update (Sells/CreateV3.casos.md · US-SELL-081).
 *
 * @covers-us US-SELL-081
 *
 * O Pest (`SellsEditV3MedidasContratoTest`) posta estes formatos em /pos e /pos/{id} e confere o banco;
 * aqui fica a prova de que a tela monta o formato: `producao_linhas` alinhado com `products`, a venda
 * comum sem a chave (o payload do UC-V380 não muda) e a edição com a base preservada.
 */

import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

import {
  montarPayloadEdicaoVenda,
  montarPayloadVenda,
  producaoDaTela,
  type ItemParaGravar,
  type VendaParaGravar,
} from '@/Pages/Sells/_components/v3/gravacao-dominio';

const fixture = JSON.parse(readFileSync('tests/fixtures/sells-v3/venda-simples.json', 'utf8')) as {
  entrada: VendaParaGravar;
  payload: Record<string, unknown>;
};

/** Lona em m²: 2 peças de 3 × 2 m = 12 m², impressão, local e funcionário (usuário 7). */
const lona: ItemParaGravar = {
  ...fixture.entrada.itens[0],
  nome: 'Lona',
  qtd: '12',
  preco: '10,00',
  desc: '0',
  producao: producaoDaTela({
    dimensoes: { pecas: 2, altura: 3, largura: 2, area: 12 },
    impressao: 'Digital — UV',
    local: 'Fachada',
    executanteId: '7',
  }),
};
const ilhos: ItemParaGravar = { ...fixture.entrada.itens[1], nome: 'Ilhós', qtd: '2', preco: '5,00', desc: '0' };
const venda: VendaParaGravar = { ...fixture.entrada, itens: [lona, ilhos], descVal: '0,00', frete: '0,00', pagamentos: [] };

describe('UC-V417 · a gravação leva as medidas e a produção de cada linha', () => {
  it('UC-V417 · item sem medida e sem produção não vira linha de produção; executante de cena não é funcionário', () => {
    expect(producaoDaTela({})).toBeNull();
    expect(producaoDaTela({ impressao: '  ', local: '' })).toBeNull();
    expect(producaoDaTela({ executanteId: 'fun-01' })).toBeNull();
    expect(producaoDaTela({ impressao: 'Digital — UV' })).toEqual({
      pecas: 1, altura: null, largura: null, area: null, tipoImpressao: 'Digital — UV', localAplicacao: null, funcionarioId: null,
    });
  });

  it('UC-V417 · producao_linhas vai alinhado com products, null na linha comum, e a quantidade segue a das medidas', () => {
    const r = montarPayloadVenda({ ...venda, orcamento: true });
    expect(r.ok).toBe(true);
    if (!r.ok) return;
    const products = r.payload.products as Record<string, unknown>[];
    expect(products.map((p) => p.quantity)).toEqual([12, 2]);
    expect(r.payload.producao_linhas).toEqual([
      { pecas: 2, altura: 3, largura: 2, area: 12, tipo_impressao: 'Digital — UV', local_aplicacao: 'Fachada', funcionario_id: 7 },
      null,
    ]);
    // Conta à mão: 12 × 10,00 + 2 × 5,00 = 130,00 — as medidas não entram no valor.
    expect(r.total).toBe(130);
    expect(r.payload.status).toBe('quotation');
  });

  it('UC-V417 · controle: venda sem medida nenhuma sai com o payload de sempre, sem a chave', () => {
    const r = montarPayloadVenda(fixture.entrada);
    expect(r.ok).toBe(true);
    if (!r.ok) return;
    expect(r.payload).not.toHaveProperty('producao_linhas');
    expect(r.payload).toEqual(fixture.payload);
  });
});

const base = {
  status: 'quotation', invoice_no: 'ORC-0001', contact_id: 800, location_id: 900,
  custom_field_1: 'Pedido fictício', shipping_address: 'Endereço guardado', staff_note: 'antiga',
  discount_amount: '0,0000', round_off_amount: '0,1000',
};

describe('UC-V419 · o orçamento reaberto grava pelo PUT /pos/{id}', () => {
  const reaberta: VendaParaGravar = { ...venda, itens: [{ ...lona, sellLineId: 51, qtd: '1,125' }, { ...ilhos, sellLineId: 52 }] };

  it('UC-V419 · linha gravada leva o id, números em texto pt-BR e a base preservada', () => {
    const r = montarPayloadEdicaoVenda({ ...reaberta, itens: [...reaberta.itens, { ...ilhos, sku: 'N-1' }] }, { saleId: 31, base, converter: false });
    expect(r.ok).toBe(true);
    if (!r.ok) return;
    expect(r.url).toBe('/pos/31');
    expect(r.payload.status).toBe('quotation');
    expect(r.payload.invoice_no).toBe('ORC-0001');
    expect(r.payload.is_credit_sale).toBe(1);
    expect(r.payload.origem_tela).toBe('venda_v3');
    // O que a tela não carrega volta da base; o que ela controla passa por cima.
    expect(r.payload.custom_field_1).toBe('Pedido fictício');
    expect(r.payload.shipping_address).toBe('Endereço guardado');
    expect(r.payload.staff_note).toBe('');
    expect(r.payload.round_off_amount).toBe(0);
    const products = r.payload.products as Record<string, unknown>[];
    expect(products.map((p) => p.transaction_sell_lines_id)).toEqual([51, 52, undefined]);
    // 1,125 m² como número seria lido como milhar pelo num_uf; em texto pt-BR, não.
    expect(products[0].quantity).toBe('1,1250');
    expect(products[0].unit_price).toBe('10,0000');
    // A produção vai sempre na edição, para a medida apagada sair do banco também.
    expect((r.payload.producao_linhas as unknown[]).length).toBe(3);
    expect((r.payload.producao_linhas as unknown[])[1]).toBeNull();
  });
});

describe('UC-V420 · transformar o orçamento reaberto em venda', () => {
  const reaberta: VendaParaGravar = { ...venda, itens: [{ ...lona, sellLineId: 51 }, { ...ilhos, sellLineId: 52 }] };

  it('UC-V420 · converter muda o status para final e pede número de venda, com as medidas na linha', () => {
    const r = montarPayloadEdicaoVenda(reaberta, { saleId: 31, base, converter: true });
    expect(r.ok).toBe(true);
    if (!r.ok) return;
    expect(r.payload.status).toBe('final');
    expect(r.payload.invoice_no).toBe('');
    expect(r.total).toBe(130);
    expect((r.payload.producao_linhas as Record<string, unknown>[])[0]).toMatchObject({ pecas: 2, area: 12 });
  });

  it('UC-V420 · com pagamento na tela, converter recusa em vez de sumir com ele; salvar o orçamento não', () => {
    const comPagamento = { ...reaberta, pagamentos: [{ m: 'Dinheiro', v: '130,00' }] };
    const r = montarPayloadEdicaoVenda(comPagamento, { saleId: 31, base, converter: true });
    expect(r.ok).toBe(false);
    if (!r.ok) expect(r.motivo).toContain('recebimento');
    expect(montarPayloadEdicaoVenda(comPagamento, { saleId: 31, base, converter: false }).ok).toBe(true);
  });
});
