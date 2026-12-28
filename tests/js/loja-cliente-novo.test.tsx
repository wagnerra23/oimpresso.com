// UC-VLOJ-805 e 806: "Novo cliente" só cria com nome, e os tamanhos aparecem em qualquer tipo de pessoa na loja que os usa.
// O servidor: tests/Feature/Domain/Loja/ClienteNovoComNomeTest.php.
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const { reload } = vi.hoisted(() => ({ reload: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  router: { reload, visit: vi.fn(), post: vi.fn(), get: vi.fn(), on: vi.fn(() => () => {}) }, Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
  Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>, usePage: () => ({ props: { auth: { user: { id: 1 } } }, url: '/cliente' }), Head: () => null,
}));
const { erro } = vi.hoisted(() => ({ erro: vi.fn() }));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: erro, info: vi.fn() } }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import ClienteIndex from '@/Pages/Cliente/Index';

const linha = { id: 11, name: 'Ana Teste', tax_number_masked: null, contact_id: null, mobile: null, total_os: 0, os_abertas: 0, os_atrasadas: 0, valor_aberto: 0, status: 'active', last_os_at: null, tipo: null, cidade: null, uf: null };
const props = {
  activeType: 'customer', kpis: { total: 1, com_os_aberta: 0, com_atraso: 0, com_saldo: 0, vips: 0, sem_compra_90d: 0, novos_mes: 0, valor_total_aberto: 0 },
  tab_counts: { all: 1, customer: 1, supplier: 0, employee: 0, representative: 0, other: 0 },
  customers: { data: [linha], meta: { current_page: 1, last_page: 1, per_page: 25, total: 1, from: 1, to: 1, sort: 'recent', dir: 'desc' } },
  permissions: { create: true, view: true, import: true, delete: true, update: true, view_all: true },
};
let pedidos: { url: string; metodo: string; corpo: Record<string, unknown> }[] = [];
let respostaDaCriacao: () => Response;
const json = (corpo: unknown, status = 200) => new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } });
const gravados = () => pedidos.filter((p) => p.metodo !== 'GET').map(({ url, metodo, corpo }) => [metodo, url, corpo]);
const gaveta = () => document.querySelector<HTMLElement>('[data-contract="drawer-de-detalhe"]');
const abrir = async (mais: Record<string, unknown> = {}) => {
  render(<main><ClienteIndex {...({ ...props, ...mais } as never)} /></main>);
  fireEvent.click(screen.getAllByRole('button', { name: /novo cliente/i })[0]!);
  await waitFor(() => expect(gaveta()).not.toBeNull());
};
const preenche = (rotulo: string | RegExp, valor: string) => { const c = within(gaveta()!).getByLabelText(rotulo); fireEvent.change(c, { target: { value: valor } }); fireEvent.blur(c); };
const espera = () => act(async () => { await new Promise((r) => setTimeout(r, 30)); });

beforeEach(() => {
  pedidos = []; reload.mockClear(); erro.mockClear(); respostaDaCriacao = () => json({ id: 90 }, 201);
  vi.stubGlobal('fetch', vi.fn((url: string, o?: RequestInit) => {
    pedidos.push({ url: String(url), metodo: o?.method ?? 'GET', corpo: JSON.parse(String(o?.body ?? '{}')) as Record<string, unknown> });
    return Promise.resolve(String(url).includes('/cliente/draft') ? respostaDaCriacao() : json({ success: true }));
  }));
});
afterEach(() => { cleanup(); window.localStorage.clear(); vi.unstubAllGlobals(); });

