// UC-CIDX-53 · Lista de clientes (/cliente) — acessibilidade da lista, dos filtros e da busca rápida (⌘K),
// tokens do DS no lugar de cor crua, e a gaveta sem número inventado.
//
// Antes (screen-qa 2026-12-19, medido neste arquivo antes do conserto):
//  - a busca rápida marcava `aria-selected` em <button>/<a> sem papel de opção (axe
//    `aria-allowed-attr`, crítico) e o campo não dizia qual resultado estava ativo;
//  - os 7 filtros abriam um `listbox` sem nome, com o "Limpar" (botão comum) dentro dele, e o
//    multi-escolha (Tags) sem `aria-multiselectable`;
//  - o rodapé da gaveta dizia "1 pendência" para TODO cliente (texto fixo, sem cálculo);
//  - a situação na busca rápida usava sky/stone crus e um avatar cinza diferente da lista.
//
// axe em jsdom confere ARIA e estrutura, não contraste (color-contrast desligado de propósito;
// o contraste é medido no browser, tests/Browser/Cliente/ClienteIndexBrowserTest.php).
// Dados fictícios, sem documento real. Nenhuma chave de recurso é ligada aqui.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/cliente-index-a11y-forma.test.tsx

import { afterEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import axe from 'axe-core';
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

const linha = (id: number, name: string, extra: Record<string, unknown> = {}) => ({
  id, name, tax_number_masked: '***.***.***-**', contact_id: null, mobile: null,
  total_os: 0, os_abertas: 0, os_atrasadas: 0, valor_aberto: 0, status: 'active' as const,
  last_os_at: null, tipo: 'PF' as const, cidade: 'Cidade Teste', uf: 'SC', ...extra,
});

const props = {
  activeType: 'customer' as const,
  kpis: { total: 2, com_os_aberta: 0, com_atraso: 0, com_saldo: 0, vips: 0, sem_compra_90d: 0, novos_mes: 0, valor_total_aberto: 0 },
  tab_counts: { all: 2, customer: 2, supplier: 0, employee: 0, representative: 0, other: 0 },
  customers: {
    data: [linha(11, 'Ana Teste'), linha(12, 'Bruno Exemplo', { status: 'idle' })],
    meta: { current_page: 1, last_page: 1, per_page: 25, total: 2, from: 1, to: 2, sort: 'recent' as const, dir: 'desc' as const },
  },
  permissions: { create: true, view: true, import: true, delete: true, update: true, view_all: true },
};

const violacoes = async () => {
  const r = await axe.run(document.body, {
    resultTypes: ['violations'],
    rules: { 'color-contrast': { enabled: false } },
  });
  return r.violations.map((v) => `${v.id} (${v.nodes.length}x)`);
};

const montar = () => render(<main><ClienteIndex {...(props as never)} /></main>);

afterEach(() => {
  cleanup();
  window.localStorage.clear();
  vi.unstubAllGlobals();
});

describe('Lista de clientes · acessibilidade', () => {
  it('UC-CIDX-53 · a lista e cada filtro aberto passam no axe sem violação', async () => {
    montar();
    expect(await violacoes(), 'lista').toEqual([]);

    for (const nome of ['Status', 'Tipo', 'UF', 'Tags', 'Sem compra há', 'Saldo']) {
      const botao = screen.getAllByRole('button').find((b) => b.getAttribute('aria-haspopup') === 'listbox' && b.textContent?.startsWith(nome));
      expect(botao, `filtro ${nome}`).toBeTruthy();
      fireEvent.click(botao!);
      const lista = screen.getByRole('listbox');
      expect(lista.getAttribute('aria-label'), `nome do filtro ${nome}`).toBe(nome);
      expect(await violacoes(), `filtro ${nome} aberto`).toEqual([]);
      fireEvent.keyDown(document, { key: 'Escape' });
    }
  });

  it('UC-CIDX-53 · filtro de várias escolhas (Tags) se anuncia como tal, e o "Limpar" fica fora da lista', async () => {
    montar();
    const tags = screen.getAllByRole('button').find((b) => b.getAttribute('aria-haspopup') === 'listbox' && b.textContent?.startsWith('Tags'))!;
    fireEvent.click(tags);
    fireEvent.click(within(screen.getByRole('listbox')).getAllByRole('option')[0]);
    const lista = screen.getByRole('listbox');
    expect(lista.getAttribute('aria-multiselectable')).toBe('true');
    const limpar = screen.getByRole('button', { name: 'Limpar tudo' });
    expect(lista.contains(limpar)).toBe(false);
    expect(await violacoes(), 'Tags com escolha').toEqual([]);
  });

  it('UC-CIDX-53 · a busca rápida (⌘K) é uma caixa de combinação: setas mudam a opção ativa e o axe passa', async () => {
    montar();
    act(() => { fireEvent.keyDown(document, { key: 'k', ctrlKey: true }); });
    const campo = await screen.findByRole('combobox', { name: 'Termo de busca' });
    const opcoes = within(screen.getByRole('listbox', { name: 'Resultados da busca rápida' })).getAllByRole('option');
    expect(opcoes.length).toBe(5); // 2 clientes + 3 ações
    expect(campo.getAttribute('aria-activedescendant')).toBe(opcoes[0].id);
    expect(opcoes[0].getAttribute('aria-selected')).toBe('true');

    fireEvent.keyDown(campo, { key: 'ArrowDown' });
    expect(campo.getAttribute('aria-activedescendant')).toBe(opcoes[1].id);
    expect(opcoes[1].getAttribute('aria-selected')).toBe('true');
    expect(opcoes[0].getAttribute('aria-selected')).toBe('false');

    expect(await violacoes(), 'busca rápida aberta').toEqual([]);
  });

  it('UC-CIDX-53 · a situação na busca rápida usa os tokens do DS e o avatar é o mesmo da lista', async () => {
    montar();
    act(() => { fireEvent.keyDown(document, { key: 'k', ctrlKey: true }); });
    const lista = await screen.findByRole('listbox', { name: 'Resultados da busca rápida' });
    const ativo = within(lista).getByText('Ativo');
    expect(ativo.className).toContain('bg-info-soft');
    expect(ativo.className).not.toMatch(/sky-|stone-/);
    const semOs = within(lista).getByText('Sem OS');
    expect(semOs.className).toContain('bg-muted');
    expect(semOs.className).not.toMatch(/stone-/);
    // O avatar da lista é redondo, de cor sólida (protótipo); o cinza quadrado antigo saiu.
    expect(lista.querySelector('.from-stone-100')).toBeNull();
    expect(lista.querySelector('.rounded-full[aria-hidden="true"]')).not.toBeNull();
  });
});

describe('Gaveta do cliente · rodapé sem número inventado', () => {
  it('UC-CIDX-53 · o rodapé não afirma "1 pendência" para todo cliente', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('{}', { status: 200, headers: { 'Content-Type': 'application/json' } })));
    montar();
    fireEvent.click(screen.getByText('Ana Teste'));
    await screen.findByRole('tablist', { name: 'Tabs do cliente' });
    expect(screen.queryByText(/pendência/)).toBeNull();
  });
});

