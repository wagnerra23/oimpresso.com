/**
 * Filtros e tabela de /fiscal/nfe e /fiscal: o que o teste de 2027-01-01 em produção achou quebrado.
 *
 * @covers-us UC-FCKP-34 UC-FCKP-35 UC-FNFE-155 UC-FNFE-156 UC-FNFE-157 UC-FNFE-158 UC-FNFE-159 UC-FNFE-160
 *
 * Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml) e `fiscal-teclado-gate.yml`.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import type { ComponentProps, ReactNode } from 'react';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: {} }),
  Head: () => null,
  Link: ({ children }: { children: ReactNode }) => <a href="#">{children}</a>,
  Deferred: ({ children }: { children: ReactNode }) => children,
  router: { visit: (...a: unknown[]) => visit(...a), get: vi.fn(), post: vi.fn() },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));

import Cockpit from '@/Pages/Fiscal/Cockpit';
import Nfe from '@/Pages/Fiscal/Nfe';

const nota = (id: number, dest: string) => ({
  id, num: 8500 + id, serie: 1, modelo: 55, key: '4226' + '0'.repeat(40), status: 'autorizada', cstat: 100, motivo: null,
  value: 10, emittedAtIso: '2026-12-18T10:00:00-03:00', when: '18/12 10:00', transactionId: 900 + id, dest,
  cnpj: null, cpf: null, uf: 'SC', items: 1, cancelavel: false,
});

const nfe = (filtros: Record<string, string> = {}) => render(<Nfe {...({
  filters: { search: '', status: 'todas', tab: 'todos', cliente: '', por_pagina: '50', ...filtros },
  counts: { total: 21, nfe: 14, nfce: 7, autorizadas: 1, rejeitadas: 8, processando: 0, canceladas: 3, inutilizadas: 12, cancelaveis: 0 },
  sefazCodes: {},
  rows: { data: [nota(1, 'Cliente Um'), nota(2, 'Cliente Dois')], meta: { current_page: 1, last_page: 1, total: 2, per_page: 50 } },
} as unknown as ComponentProps<typeof Nfe>)} />);

const linha = (num: string, cliente: string, doc: string) => ({
  id: `nfe-${num}`, tipo: 'NF-e', kind: 'nfe', modelo: 55, num, serie: '1', when: '02/09 10:00', cliente, doc, uf: 'SC', venda: null, ref: null,
  keyOrCode: null, status: 100, statusKind: 'sefaz', situacao: 'autorizada', prazoCancel: null, prazoCce: null, value: 10, rejMsg: null,
});

const painel = (mais: object = {}) => render(<Cockpit {...({
  kpis: { mes: '2027-01', emitidas: 0, autorizadas: 0, autorizadasPct: 0, rejeitadas: 0, faturamentoFiscal: 0, dfeAguardando: 0, certificadoValidadeDias: 90 },
  sparklines: { emitidas: [0], autorizadas: [0], rejeitadas: [0], faturamento: [0] }, alerts: [],
  notas: [linha('101', 'Gráfica Exemplo', '11222333000181'), linha('102', 'Maria Exemplo', '12345678909')], // pii-allowlist: documento sintético de teste
  savedViewCounts: { todas: 2, resolver: 8, janela24: 0, processando: 0, nfse: 0, nfce: 0 },
  sefazStatus: { uf: 'SC', operacional: true, label: 'SEFAZ-SC' }, ...mais,
} as unknown as ComponentProps<typeof Cockpit>)} />);

const numerosDoPainel = () => [...document.querySelectorAll('.fx-table tbody tr')].map((tr) => tr.querySelector('.num b')?.textContent);
const chip = (nome: RegExp) => within(screen.getByRole('group', { name: 'Visões salvas' })).getByRole('button', { name: nome });
const pedido = (i = 0) => visit.mock.calls[i][1];

beforeEach(() => visit.mockClear());
afterEach(() => vi.useRealTimers());

describe('UC-FCKP-34 · a busca do Painel acha pelo cliente', () => {
  it('pelo nome e pelo CPF ou CNPJ, com ou sem pontuação', () => {
    painel();
    const busca = screen.getByLabelText('Buscar notas por número, cliente, CNPJ ou chave');
    const buscar = (v: string) => { fireEvent.change(busca, { target: { value: v } }); return numerosDoPainel(); };
    expect(buscar('maria')).toEqual(['102']);
    expect(buscar('11.222.333/0001-81')).toEqual(['101']); // pii-allowlist: documento sintético de teste
    expect(buscar('45678909')).toEqual(['102']);
  });
});

describe('UC-FCKP-35 · o topo do Painel conta o mesmo que "Pra resolver hoje"', () => {
  it('mês sem nota e 8 recusadas de antes: o topo diz 8', () => {
    painel({ nfeEmAberto: 8 });
    expect(document.body.textContent).toContain('8 requerem ação');
  });
});

describe('UC-FNFE-155 · Enter num filtro é do filtro, não da lista', () => {
  it.each([
    ['chip', () => chip(/Pra resolver hoje/)],
    ['caixa de situação', () => screen.getByRole('combobox', { name: 'Filtrar por situação' })],
    ['caixa de tipo', () => screen.getByRole('combobox', { name: 'Filtrar por tipo' })],
  ])('%s: o Enter não é engolido e nenhuma nota abre', (_nome, alvo) => {
    nfe();
    const el = alvo();
    act(() => el.focus());
    fireEvent.keyDown(el, { key: 'Enter' });
    expect(document.querySelector('.fx-drawer')).toBeNull();
  });

  it('no chip o navegador ainda recebe o Enter, que vira clique', () => {
    nfe();
    expect(fireEvent.keyDown(chip(/Pra resolver hoje/), { key: 'Enter' })).toBe(true);
  });

  it('escolher a opção com Enter filtra e não abre nota', () => {
    nfe();
    fireEvent.keyDown(screen.getByRole('combobox', { name: 'Filtrar por tipo' }), { key: 'ArrowDown' });
    const opcao = screen.getByRole('option', { name: 'NF-e · 14' });
    act(() => opcao.focus());
    fireEvent.keyDown(opcao, { key: 'Enter' });
    expect(pedido().data).toMatchObject({ tab: 'saida_nfe' });
    expect(document.querySelector('.fx-drawer')).toBeNull();
  });

  it('fora dos filtros o Enter segue abrindo a nota do cursor', () => {
    nfe();
    fireEvent.keyDown(window, { key: 'Enter' });
    expect(document.querySelector('.fx-drawer')).not.toBeNull();
  });
});

describe('UC-FNFE-156 · trocar o filtro limpa a seleção', () => {
  it('a nota marcada não fica no lote quando a lista muda', () => {
    nfe();
    fireEvent.click(screen.getByLabelText('Selecionar todas'));
    expect(screen.getByRole('region', { name: 'Ações em lote' }).textContent).toContain('2 notas selecionadas');
    fireEvent.click(chip(/Pra resolver hoje/));
    expect(screen.queryByRole('region', { name: 'Ações em lote' })).toBeNull();
  });
});

describe('UC-FNFE-157 · a visão salva limpa o cliente filtrado', () => {
  it('"Todas" pede a lista inteira, sem o cliente', () => {
    nfe({ cliente: 'Cliente Um' });
    fireEvent.click(chip(/^Todas/));
    expect(pedido().data).toMatchObject({ cliente: '', search: '', tab: 'todos', status: 'todas' });
    expect(document.querySelector('[data-contract="filtro-cliente"]')).toBeNull();
  });
});

describe('UC-FNFE-158 · a lista acompanha a busca', () => {
  const campo = () => screen.getByLabelText(/Buscar notas por número/);

  it('digitar pede uma vez só, com o texto final, sem encher o Voltar', () => {
    vi.useFakeTimers();
    nfe({ status: 'rejeitadas' });
    for (const v of ['E', 'El', 'Eliana']) fireEvent.change(campo(), { target: { value: v } });
    expect(visit).not.toHaveBeenCalled();
    act(() => { vi.advanceTimersByTime(1000); });
    expect(visit).toHaveBeenCalledTimes(1);
    expect(pedido().data).toMatchObject({ search: 'Eliana', status: 'rejeitadas' });
    expect(pedido().replace).toBe(true);
  });

  it('apagar o texto traz a lista de volta, sem Enter', () => {
    vi.useFakeTimers();
    nfe({ search: 'Eliana' });
    fireEvent.change(campo(), { target: { value: '' } });
    act(() => { vi.advanceTimersByTime(1000); });
    expect(pedido().data).toMatchObject({ search: '' });
  });

  it('Enter pede na hora, e a espera não pede de novo', () => {
    vi.useFakeTimers();
    nfe();
    fireEvent.change(campo(), { target: { value: 'Eliana' } });
    fireEvent.keyDown(campo(), { key: 'Enter' });
    act(() => { vi.advanceTimersByTime(1000); });
    expect(visit).toHaveBeenCalledTimes(1);
    expect(pedido().data).toMatchObject({ search: 'Eliana' });
  });
});

describe('UC-FNFE-159 · toda situação da lista tem opção na caixa', () => {
  it.each([['Canceladas · 3', 'canceladas'], ['Substituídas e inutilizadas · 12', 'inutilizadas']])('%s', (rotulo, status) => {
    nfe();
    fireEvent.keyDown(screen.getByRole('combobox', { name: 'Filtrar por situação' }), { key: 'ArrowDown' });
    const opcao = screen.getByRole('option', { name: rotulo });
    act(() => opcao.focus());
    fireEvent.keyDown(opcao, { key: 'Enter' });
    expect(pedido().data).toMatchObject({ status });
  });
});

describe('UC-FNFE-160 · a tabela rola quando a tela é estreita', () => {
  // O jsdom não mede largura: o que se prova é o valor que a cascata do CSS real entrega à caixa da
  // tabela. A medida em pixels, por largura de tela, é do navegador e fica no PR.
  it.each([['NF-e e NFC-e', () => nfe()], ['Notas fiscais', () => painel()]])('%s: overflow-x auto', (_nome, abrir) => {
    const estilo = document.createElement('style');
    estilo.textContent = readFileSync(resolve(process.cwd(), 'resources/css/fiscal-cockpit.css'), 'utf8');
    document.head.append(estilo);
    try {
      abrir();
      expect(getComputedStyle(document.querySelector('.fx-cockpit-notas') as Element).overflowX).toBe('auto');
    } finally {
      estilo.remove();
    }
  });
});