describe('UC-VLOJ-805 · cliente novo', () => {
  it('abrir, mexer em outro campo e desistir não cria ninguém', async () => {
    await abrir();
    preenche(/^contato principal/i, 'Fulano');
    fireEvent.click(within(gaveta()!).getByRole('tab', { name: 'Endereço' }));
    expect(within(gaveta()!).getByRole('status').textContent).toContain('Preencha o nome');
    fireEvent.click(within(gaveta()!).getAllByRole('button', { name: 'Cancelar' }).at(-1)!);
    await waitFor(() => expect(gaveta()).toBeNull());
    await espera();
    expect(pedidos.filter((p) => p.metodo !== 'GET')).toEqual([]);
    expect(reload).not.toHaveBeenCalled();
  });

  it('o cadastro nasce uma vez, ao sair do nome, com o que já estava digitado; o resto grava no id dele', async () => {
    await abrir();
    preenche(/^contato principal/i, 'Fulano');
    preenche(/^nome/i, 'Marina Teste');
    preenche(/^cargo/i, 'Gerente');
    await espera();
    expect(gravados()).toEqual([
      ['POST', '/cliente/draft', { type: 'customer', papel: 'customer', nome: 'Marina Teste' }],
      ['PATCH', '/cliente/90/identificacao', { tipo: 'PF' }],
      ['PATCH', '/cliente/90/identificacao', { contato: 'Fulano' }],
      ['PATCH', '/cliente/90/identificacao', { cargo: 'Gerente' }],
    ]);
    const campo = within(gaveta()!).getByLabelText(/^cargo/i) as HTMLInputElement;
    expect(campo.value).toBe('Gerente'); // o que está na tela não some quando o id chega
    fireEvent.click(within(gaveta()!).getByRole('tab', { name: 'Endereço' }));
    expect(within(gaveta()!).queryByText(/Preencha o nome/)).toBeNull();
    fireEvent.click(within(gaveta()!).getAllByRole('button', { name: 'Salvar' }).at(-1)!);
    await waitFor(() => expect(gaveta()).toBeNull());
    expect(reload).toHaveBeenCalled();
  });

  it('quem já foi para outra aba enquanto o cadastro nascia continua nela', async () => {
    await abrir();
    preenche(/^nome/i, 'Marina Teste');
    fireEvent.click(within(gaveta()!).getByRole('tab', { name: 'Endereço' }));
    await espera();
    expect(gravados()[0]![1]).toBe('/cliente/draft');
    expect(within(gaveta()!).getByRole('tab', { name: 'Endereço' }).getAttribute('aria-selected')).toBe('true');
    expect(gaveta()!.querySelector('#ed-cep')!.closest('[hidden]')).toBeNull();
  });

  it('servidor recusou: a gaveta diz o motivo, guarda o digitado, e a nova tentativa cria uma vez', async () => {
    respostaDaCriacao = () => json({ message: 'x' }, 500);
    await abrir();
    preenche(/^nome/i, 'Marina Teste');
    await espera();
    expect(within(gaveta()!).getByText(/Não foi possível criar o cadastro/)).toBeTruthy();
    expect((within(gaveta()!).getByLabelText(/^nome/i) as HTMLInputElement).value).toBe('Marina Teste');
    respostaDaCriacao = () => json({ id: 90 }, 201);
    preenche(/^nome/i, 'Marina Teste');
    await espera();
    expect(gravados().filter(([, url]) => url === '/cliente/draft')).toHaveLength(2);
    expect(gravados().at(-1)).toEqual(['PATCH', '/cliente/90/identificacao', { tipo: 'PF' }]);
  });

  it('Salvar sem nome avisa e não fecha', async () => {
    await abrir();
    fireEvent.click(within(gaveta()!).getAllByRole('button', { name: 'Salvar' }).at(-1)!);
    expect(erro).toHaveBeenCalledWith('Preencha o nome para criar o cadastro.');
    expect(gaveta()).not.toBeNull();
  });
});

describe('UC-VLOJ-806 · tamanhos que veste', () => {
  it.each([[true, 1], [false, 0]])('cliente sem tipo (abre em pessoa jurídica), regra da loja %s', async (ligada, vezes) => {
    render(<main><ClienteIndex {...({ ...props, tamanhosDaCliente: ligada } as never)} /></main>);
    fireEvent.click(screen.getByText('Ana Teste'));
    await waitFor(() => expect(gaveta()).not.toBeNull());
    expect(within(gaveta()!).queryAllByText('Tamanhos que veste')).toHaveLength(vezes);
    if (!ligada) return;
    preenche('Blusa', 'M');
    await espera();
    expect(gravados()).toEqual([['PATCH', '/cliente/11/identificacao', { tamanho_blusa: 'M' }]]);
  });
});
