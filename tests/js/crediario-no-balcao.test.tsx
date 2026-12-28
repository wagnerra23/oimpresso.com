import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { useState } from 'react';
import CrediarioParcelas from '@/Pages/Sells/_components/CrediarioParcelas';
import AutorizadosCrediario from '@/Pages/Cliente/_show/AutorizadosCrediario';
import { camposDoCrediario, CREDIARIO_INICIAL, dividirComSobraNaUltima, montarParcelas, somarMeses } from '@/Pages/Sells/_components/crediario';

const brl = (v: number) => `R$ ${v.toFixed(2).replace('.', ',')}`;
const resposta = (corpo: unknown, ok = true) => Promise.resolve({ ok, json: () => Promise.resolve(corpo) });

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-VLOJ-131 · a última parcela fecha o centavo', () => {
  it('100,00 em 3 = 33,33 + 33,33 + 33,34, à mão e pela soma', () => {
    expect(dividirComSobraNaUltima(10000, 3)).toEqual([3333, 3333, 3334]);
    for (const [total, n] of [[10000, 3], [9999, 7], [1, 1], [12345, 12], [100001, 48]] as const) {
      expect(dividirComSobraNaUltima(total, n).reduce((a, b) => a + b, 0)).toBe(total);
    }
  });
  it('vencimento mantém o dia; dia 31 cai no último dia do mês curto', () => {
    expect(montarParcelas(9000, { quantidade: 3, primeiro: '2027-01-31' }, '2026-12-31').map((p) => p.vencimento)).toEqual(['2027-01-31', '2027-02-28', '2027-03-31']);
    expect(somarMeses('2026-12-24', 1)).toBe('2027-01-24');
  });
});

describe('UC-VLOJ-130/132 · o que a venda envia', () => {
  const c = { ...CREDIARIO_INICIAL, ativo: true, quantidade: 4, primeiro: '2027-01-24', retiradoPor: 7 };
  it('100,00 com 10,00 de entrada em 4: quatro de 22,50', () => {
    const e = camposDoCrediario(true, 'final', c, 10, 100, '24/12/2026 10:00');
    expect(e.parcelas_plano?.map((p) => p.valor)).toEqual(['22.50', '22.50', '22.50', '22.50']);
    expect(e.retirado_por).toBe(7);
  });
  it('chave desligada, orçamento ou venda paga: o envio é o de sempre', () => {
    expect(camposDoCrediario(false, 'final', c, 10, 100, '24/12/2026')).toEqual({});
    expect(camposDoCrediario(true, 'quotation', c, 10, 100, '24/12/2026')).toEqual({});
    expect(camposDoCrediario(true, 'final', c, 100, 100, '24/12/2026')).toEqual({});
  });
});

function Tela({ cliente }: { cliente: number | null }) {
  const [v, setV] = useState(CREDIARIO_INICIAL);
  return (
    <CrediarioParcelas maxParcelas={48} clienteId={cliente} total={100} totalPago={10} dataVenda="24/12/2026 10:00" valor={v} onChange={setV} formatBRL={brl} />
  );
}

describe('UC-VLOJ-136 · a seção na tela da venda', () => {
  beforeEach(() => {
    vi.stubGlobal('fetch', vi.fn(() => resposta({ autorizados: [{ id: 7, nome: 'Ana Fictícia', parentesco: 'filha', doc_final: '1234' }] })));
  });
  it('marcar mostra a lista de vencimentos e valores, e quem retirou', async () => {
    render(<Tela cliente={5} />);
    fireEvent.click(screen.getByLabelText('Vender o restante em parcelas (carnê)'));
    expect(screen.getAllByText('R$ 30,00')).toHaveLength(3);
    expect(screen.getByText('1 de 3 · 24/01/2027')).toBeTruthy();
    fireEvent.change(screen.getByLabelText('Número de parcelas'), { target: { value: '4' } });
    expect(screen.getAllByText('R$ 22,50')).toHaveLength(4);
    await waitFor(() => expect(screen.getByText('Quem retirou')).toBeTruthy());
  });
  it('cliente padrão do balcão: avisa que precisa de cadastro', () => {
    render(<Tela cliente={null} />);
    fireEvent.click(screen.getByLabelText('Vender o restante em parcelas (carnê)'));
    expect(screen.getByRole('alert').textContent).toContain('Escolha a cliente');
  });
});

describe('UC-VLOJ-137 · quem pode comprar, na ficha', () => {
  it('desligada não mostra nada', async () => {
    const f = vi.fn(() => resposta({ ligado: false, autorizados: [], pode_alterar: false }));
    vi.stubGlobal('fetch', f);
    const { container } = render(<AutorizadosCrediario contactId={5} />);
    await waitFor(() => expect(f).toHaveBeenCalled());
    expect(container.innerHTML).toBe('');
  });
  it('inclui a pessoa e mostra o recado do servidor quando o documento vem inteiro', async () => {
    const f = vi.fn()
      .mockImplementationOnce(() => resposta({ ligado: true, autorizados: [], pode_alterar: true }))
      .mockImplementationOnce(() => resposta({ errors: { doc_final: ['Digite só os 4 últimos dígitos do documento.'] } }, false))
      .mockImplementationOnce(() => resposta({ ligado: true, autorizados: [{ id: 1, nome: 'Ana Fictícia', parentesco: null, doc_final: '1234' }], pode_alterar: true }));
    vi.stubGlobal('fetch', f);
    render(<AutorizadosCrediario contactId={5} />);
    fireEvent.change(await screen.findByLabelText('Nome'), { target: { value: 'Ana Fictícia' } });
    fireEvent.click(screen.getByText('Incluir'));
    expect((await screen.findByRole('alert')).textContent).toContain('4 últimos dígitos');
    fireEvent.click(screen.getByText('Incluir'));
    expect(await screen.findByText(/documento final 1234/)).toBeTruthy();
  });
});
