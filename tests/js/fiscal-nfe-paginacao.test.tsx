/**
 * Paginação da lista de NF-e/NFC-e — o rodapé do protótipo (`fiscal-page.jsx` §FxNotasPage).
 *
 * @covers-us UC-FNFE-91
 *
 * O contrato é o que o operador vê e o que o clique pede ao servidor: "N–M de T" com o total da
 * empresa, página/total, Anterior desligado na primeira e Próxima na última, e o clique pedindo só
 * a lista com os mesmos filtros e a página nova.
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

const nota = (id: number) => ({
  id, num: 8400 + id, serie: 1, modelo: 55, key: '3526' + '0'.repeat(40),
  status: 'autorizada', cstat: 100, motivo: null, value: 10,
  emittedAtIso: '2026-12-17T10:00:00-03:00', when: '17/12 10:00',
  transactionId: null, dest: 'Cliente', cnpj: null, cpf: null, uf: 'SC', items: 1, cancelavel: false,
});

const cena = (meta: { current_page: number; last_page: number; total: number; per_page: number }) => ({
  filters: { search: '', status: 'rejeitadas', tab: 'todos', por_pagina: String(meta.per_page) } as never,
  counts: { total: 20, nfe: 20, nfce: 0, autorizadas: 20, rejeitadas: 0, processando: 0, canceladas: 0, cancelaveis: 0 },
  sefazCodes: {},
  rows: { data: [nota(1), nota(2)], meta },
});

const rodape = () => document.querySelector('[data-contract="paginacao-notas"]') as HTMLElement | null;
const texto = (el: Element | null) => (el?.textContent ?? '').replace(/\s+/g, ' ').trim();

beforeEach(() => visit.mockClear());

describe('UC-FNFE-91 · paginação da lista de NF-e', () => {
  it('mostra a faixa, o total da empresa e a página atual', () => {
    render(<Nfe {...cena({ current_page: 2, last_page: 3, total: 20, per_page: 8 })} />);
    expect(texto(rodape())).toContain('9–16 de 20');
    expect(texto(rodape()?.querySelector('.fx-pager-n') ?? null)).toBe('2 / 3');
  });

  it('Próxima pede só a lista, com os mesmos filtros e a página seguinte', () => {
    render(<Nfe {...cena({ current_page: 2, last_page: 3, total: 20, per_page: 8 })} />);
    fireEvent.click(screen.getByRole('button', { name: 'Próxima' }));
    expect(visit).toHaveBeenCalledTimes(1);
    const [url, opts] = visit.mock.calls[0];
    expect(url).toBe('/fiscal/nfe');
    expect(opts.only).toEqual(['rows']);
    expect(opts.data).toMatchObject({ status: 'rejeitadas', tab: 'todos', por_pagina: '8', page: 3 });
  });

  it('Anterior volta uma página', () => {
    render(<Nfe {...cena({ current_page: 2, last_page: 3, total: 20, per_page: 8 })} />);
    fireEvent.click(screen.getByRole('button', { name: 'Anterior' }));
    expect(visit.mock.calls[0][1].data).toMatchObject({ page: 1 });
  });

  it('na primeira página Anterior fica desligado; na última, Próxima', () => {
    const { unmount } = render(<Nfe {...cena({ current_page: 1, last_page: 3, total: 20, per_page: 8 })} />);
    expect((screen.getByRole('button', { name: 'Anterior' }) as HTMLButtonElement).disabled).toBe(true);
    expect((screen.getByRole('button', { name: 'Próxima' }) as HTMLButtonElement).disabled).toBe(false);
    unmount();
    render(<Nfe {...cena({ current_page: 3, last_page: 3, total: 20, per_page: 8 })} />);
    expect((screen.getByRole('button', { name: 'Próxima' }) as HTMLButtonElement).disabled).toBe(true);
    expect(texto(rodape())).toContain('17–20 de 20');
  });

  it('a caixa de tamanho mostra o tamanho da página em uso', () => {
    render(<Nfe {...cena({ current_page: 1, last_page: 1, total: 2, per_page: 25 })} />);
    expect(texto(screen.getByRole('combobox', { name: 'Notas por página' }))).toBe('25 por página');
  });
});
