/**
 * UC-V436 — gravando, o plano de parcelas vai ao store (Sells/CreateV3.casos.md).
 * @covers-us US-SELL-086
 *
 * ⚠️ REGRA MESTRE de valor — dois caminhos que não se leem:
 *   1. conta à mão, em centavos, escrita aqui: a venda da fixture é 156,23 (o `_leia` dela);
 *      15623 ÷ 3 = 5207 resto 2 → 52,08 + 52,08 + 52,07 = 156,23;
 *   2. `ratear` (parcelas-dominio) → `montarPayloadVenda`, que é o que a V3 posta.
 * O Pest `SellsPlanoDeParcelasContratoTest` confere o lado do servidor (títulos no Financeiro).
 */

import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

import { montarPayloadVenda, type ContaDaParcela, type ParcelaParaGravar, type VendaParaGravar } from '@/Pages/Sells/_components/v3/gravacao-dominio';
import { fmtBR } from '@/Pages/Sells/_components/v3/numeros';
import { ratear } from '@/Pages/Sells/_components/v3/parcelas-dominio';

const fixture = JSON.parse(readFileSync('tests/fixtures/sells-v3/venda-simples.json', 'utf8')) as {
  entrada: VendaParaGravar;
  total: number;
};

const CONTAS: ContaDaParcela[] = [
  { id: 7, accountId: 31, nome: 'Banco Itaú c/c' },
  { id: 9, accountId: null, nome: 'Caixa da loja' },
];

const aReceber = (valor: string, venc: string, tipo = 'Boleto', conta = ''): ParcelaParaGravar => ({ valor, venc, tipo, lanc: 'A RECEBER', conta });
const recebida = (valor: string, tipo = 'Dinheiro', conta = ''): ParcelaParaGravar => ({ valor, venc: '2031-03-10', tipo, lanc: 'RECEBIDA', conta });

/** A venda da fixture sem pagamento à vista e com o plano. */
const comPlano = (plano: ParcelaParaGravar[], extra: Partial<VendaParaGravar> = {}): VendaParaGravar => ({
  ...fixture.entrada,
  pagamentos: [],
  parcelas: plano.length,
  planoDeParcelas: plano,
  contas: CONTAS,
  ...extra,
});

