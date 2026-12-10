/**
 * Devolução V3.2 · decisão 4 (2026-12-10) · o "abater" agrupa sozinho — a PRÉVIA da tela.
 *
 * @covers-us UC-DVREG-26
 *
 * O Pest (DevolucaoFinanceiroOnda3Test, UC-FDEV-08..10, 18, 20..24) prova o servidor: agrupa no
 * recebimento, trava com boleto, quitada bloqueia, escolha antiga segue à mão, 98 × 99. Aqui é o
 * que o operador vê antes de concluir: "o cliente vai pagar X, vence em dd/mm", o aviso do boleto e
 * a regra pura (a mesma de FinanceiroDaDevolucao::parcelasParaAgrupar).
 *
 * CONTA À MÃO · P1 300,00 (vence 2027-01-09) + P2 200,00 (2027-02-09) · abater 50,00:
 *   só P1 (300,00 cobre 50,00) → 300,00 − 50,00 = 250,00 a receber, vence 09/01.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';

import { EscolhaFinanceira, type ParcelaDaVenda, type SituacaoFinanceira } from '@/Pages/SellReturn/Ocorrencias/_components/EscolhaFinanceira';
import { previaDoAgrupamento } from '@/Pages/SellReturn/Ocorrencias/_components/regrasDaEscolha';

afterEach(() => {
  cleanup();
  vi.useRealTimers();
});

function parcela(over: Partial<ParcelaDaVenda> & Pick<ParcelaDaVenda, 'titulo_id' | 'numero' | 'vencimento' | 'aberto'>): ParcelaDaVenda {
  return { valor: over.aberto, status: 'aberto', boleto: false, boleto_a_reemitir: null, ...over };
}

const P1 = parcela({ titulo_id: 11, numero: 'R-0001', vencimento: '2027-01-09', aberto: 300 });
const P2 = parcela({ titulo_id: 12, numero: 'R-0002', vencimento: '2027-02-09', aberto: 200 });

function situacao(parcelas: ParcelaDaVenda[]): SituacaoFinanceira {
  return {
    opcoes: [{ valor: 'abater', rotulo: 'Abater nas parcelas', descricao: 'A parcela da venda não muda.', bloqueio: null }],
    padrao: 'abater',
    parcelas,
    em_aberto: parcelas.reduce((s, p) => s + p.aberto, 0),
    prazo: { aberto: true, dias: null, ate: null },
    cartao_estornavel: 0,
    sem_nota: true,
    credito: { meses: 6, vence_em: '2027-06-10' },
    formas_parcela: [{ valor: 'acerto', rotulo: 'Compensar no próximo acerto' }],
  };
}

function renderizar(parcelas: ParcelaDaVenda[], valor: number) {
  render(
    <EscolhaFinanceira
      situacao={situacao(parcelas)}
      escolha={{ opcao: 'abater', forma: 'acerto', vencimento: '', autorizacao: '' }}
      onChange={() => {}}
      valor={valor}
      receberAgora
    />,
  );
  return document.querySelector('[data-contract="efeito"]')?.textContent ?? '';
}

describe('UC-DVREG-26 regra da prévia (a mesma do servidor)', () => {
  it('UC-DVREG-26 pega da parcela que vence antes até cobrir o valor; a quitada fica de fora', () => {
    const quitada = parcela({ titulo_id: 9, numero: 'R-0000', vencimento: '2026-12-01', aberto: 0 });
    // Fora de ordem de propósito: a regra ordena pelo vencimento.
    const ps = [P2, quitada, P1];
    expect(previaDoAgrupamento(ps, 50, '2026-12-10')).toEqual({ numeros: ['R-0001'], saldo: 250, vencimento: '2027-01-09', comBoleto: [] });
    expect(previaDoAgrupamento(ps, 300, '2026-12-10')).toEqual({ numeros: ['R-0001'], saldo: 0, vencimento: null, comBoleto: [] });
    expect(previaDoAgrupamento(ps, 350, '2026-12-10')?.numeros).toEqual(['R-0001', 'R-0002']);
    // 300,00 + 200,00 − 600,00 = −100,00: a loja paga ao cliente, vence hoje.
    expect(previaDoAgrupamento(ps, 600, '2026-12-10')).toEqual({ numeros: ['R-0001', 'R-0002'], saldo: -100, vencimento: '2026-12-10', comBoleto: [] });
    expect(previaDoAgrupamento([quitada], 50, '2026-12-10')).toBeNull();
  });

  it('UC-DVREG-26 só conta o boleto das parcelas que entram no agrupamento', () => {
    const p2ComBoleto = { ...P2, boleto: true };
    expect(previaDoAgrupamento([P1, p2ComBoleto], 50, '2026-12-10')?.comBoleto).toEqual([]);
    expect(previaDoAgrupamento([{ ...P1, boleto: true }, P2], 50, '2026-12-10')?.comBoleto).toEqual(['R-0001']);
  });
});

describe('UC-DVREG-26 prévia na tela de registro (bloco Financeiro)', () => {
  it('UC-DVREG-26 parcela em aberto: "o cliente vai pagar 250,00, vence em 09/01"', () => {
    const texto = renderizar([P1, P2], 50);
    expect(texto).toMatch(/Parcela R-0001: o cliente vai pagar .*250,00, vence em 09\/01\./);
    expect(texto).toContain('agrupada com a parcela da venda');
    expect(texto).not.toMatch(/boleto/);
  });

  it('UC-DVREG-26 boleto registrado no banco: avisa e não promete o agrupamento', () => {
    const texto = renderizar([{ ...P1, boleto: true }, P2], 50);
    expect(texto).toContain('a parcela R-0001 tem boleto registrado no banco, então não agrupa sozinho');
    expect(texto).toContain('O Financeiro agrupa depois de cancelar o boleto');
    expect(texto).not.toMatch(/o cliente vai pagar/);
  });

  it('UC-DVREG-26 sobra a pagar ao cliente: vence hoje', () => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-10T12:00:00Z'));
    const texto = renderizar([parcela({ titulo_id: 21, numero: 'R-0009', vencimento: '2027-01-09', aberto: 30 })], 50);
    expect(texto).toMatch(/Parcela R-0009: a loja vai pagar .*20,00 ao cliente, vence em 10\/12\./);
  });

  it('UC-DVREG-26 valor igual ao aberto: a parcela fica quitada', () => {
    expect(renderizar([P1], 300)).toContain('Parcela R-0001: fica quitada, o cliente não paga mais nada por ela.');
  });

  it('UC-DVREG-26 venda sem parcela em aberto: nada a agrupar', () => {
    expect(renderizar([{ ...P1, aberto: 0 }], 50)).toContain('Não há parcela em aberto para agrupar.');
  });
});
