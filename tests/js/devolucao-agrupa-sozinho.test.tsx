/**
 * Devolução V3.2 · decisão 4 (2026-12-10) · o "abater" agrupa sozinho — a PRÉVIA da tela.
 *
 * @covers-us UC-DVREG-26
 *
 * O Pest (DevolucaoFinanceiroOnda3Test, UC-FDEV-08..10, 18, 20..24) prova o servidor: agrupa no
 * recebimento, trava com boleto, quitada bloqueia, escolha antiga segue à mão, 98 × 99. Aqui é o
 * que o operador vê antes de concluir: o que fica a receber da parcela escolhida no "abater"
 * (decisão 8, UC-MM-03) e quando vence, o aviso do boleto e a regra pura (a mesma de
 * FinanceiroDaDevolucao::agruparSozinho).
 *
 * CONTA À MÃO · P1 300,00 (vence 2027-01-09) + P2 200,00 (2027-02-09) · abater 50,00 da P1:
 *   300,00 − 50,00 = 250,00 a receber, vence 09/01. Da P2: 200,00 − 50,00 = 150,00, vence 09/02.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render } from '@testing-library/react';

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

function renderizar(parcelas: ParcelaDaVenda[], valor: number, escolhida: number | null) {
  render(
    <EscolhaFinanceira
      situacao={situacao(parcelas)}
      escolha={{ opcao: 'abater', forma: 'acerto', vencimento: '', autorizacao: '', parcela: escolhida }}
      onChange={() => {}}
      valor={valor}
      receberAgora
    />,
  );
  return document.querySelector('[data-contract="efeito"]')?.textContent ?? '';
}

describe('UC-DVREG-26 regra da prévia (a mesma do servidor)', () => {
  it('UC-DVREG-26 aberto da parcela escolhida − valor, vencendo com ela', () => {
    expect(previaDoAgrupamento(P1, 50, '2026-12-10')).toEqual({ numero: 'R-0001', aberto: 300, saldo: 250, vencimento: '2027-01-09', comBoleto: false });
    expect(previaDoAgrupamento(P2, 50, '2026-12-10')).toEqual({ numero: 'R-0002', aberto: 200, saldo: 150, vencimento: '2027-02-09', comBoleto: false });
    expect(previaDoAgrupamento(P1, 300, '2026-12-10')?.vencimento).toBeNull();
    // 300,00 − 350,00 = −50,00: a loja paga ao cliente, com o vencimento da parcela (a parcela a pagar vence com ela).
    expect(previaDoAgrupamento(P1, 350, '2026-12-10')).toMatchObject({ saldo: -50, vencimento: '2027-01-09' });
    // Parcela vencida: a parcela a pagar nunca vence antes de hoje.
    expect(previaDoAgrupamento({ ...P1, vencimento: '2026-11-30' }, 350, '2026-12-10')?.vencimento).toBe('2026-12-10');
    expect(previaDoAgrupamento({ ...P1, aberto: 0 }, 50, '2026-12-10')).toBeNull();
    expect(previaDoAgrupamento(undefined, 50, '2026-12-10')).toBeNull();
  });

  it('UC-DVREG-26 o boleto que conta é o da parcela escolhida', () => {
    expect(previaDoAgrupamento(P1, 50, '2026-12-10')?.comBoleto).toBe(false);
    expect(previaDoAgrupamento({ ...P1, boleto: true }, 50, '2026-12-10')?.comBoleto).toBe(true);
  });
});

describe('UC-DVREG-26 prévia na tela de registro (bloco Financeiro)', () => {
  it('UC-DVREG-26 parcela escolhida em aberto: fica 250,00 a receber, vence em 09/01', () => {
    const texto = renderizar([P1, P2], 50, 11);
    expect(texto).toMatch(/Ao receber, agrupada com a parcela R-0001 \(.*300,00\): fica .*250,00 a receber, vence em 09\/01\./);
    expect(texto).toContain('agrupada com a parcela escolhida');
    expect(texto).not.toMatch(/boleto/);
    cleanup();
    expect(renderizar([P1, P2], 50, 12)).toMatch(/agrupada com a parcela R-0002 \(.*200,00\): fica .*150,00 a receber, vence em 09\/02\./);
  });

  it('UC-DVREG-26 boleto registrado no banco na parcela escolhida: avisa e não promete o agrupamento', () => {
    const texto = renderizar([{ ...P1, boleto: true }, P2], 50, 11);
    expect(texto).toContain('A parcela R-0001 tem boleto registrado no banco, então não agrupa sozinho');
    expect(texto).toContain('O Financeiro agrupa depois de cancelar o boleto');
    expect(texto).not.toMatch(/a receber/);
    cleanup();
    // Boleto em outra parcela não trava.
    expect(renderizar([P1, { ...P2, boleto: true }], 50, 11)).not.toMatch(/boleto/);
  });

  it('UC-DVREG-26 sobra a pagar ao cliente: vence com a parcela, nunca antes de hoje', () => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-10T12:00:00Z'));
    const vencida = parcela({ titulo_id: 21, numero: 'R-0009', vencimento: '2026-11-30', aberto: 30 });
    expect(renderizar([vencida], 50, 21)).toMatch(/agrupada com a parcela R-0009 \(.*30,00\): sobra .*20,00 a pagar ao cliente, vence em 10\/12\./);
  });

  it('UC-DVREG-26 valor igual ao aberto: a parcela fica quitada', () => {
    expect(renderizar([P1], 300, 11)).toContain('agrupada com a parcela R-0001');
    cleanup();
    expect(renderizar([P1], 300, 11)).toContain('fica quitada, o cliente não paga mais nada por ela.');
  });

  it('UC-DVREG-26 venda sem parcela em aberto: nada a agrupar', () => {
    expect(renderizar([{ ...P1, aberto: 0 }], 50, null)).toContain('Não há parcela em aberto para agrupar.');
  });
});
