// UC-CIDX-54 · Abrir um cliente pelo link (`/cliente/{id}` → `/cliente?contact_id={id}&tab=…`) abre a
// gaveta dele. Antes a tela não lia o número e mostrava só a lista.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/cliente-abre-pelo-link.test.tsx

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  router: { reload: vi.fn(), visit: vi.fn(), post: vi.fn(), get: vi.fn(), on: vi.fn(() => () => {}) },
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
  Link: ({ href, children, ...rest }: { href: string; children: ReactNode }) => (
    <a href={href} {...rest}>{children}</a>
  ),
  usePage: () => ({ props: { auth: { user: { id: 1 } } }, url: '/cliente' }),
  Head: () => null,
}));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() } }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import ClienteIndex from '@/Pages/Cliente/Index';

const linha = (id: number, name: string) => ({
  id, name, tax_number_masked: '***.***.***-**', contact_id: null, mobile: null,
  total_os: 0, os_abertas: 0, os_atrasadas: 0, valor_aberto: 0, status: 'active' as const,
  last_os_at: null, tipo: 'PF' as const, cidade: 'Cidade Teste', uf: 'SC',
});

const props = (extra: Record<string, unknown> = {}) => ({
  activeType: 'customer' as const,
  kpis: { total: 1, com_os_aberta: 0, com_atraso: 0, com_saldo: 0, vips: 0, sem_compra_90d: 0, novos_mes: 0, valor_total_aberto: 0 },
  tab_counts: { all: 1, customer: 1, supplier: 0, employee: 0, representative: 0, other: 0 },
  customers: {
    data: [linha(11, 'Ana Teste')],
    meta: { current_page: 1, last_page: 1, per_page: 25, total: 1, from: 1, to: 1, sort: 'recent' as const, dir: 'desc' as const },
  },
  permissions: { create: true, view: true, import: true, delete: true, update: true, view_all: true },
  ...extra,
});

const tela = (extra?: Record<string, unknown>) => <main><ClienteIndex {...(props(extra) as never)} /></main>;
const gaveta = () => document.querySelector<HTMLElement>('[data-contract="drawer-de-detalhe"]');

beforeEach(() => {
  vi.stubGlobal('fetch', vi.fn(() => Promise.resolve(new Response('{}', { status: 200, headers: { 'Content-Type': 'application/json' } }))));
});

afterEach(() => {
  cleanup();
  window.localStorage.clear();
  window.history.replaceState(null, '', '/');
  vi.unstubAllGlobals();
});

describe('Cliente aberto pelo link', () => {
  it('UC-CIDX-54 · a gaveta abre com o cliente do link, mesmo fora da página da lista', async () => {
    window.history.replaceState(null, '', '/cliente?contact_id=77&tab=identificacao');
    const { rerender } = render(tela({ contatoDoLink: undefined }));
    expect(gaveta()).toBeNull(); // a ficha ainda não chegou

    rerender(tela({ contatoDoLink: linha(77, 'Cliente do Link') }));
    await waitFor(() => expect(gaveta()).not.toBeNull());
    expect(gaveta()!.innerHTML).toContain('Cliente do Link');
  });

  it('UC-CIDX-54 · fechada, a gaveta não reabre quando a lista recarrega', async () => {
    window.history.replaceState(null, '', '/cliente?contact_id=77');
    const { rerender } = render(tela({ contatoDoLink: linha(77, 'Cliente do Link') }));
    await waitFor(() => expect(gaveta()).not.toBeNull());

    // Esc não fecha esta gaveta (decisão [W] 2026-05-27); quem fecha é o botão do rodapé.
    fireEvent.click(within(gaveta()!).getAllByRole('button', { name: 'Cancelar' }).at(-1)!);
    await waitFor(() => expect(gaveta()).toBeNull());

    rerender(tela({ contatoDoLink: linha(77, 'Cliente do Link') }));
    await new Promise((r) => setTimeout(r, 50));
    expect(gaveta()).toBeNull();
  });

  it('UC-CIDX-54 · sem ficha (sem link ou sem permissão), fica só a lista', () => {
    render(tela({ contatoDoLink: null }));
    expect(gaveta()).toBeNull();
  });
});
