/**
 * Visões salvas da lista de NF-e/NFC-e — os chips do protótipo (`fiscal-data.jsx` FX_SAVED_VIEWS).
 *
 * @covers-us UC-FNFE-90
 *
 * O contrato é o que o operador vê e o que o clique pede ao servidor: os 5 chips na ordem do
 * protótipo, com os contadores da empresa; a ativa é a que bate com tipo + situação; o clique
 * fixa os dois e limpa a busca; e um filtro sem visão igual acende "Filtro manual".
 * "Autorizadas" não é chip: mora na caixa de situação, como no protótipo.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, within } from '@testing-library/react';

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

const counts = {
  total: 12, nfe: 8, nfce: 4, autorizadas: 7,
  rejeitadas: 2, processando: 1, canceladas: 1, cancelaveis: 3,
};

const cena = (filters: { status: string; tab: string; search?: string }) => ({
  filters: { search: '', ...filters } as never,
  counts,
  sefazCodes: {},
  rows: { data: [], meta: { current_page: 1, last_page: 1, total: 5, per_page: 50 } },
});

const chips = () => {
  const grupo = screen.getByRole('group', { name: 'Visões salvas' });
  return within(grupo).getAllByRole('button').map((b) => ({
    texto: (b.textContent ?? '').replace(/\s+/g, ' ').trim(),
    ativo: b.getAttribute('aria-pressed') === 'true',
  }));
};

beforeEach(() => visit.mockClear());

describe('UC-FNFE-90 · visões salvas da lista de NF-e', () => {
  it('mostra os 5 chips do protótipo, na ordem, com os contadores da empresa', () => {
    render(<Nfe {...cena({ status: 'todas', tab: 'todos' })} />);
    expect(chips()).toEqual([
      { texto: 'Todas 12', ativo: true },
      { texto: 'Pra resolver hoje 2', ativo: false },
      { texto: 'Janela 24h aberta 3', ativo: false },
      { texto: 'Aguardando SEFAZ 1', ativo: false },
      { texto: 'Só balcão (NFC-e) 4', ativo: false },
    ]);
  });

  it('acende a visão que bate com tipo e situação', () => {
    render(<Nfe {...cena({ status: 'todas', tab: 'saida_nfce' })} />);
    expect(chips().filter((c) => c.ativo).map((c) => c.texto)).toEqual(['Só balcão (NFC-e) 4']);
  });

  it('o clique fixa tipo e situação e limpa a busca', () => {
    render(<Nfe {...cena({ status: 'todas', tab: 'saida_nfe', search: '8425' })} />);
    fireEvent.click(screen.getByRole('button', { name: /Pra resolver hoje/ }));
    expect(visit).toHaveBeenCalledTimes(1);
    expect(visit.mock.calls[0][1].data).toMatchObject({ tab: 'todos', status: 'rejeitadas', search: '' });
  });

  it('filtro sem visão igual acende "Filtro manual" com o total da lista', () => {
    render(<Nfe {...cena({ status: 'autorizadas', tab: 'todos' })} />);
    const ativos = chips().filter((c) => c.ativo);
    expect(ativos).toEqual([{ texto: 'Filtro manual 5', ativo: true }]);
  });

  it('"Autorizadas" fica na caixa de situação, não nos chips', () => {
    render(<Nfe {...cena({ status: 'todas', tab: 'todos' })} />);
    expect(chips().some((c) => c.texto.startsWith('Autorizadas'))).toBe(false);
    expect(screen.getByRole('combobox', { name: 'Filtrar por situação' })).toBeTruthy();
  });
});