// A gaveta é onde a ficha abre em produção (`/cliente/{id}` responde 302 para `?contact_id=`).
// Cada aba do cadastro e cada sub-aba de Operações passa no axe. O servidor responde vazio: lista
// vazia para as rotas de lista, objeto vazio para o resto; nenhuma chave de recurso é ligada.
describe('Gaveta do cliente · abas e sub-abas no axe', () => {
  const respostaVazia = (url: string) => {
    // Pessoas devolve lista; o resto, um paginador vazio (o formato das rotas -json de venda/pagamento).
    const corpo = /pessoas-json/.test(url) ? [] : { data: [], current_page: 1, last_page: 1, per_page: 25, total: 0 };
    return new Response(JSON.stringify(corpo), { status: 200, headers: { 'Content-Type': 'application/json' } });
  };

  it('UC-CIDX-53 · as 6 abas e as 8 sub-abas de Operações passam no axe sem violação', async () => {
    vi.stubGlobal('fetch', vi.fn((u: RequestInfo | URL) => Promise.resolve(respostaVazia(String(u)))));
    montar();
    fireEvent.click(screen.getByText('Ana Teste'));
    const abas = await screen.findByRole('tablist', { name: 'Tabs do cliente' });

    for (const aba of ['Identificação', 'Contato', 'Endereço', 'Comercial', 'Classificação', 'Operações']) {
      await act(async () => { fireEvent.click(within(abas).getByRole('tab', { name: aba })); });
      expect(await violacoes(), `aba ${aba}`).toEqual([]);
    }

    const subAbas = screen.getByRole('tablist', { name: 'Sub-abas operacionais' });
    for (const sub of ['Extrato', 'Vendas', 'Pagamentos', 'Documentos', 'Pessoas', 'Assinaturas', 'Pontos', 'Auditoria']) {
      await act(async () => { fireEvent.click(within(subAbas).getByRole('tab', { name: sub })); });
      expect(await violacoes(), `Operações › ${sub}`).toEqual([]);
    }
  });
});
