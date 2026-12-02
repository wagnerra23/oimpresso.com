/**
 * Sidebar — grupos SAÚDE e ASSOCIAÇÃO (key `rede`; rótulo da ADR 0469) (lote S1, [W] 2026-12-01 · ADR 0462, emenda à ADR 0180).
 *
 * UC-SB-18 · o grupo só aparece quando chega item dele (pacote ativo + permissão — quem decide é
 *            o `modifyAdminMenu` do módulo; sem isso o item nem vem no `shell.menu`).
 * UC-SB-19 · cada profissional vê só o item que recebeu: o React não inventa entrada.
 * UC-SB-20 · o grupo vem do `group` que o DataController declara; SAÚDE e ASSOCIAÇÃO ficam logo após
 *            COMERCIAL, e o Fisio não aparece mais em COMERCIAL.
 *
 * Medido no RENDER (não na constante), como `sidebar-plataforma-forja.test.tsx`: grupo declarado,
 * `findGroupKey` e `hasVisibleItem` são três camadas e qualquer uma pode quebrar sozinha.
 * Rótulos escritos à mão de propósito (§5 2026-06-05).
 */
import { describe, expect, it, vi, beforeEach } from 'vitest';
import { render } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { shell: { sidebar_counts: null, shortcuts: null } } }),
  router: { reload: vi.fn(), get: vi.fn() },
}));

import { SidebarMenu } from '@/Components/cockpit/Sidebar';
import type { ShellMenuItem } from '@/Components/cockpit/shared';

/** Empresa sem nenhum pacote de Saúde/Rede. */
const BASE: ShellMenuItem[] = [
  { label: 'Visão geral', href: '/home', group: 'landing' },
  { label: 'Clientes', href: '/contacts?type=customer', group: 'cadastro' },
  { label: 'Vendas', href: '/sells' },
  { label: 'Caixa', href: '/cash-register' },
  { label: 'Auditoria', href: '/auditoria', group: 'sistema' },
];

/** O que os DataControllers publicam com pacote ativo e permissão. */
const FISIO: ShellMenuItem = { label: 'Fisioterapia', href: '/fisio', group: 'saude' };
const ASSOCIACOES: ShellMenuItem = {
  label: 'Associações', group: 'rede',
  children: [{ label: 'Associações', href: '/associacoes/lista' }, { label: 'Painel', href: '/associacoes' }],
};
const CAPTACAO: ShellMenuItem = {
  label: 'Captação', group: 'rede',
  children: [{ label: 'Projetos', href: '/captacao/projetos' }],
};

const cabecalhos = (): string[] =>
  Array.from(document.querySelectorAll('.sb-group-h .sb-group-l')).map((el) => el.textContent?.trim() ?? '');

const blocoDoGrupo = (rotulo: string): HTMLElement | null => {
  const h = Array.from(document.querySelectorAll<HTMLElement>('.sb-group-h')).find(
    (b) => b.querySelector('.sb-group-l')?.textContent?.trim() === rotulo,
  );
  return (h?.closest('.sb-group') as HTMLElement | null) ?? null;
};

beforeEach(() => {
  localStorage.clear();
});

describe('Sidebar · grupos SAÚDE e ASSOCIAÇÃO (ADR 0462 · ADR 0469)', () => {
  it('UC-SB-18 · sem pacote de Saúde/Rede, os grupos não aparecem', () => {
    render(<SidebarMenu items={BASE} />);
    expect(cabecalhos()).not.toContain('SAÚDE');
    expect(cabecalhos()).not.toContain('ASSOCIAÇÃO');
    // Controle positivo: os grupos da empresa seguem lá.
    expect(cabecalhos()).toContain('COMERCIAL');
  });

  it('UC-SB-18 · UC-SB-20 · com os pacotes, SAÚDE e ASSOCIAÇÃO vêm logo após COMERCIAL', () => {
    render(<SidebarMenu items={[...BASE, FISIO, ASSOCIACOES, CAPTACAO]} />);
    const g = cabecalhos();
    const i = g.indexOf('COMERCIAL');
    expect(i).toBeGreaterThanOrEqual(0);
    expect(g.slice(i, i + 4)).toEqual(['COMERCIAL', 'SAÚDE', 'ASSOCIAÇÃO', 'FINANÇAS']);
  });

  it('UC-SB-20 · o Fisio mora em SAÚDE e saiu de COMERCIAL', () => {
    render(<SidebarMenu items={[...BASE, FISIO]} />);
    expect(blocoDoGrupo('SAÚDE')?.textContent).toContain('Fisio');
    expect(blocoDoGrupo('COMERCIAL')?.textContent).not.toContain('Fisio');
  });

  it('UC-SB-20 · Associações e Captação moram em ASSOCIAÇÃO (key rede)', () => {
    render(<SidebarMenu items={[...BASE, ASSOCIACOES, CAPTACAO]} />);
    const rede = blocoDoGrupo('ASSOCIAÇÃO')?.textContent ?? '';
    expect(rede).toContain('Associações');
    expect(rede).toContain('Captação');
    expect(cabecalhos()).not.toContain('SAÚDE');
  });

  it('UC-SB-19 · profissional só com o Fisio liberado não vê ASSOCIAÇÃO nem itens de outros módulos', () => {
    render(<SidebarMenu items={[...BASE, FISIO]} />);
    expect(cabecalhos()).toContain('SAÚDE');
    expect(cabecalhos()).not.toContain('ASSOCIAÇÃO');
    expect(document.body.textContent).not.toContain('Captação');
  });

  it('UC-SB-20 · Linha de cuidado sem `group` (PR #11706) cai em SAÚDE pelo rótulo, antes do Fisio', () => {
    render(<SidebarMenu items={[...BASE, FISIO, { label: 'Linha de cuidado', href: '/linha-cuidado' }]} />);
    const saude = blocoDoGrupo('SAÚDE')!;
    const rotulos = Array.from(saude.querySelectorAll('a')).map((a) => a.textContent?.trim());
    expect(rotulos.indexOf('Linha de cuidado')).toBeGreaterThanOrEqual(0);
    expect(rotulos.indexOf('Linha de cuidado')).toBeLessThan(rotulos.indexOf('Fisioterapia'));
  });
});