describe('UC-V436 · o plano de parcelas vai ao store', () => {
  it('UC-V436 · 156,23 em 3 a receber: o rateio e a conta à mão dão as mesmas parcelas, e elas vão em parcelas_plano', () => {
    // Caminho 2: o rateio da tela.
    const valores = ratear(fixture.total, 3).map(fmtBR);
    // Caminho 1: à mão.
    expect(valores).toEqual(['52,08', '52,08', '52,07']);

    const r = montarPayloadVenda(comPlano([
      aReceber(valores[0]!, '2031-04-10', 'Boleto', 'Banco Itaú c/c'),
      aReceber(valores[1]!, '2031-05-10', 'PIX'),
      aReceber(valores[2]!, '2031-06-10', 'Fiado (a prazo)', 'Caixa da loja'),
    ]));
    expect(r.ok).toBe(true);
    if (!r.ok) return;
    expect(r.total).toBe(156.23);
    expect(r.payload.parcelas_plano).toEqual([
      { valor: '52.08', vencimento: '2031-04-10', forma_pagamento: 'boleto', conta_bancaria_id: 7 },
      { valor: '52.08', vencimento: '2031-05-10', forma_pagamento: 'pix', conta_bancaria_id: null },
      { valor: '52.07', vencimento: '2031-06-10', forma_pagamento: 'outro', conta_bancaria_id: 9 },
    ]);
    // Sem pagamento: a linha zerada de sempre (venda a prazo).
    expect(r.payload.payment).toEqual([{ amount: 0, method: 'cash', paid_on: '', account_id: null, note: '' }]);
    const soma = (r.payload.parcelas_plano as { valor: string }[]).reduce((s, p) => s + Math.round(Number(p.valor) * 100), 0);
    expect(soma).toBe(15623);
  });

  it('UC-V436 · a 1ª recebida em dinheiro vai como pagamento com a conta do núcleo; as outras no plano', () => {
    const r = montarPayloadVenda(comPlano([
      recebida('52,08', 'Dinheiro', 'Banco Itaú c/c'),
      aReceber('52,08', '2031-05-10'),
      aReceber('52,07', '2031-06-10'),
    ]));
    expect(r.ok).toBe(true);
    if (!r.ok) return;
    expect(r.payload.payment).toEqual([{ amount: 52.08, method: 'cash', paid_on: '', account_id: 31, note: 'Parcela 1/3' }]);
    expect((r.payload.parcelas_plano as unknown[]).length).toBe(2);
  });

  it('UC-V436 · todas recebidas: só pagamentos, sem parcelas_plano', () => {
    const r = montarPayloadVenda(comPlano([recebida('100,00'), recebida('56,23', 'Cartão de crédito')]));
    expect(r.ok).toBe(true);
    if (!r.ok) return;
    expect(r.payload).not.toHaveProperty('parcelas_plano');
    expect((r.payload.payment as { amount: number; method: string }[]).map((p) => [p.amount, p.method])).toEqual([[100, 'cash'], [56.23, 'card']]);
  });

  it('UC-V436 · um centavo a menos não grava', () => {
    const r = montarPayloadVenda(comPlano([aReceber('78,11', '2031-04-10'), aReceber('78,11', '2031-05-10')]));
    expect(r).toEqual({ ok: false, motivo: 'As parcelas não fecham no total da venda.' });
  });

  it('UC-V436 · pagamento à vista somado ao plano que já fecha passa do total e não grava', () => {
    const r = montarPayloadVenda(comPlano([aReceber('156,23', '2031-04-10')], { pagamentos: [{ m: 'Dinheiro', v: '10,00' }] }));
    expect(r.ok).toBe(false);
    if (r.ok) return;
    expect(r.motivo).toContain('lance a entrada como parcela recebida');
  });

  it('UC-V436 · recusa orçamento, parcela recebida em PIX, conta que não é do Financeiro e parcela sem vencimento', () => {
    const motivo = (v: VendaParaGravar) => {
      const r = montarPayloadVenda(v);
      return r.ok ? null : r.motivo;
    };
    expect(motivo(comPlano([aReceber('156,23', '2031-04-10')], { orcamento: true }))).toBe(
      'O orçamento não grava parcelas — remova as parcelas ou grave como venda.',
    );
    expect(motivo(comPlano([recebida('156,23', 'PIX')]))).toBe(
      'Parcela recebida em PIX ainda não é gravada — use Dinheiro ou Cartão de crédito.',
    );
    expect(motivo(comPlano([aReceber('156,23', '2031-04-10', 'Boleto', '2 — Banco Itaú c/c')]))).toBe(
      'A conta da parcela 1 não é uma conta do Financeiro.',
    );
    expect(motivo(comPlano([aReceber('156,23', '')]))).toBe('A parcela 1 está sem vencimento.');
  });

  it('UC-V436 · sem as contas na tela (servidor antigo), o plano segue recusado como no UC-V381', () => {
    const r = montarPayloadVenda({ ...fixture.entrada, pagamentos: [], parcelas: 2 });
    expect(r).toEqual({ ok: false, motivo: 'O plano de parcelas ainda não é gravado — remova as parcelas para salvar.' });
  });

  it('UC-V436 · venda sem parcelas segue com o payload de sempre', () => {
    const r = montarPayloadVenda({ ...fixture.entrada, planoDeParcelas: [], contas: CONTAS });
    expect(r.ok).toBe(true);
    if (!r.ok) return;
    expect(r.payload).not.toHaveProperty('parcelas_plano');
  });
});
