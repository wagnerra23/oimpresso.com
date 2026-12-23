// UC-CLED-08, UC-CLED-09 e UC-CLED-10 (Cliente/Ledger.casos.md): o que a página do extrato mostra.
// A conta do saldo por linha é do servidor: CalculoValorClienteTest.
import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';

const get = vi.hoisted(() => vi.fn());
const baixar = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { get } }));
vi.mock('@/Lib/planilha', () => ({ baixarPlanilha: baixar }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: unknown }) => children }));
import ClienteLedger from '@/Pages/Cliente/Ledger';

const linha = (x = {}) => ({ date: '2026-12-01', ref_no: '', description: 'Saldo inicial', debit: 5000, credit: 0, balance: 5000, location: 'Matriz', payment_method: null, doc_type: 'invoice', ...x });
const LINHAS = [linha(), linha({ date: '2026-12-02 10:00:00', ref_no: 'P-1', description: 'Pagamento', debit: 0, credit: 1500, balance: 3500 })];
const CONTATO = { id: 7, name: 'Cliente Teste', tax_number_masked: null, mobile: null, email: null, type: 'customer', opening_balance: 0, current_balance: 0 };
const tela = (saldo = 3500, lines = LINHAS, contact = CONTATO) =>
  render(
    <ClienteLedger
      contact={contact}
      ledger={{ lines, total_debit: 5000, total_credit: 1500, balance: saldo }}
      filters={{ start_date: '2026-12-01', end_date: null, format: null, location_id: 3 }}
      locations={[{ id: 3, name: 'Matriz' }]}
    />,
  );
const celulas = () => screen.getAllByRole('row').slice(1).map((l) => [...l.querySelectorAll('td')].map((c) => (c.textContent ?? '').replace(/\u00a0/g, ' ')));

afterEach(() => { cleanup(); get.mockClear(); baixar.mockClear(); });

describe('Página do extrato', () => {
  it('UC-CLED-08 · cada linha mostra o saldo inteiro, e a data sem hora não volta um dia', () => {
    tela();
    expect(celulas()).toEqual([
      ['01/12/2026', '—', 'Saldo inicial', 'Matriz', 'R$ 5.000,00', '—', 'R$ 5.000,00'],
      ['02/12/2026', 'P-1', 'Pagamento', 'Matriz', '—', 'R$ 1.500,00', 'R$ 3.500,00'],
    ]);
  });

  it('UC-CLED-08 · o cartão do saldo diz de quem é a dívida', () => {
    tela(3500);
    expect(screen.getByText('O cliente deve')).toBeTruthy();
    cleanup();
    tela(-50);
    expect(screen.getByText('Crédito a favor do cliente')).toBeTruthy();
    cleanup();
    tela(50, LINHAS, { ...CONTATO, type: 'supplier' });
    expect(screen.getByText('A pagar ao fornecedor')).toBeTruthy();
  });

  it('UC-CLED-09 · Aplicar busca só o extrato, sem recarregar a página', () => {
    tela();
    fireEvent.change(screen.getByLabelText('Data final'), { target: { value: '2026-12-22' } });
    fireEvent.click(screen.getByRole('button', { name: 'Aplicar' }));
    const [url, dados, opcoes] = get.mock.calls[0] as [string, unknown, { only: string[]; preserveState: boolean }];
    expect(url).toBe('/contacts/ledger');
    expect(dados).toEqual({ contact_id: '7', start_date: '2026-12-01', end_date: '2026-12-22', format: 'format_1', location_id: '3' });
    expect(opcoes.only).toContain('ledger');
    expect(opcoes.preserveState).toBe(true);
  });

  it('UC-CLED-10 · Excel baixa as linhas da tela; sem lançamento o botão fica desligado', () => {
    tela();
    fireEvent.click(screen.getByRole('button', { name: 'Excel' }));
    const [nome, tabelas] = baixar.mock.calls[0] as [string, Array<{ linhas: string[][] }>];
    expect(nome).toBe('Extrato Cliente Teste');
    expect(tabelas[0]?.linhas[1]).toEqual(['02/12/2026', 'P-1', 'Pagamento', 'Matriz', '', '1500,00', '3500,00']);
    cleanup();
    tela(0, []);
    expect((screen.getByRole('button', { name: 'Excel' }) as HTMLButtonElement).disabled).toBe(true);
    expect(screen.getByText('Nenhum lançamento no período selecionado')).toBeTruthy();
  });
});
