/** UC-SHELL-44 — a barra do Fiscal mostra em vermelho o que espera a pessoa, em qualquer tela do lugar. */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children, ...p }: { href: string; children: ReactNode }) => <a href={href} {...p}>{children}</a>,
  router: { visit: vi.fn() },
}));

import BarraDoLugar from '@/Components/cockpit/menu-por-ramo/BarraDoLugar';
import { ondeEstou, type MenuNovo } from '@/Components/cockpit/menu-por-ramo/menu';

const t = (nome: string, href: string) => ({ nome, href, inertia: true });
const menu: MenuNovo = { topo: [], conta: [], grupos: [{ chave: 'fiscal', nome: 'Fiscal', icone: 'file-text', cor: 175, lugares: [{
  chave: 'fiscal', nome: 'Fiscal', icone: 'file-text', acoes: [], telas: [t('Notas', '/fiscal'), t('Notas recebidas', '/fiscal/dfe'), t('SPED e livros', '/fiscal/sped')],
}] }] };
const barra = (tela: string, p: { esperando?: Record<string, number>; numeros?: Record<string, number> }) => render(<BarraDoLugar onde={ondeEstou(menu, tela)!} {...p} />);
const aba = (nome: RegExp) => screen.getByRole('tab', { name: nome });
const cor = (el: HTMLElement) => el.querySelector<HTMLElement>('.tabular-nums')?.style.backgroundColor;

afterEach(cleanup);

describe('UC-SHELL-44 · número do que espera a pessoa', () => {
  it.each(['/fiscal', '/fiscal/sped', '/fiscal/dfe'])('em %s as duas abas trazem o número em vermelho', (tela) => {
    barra(tela, { esperando: { '/fiscal': 3, '/fiscal/dfe': 1200 } });
    expect(aba(/^Notas\s*3/).textContent).toBe('Notas3 esperando você');
    expect(aba(/^Notas recebidas/).textContent).toBe('Notas recebidas1.200 esperando você');
    expect([cor(aba(/^Notas\s*3/)), cor(aba(/^Notas recebidas/))]).toEqual(['var(--color-destructive-soft)', 'var(--color-destructive-soft)']);
    expect(aba(/^SPED/).textContent).toBe('SPED e livros');
  });

  it('sem nada esperando não há número, e o que a tela informa continua sem vermelho', () => {
    barra('/fiscal', { numeros: { '/fiscal/dfe': 4 } });
    expect(aba(/^Notas$/).textContent).toBe('Notas');
    expect(aba(/^Notas recebidas/).textContent).toBe('Notas recebidas4');
    expect(cor(aba(/^Notas recebidas/))).not.toContain('destructive');
  });
});
