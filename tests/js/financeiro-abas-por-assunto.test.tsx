/**
 * Abas do Financeiro por assunto (ADR 0493, [W] 2026-12-10).
 *
 * Renderiza o `FinanceiroAbas` de produção com o menu que o servidor manda pra quem tem todas as
 * permissões. Confere o que a pessoa vê: as abas do assunto da tela, o botão "Configurar" só no
 * Financeiro e nenhuma barra no Caixa. O mock cobre só o `@inertiajs/react` (usePage/Link).
 */
import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';

const g = (key: string, label = key) => ({ key, label, href: `/${key}` });
const menu = [
  { label: 'Caixa', group: 'financas', ghosts: [g('caixa', 'Caixa')] },
  { label: 'Financeiro', group: 'financas', ghosts: [
    'unificado', 'cobranca', 'fluxo', 'dre', 'relatorios', 'impostos', 'exportacao-contabil',
    'plano-contas', 'categorias', 'gateway', 'contador',
  ].map((k) => g(k)) },
  { label: 'Banco', group: 'financas', ghosts: ['extrato', 'conciliacao', 'contas-bancarias'].map((k) => g(k)) },
];

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children, ...rest }: any) => <a href={href} {...rest}>{children}</a>,
  usePage: () => ({ props: { shell: { menu } } }),
  router: { visit: vi.fn() },
}));

import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';

afterEach(cleanup);

// As abas visíveis (role=tab); o resto vai pro `⋯`.
const rotulos = () => screen.queryAllByRole('tab').map((a) => a.textContent?.trim());

describe('FinanceiroAbas — abas por assunto', () => {
  it('no Financeiro: as abas de operar e analisar, sem banco nem configuração', () => {
    render(<FinanceiroAbas active="fluxo" />);
    const abas = rotulos();
    expect(abas).toEqual(expect.arrayContaining(['Lançamentos', 'Cobrança', 'Relatórios']));
    for (const fora of ['Extrato', 'Conciliação', 'Plano de contas', 'Contador', 'Caixa', 'Fluxo de caixa', 'DRE']) {
      expect(abas).not.toContain(fora);
    }
    expect(screen.getByRole('button', { name: /Configurar/ })).toBeTruthy();
  });

  // ADR 0494: Fluxo de caixa, DRE e Resumo do período viraram a aba "Relatórios", com uma segunda linha.
  it('em DRE: a aba Relatórios marcada e a segunda linha com as três telas', () => {
    render(<FinanceiroAbas active="dre" />);
    const rel = screen.getAllByRole('tab').find((a) => a.textContent?.trim() === 'Relatórios');
    expect(rel?.getAttribute('aria-selected')).toBe('true');
    const nav = screen.getByRole('navigation', { name: 'Telas de Relatórios' });
    const links = Array.from(nav.querySelectorAll('a'));
    expect(links.map((a) => a.textContent)).toEqual(['Fluxo de caixa', 'DRE', 'Resumo do período']);
    expect(links.find((a) => a.textContent === 'DRE')?.getAttribute('aria-current')).toBe('page');
  });

  it('fora de grupo: sem segunda linha', () => {
    render(<FinanceiroAbas active="unificado" />);
    expect(screen.queryByRole('navigation', { name: /Telas de/ })).toBeNull();
  });

  it('no Banco: Extrato, Conciliação e Contas bancárias, sem o Configurar', () => {
    render(<FinanceiroAbas active="conciliacao" />);
    expect(rotulos()).toEqual(['Extrato', 'Conciliação', 'Contas bancárias']);
    expect(screen.queryByRole('button', { name: /Configurar/ })).toBeNull();
  });

  it('no Caixa: nenhuma barra', () => {
    const { container } = render(<FinanceiroAbas active="caixa" />);
    expect(container.innerHTML).toBe('');
  });

  it('numa tela de configuração: o Configurar fica marcado', () => {
    render(<FinanceiroAbas active="plano-contas" />);
    expect(screen.getByRole('button', { name: /Configurar/ }).getAttribute('aria-current')).toBe('page');
  });
});
