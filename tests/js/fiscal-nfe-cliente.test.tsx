/**
 * Filtrar a lista de NF-e clicando no nome do cliente — `FxNotasTable` do protótipo (`onCliente`).
 *
 * @covers-us UC-FNFE-93
 *
 * O contrato: o nome do cliente na linha é um botão "Filtrar por <nome>" que pede a lista daquele
 * cliente sem abrir a gaveta; com o filtro ativo aparece "Filtrando por cliente: <nome>" com o ×
 * que limpa; nota sem cliente ("—") não tem o que filtrar.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({
  // O FxShell lê o menu (`shell.menu`) para decidir a aba do DAS; sem menu, ela não aparece.
  usePage: () => ({ props: {} }),
  Head: () => null,
  Link: ({ children }: { children: React.ReactNode }) => <a href="#">{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { visit: (...a: unknown[]) => visit(...a), get: vi.fn(), post: vi.fn() },
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

import Nfe from '@/Pages/Fiscal/Nfe';

const nota = (id: number, dest: string) => ({
  id, num: 8500 + id, serie: 1, modelo: 55, key: '4226' + '0'.repeat(40),
  status: 'autorizada', cstat: 100, motivo: null, value: 10,
  emittedAtIso: '2026-12-18T10:00:00-03:00', when: '18/12 10:00',
  transactionId: dest === '—' ? null : 900 + id, dest, cnpj: null, cpf: null, uf: 'SC', items: 1, cancelavel: false,
});

const cena = (cliente = '') => ({
  filters: { search: '', status: 'todas', tab: 'todos', cliente } as never,
  counts: { total: 2, nfe: 2, nfce: 0, autorizadas: 2, rejeitadas: 0, processando: 0, canceladas: 0, cancelaveis: 0 },
  sefazCodes: {},
  rows: { data: [nota(1, 'Gráfica Exemplo Ltda'), nota(2, '—')], meta: { current_page: 1, last_page: 1, total: 2, per_page: 50 } },
});

beforeEach(() => visit.mockClear());

describe('UC-FNFE-93 · filtrar pelo cliente da linha', () => {
  it('clicar no nome pede a lista daquele cliente, sem abrir a gaveta', () => {
    render(<Nfe {...cena()} />);
    fireEvent.click(screen.getByRole('button', { name: 'Filtrar por Gráfica Exemplo Ltda' }));
    expect(visit).toHaveBeenCalledTimes(1);
    const [url, opts] = visit.mock.calls[0];
    expect(url).toBe('/fiscal/nfe');
    expect(opts.data).toMatchObject({ cliente: 'Gráfica Exemplo Ltda', status: 'todas', tab: 'todos' });
    expect(screen.queryByRole('dialog')).toBeNull();
  });

  it('nota sem cliente não tem botão de filtro', () => {
    render(<Nfe {...cena()} />);
    expect(screen.getAllByRole('button', { name: /^Filtrar por / })).toHaveLength(1);
  });

  it('com o filtro ativo mostra o cliente, e o × limpa', () => {
    render(<Nfe {...cena('Gráfica Exemplo Ltda')} />);
    const chip = document.querySelector('[data-contract="filtro-cliente"]') as HTMLElement;
    expect(chip.textContent?.replace(/\s+/g, ' ')).toContain('Filtrando por cliente:Gráfica Exemplo Ltda');
    fireEvent.click(screen.getByRole('button', { name: 'Limpar filtro' }));
    expect(visit.mock.calls[0][1].data).toMatchObject({ cliente: '' });
  });

  it('sem filtro de cliente não há chip', () => {
    render(<Nfe {...cena()} />);
    expect(document.querySelector('[data-contract="filtro-cliente"]')).toBeNull();
  });
});
