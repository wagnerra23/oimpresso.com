// UC-CIDX-56 · Depois de salvar na gaveta, a lista mostra o que foi gravado. Antes a linha do cadastro
// novo ficava "Sem nome" até recarregar a página, porque ninguém pedia a lista de novo.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/cliente-lista-apos-salvar.test.tsx

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';

const { reload } = vi.hoisted(() => ({ reload: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  router: { reload, visit: vi.fn(), post: vi.fn(), get: vi.fn(), on: vi.fn(() => () => {}) },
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
const props = {
  activeType: 'customer' as const,
  kpis: { total: 1, com_os_aberta: 0, com_atraso: 0, com_saldo: 0, vips: 0, sem_compra_90d: 0, novos_mes: 0, valor_total_aberto: 0 },
  tab_counts: { all: 1, customer: 1, supplier: 0, employee: 0, representative: 0, other: 0 },
  customers: {
    data: [linha(11, 'Ana Teste')],
    meta: { current_page: 1, last_page: 1, per_page: 25, total: 1, from: 1, to: 1, sort: 'recent' as const, dir: 'desc' as const },
  },
  permissions: { create: true, view: true, import: true, delete: true, update: true, view_all: true },
};

const json = (corpo: unknown, status = 200) => new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } });
const gaveta = () => document.querySelector<HTMLElement>('[data-contract="drawer-de-detalhe"]');
const recarregouTudo = () => reload.mock.calls.filter(([o]) => ['customers', 'kpis', 'tab_counts'].every((k) => o?.only?.includes(k))).length;
/** Gravações da ficha ficam na mão do teste, para a resposta chegar antes ou depois de fechar. */
let gravacoes: Array<(r: Response) => void> = [];

async function abrirNova() {
  render(<main><ClienteIndex {...(props as never)} /></main>);
  fireEvent.click(screen.getAllByRole('button', { name: /novo cliente/i })[0]!);
  await waitFor(() => expect(gaveta()).not.toBeNull());
  // Desde o UC-VLOJ-805 abrir não cria nem grava nada: o cadastro nasce com o nome, e o tipo PF (UC-CIDX-48) vai em seguida.
  expect(gravacoes).toHaveLength(0);
}
const criado = () => waitFor(() => expect(gravacoes).toHaveLength(1));
const digitaNome = (nome: string) => {
  const campo = within(gaveta()!).getByLabelText(/^nome/i);
  fireEvent.change(campo, { target: { value: nome } });
  fireEvent.blur(campo, { target: { value: nome } });
};
const fecha = (botao: string) => fireEvent.click(within(gaveta()!).getAllByRole('button', { name: botao }).at(-1)!);
const responde = (status = 200) => act(async () => { gravacoes.splice(0).forEach((r) => r(json({ ok: true }, status))); });

beforeEach(() => {
  reload.mockClear();
  gravacoes = [];
  vi.stubGlobal('fetch', vi.fn((url: string, o?: RequestInit) => {
    if (String(url).includes('/cliente/draft')) return Promise.resolve(json({ id: 90 }));
    if (o?.method === 'PATCH') return new Promise<Response>((r) => { gravacoes.push(r); });
    return Promise.resolve(json({}));
  }));
});

afterEach(() => {
  cleanup();
  window.localStorage.clear();
  vi.unstubAllGlobals();
});

describe('A lista depois de salvar na gaveta', () => {
  it('UC-CIDX-56 · gravado antes de fechar: a lista e as contagens recarregam uma vez, ao fechar', async () => {
    await abrirNova();
    digitaNome('Cliente Novo Teste');
    await criado();
    await responde();
    expect(recarregouTudo()).toBe(0); // com a gaveta aberta, a lista não pula
    fecha('Salvar');
    await waitFor(() => expect(gaveta()).toBeNull());
    expect(recarregouTudo()).toBe(1);
  });

  it('UC-CIDX-56 · o nome que ainda estava gravando no clique em Salvar também aparece', async () => {
    await abrirNova();
    digitaNome('Cliente Novo Teste');
    await criado();
    await responde(); // o tipo
    digitaNome('Cliente Novo Corrigido');
    fecha('Salvar');
    await waitFor(() => expect(gaveta()).toBeNull());
    reload.mockClear(); // a lista pedida no fechamento saiu antes de o nome chegar ao banco
    await responde();
    expect(recarregouTudo()).toBe(1);
  });

  it('UC-CIDX-56 · sem nada gravado, ou com a gravação recusada, fechar não recarrega', async () => {
    render(<main><ClienteIndex {...(props as never)} /></main>);
    fireEvent.click(screen.getByText('Ana Teste'));
    await waitFor(() => expect(gaveta()).not.toBeNull());
    digitaNome('Ana Trocada');
    await criado();
    await responde(422);
    fecha('Cancelar');
    await waitFor(() => expect(gaveta()).toBeNull());
    expect(recarregouTudo()).toBe(0);
  });
});
