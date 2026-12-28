/**
 * Sidebar — PLATAFORMA com 8 itens e sem submenu (UC-SB-16).
 *
 * [W] 2026-12-22: "o submenu Super admin não preciso mais? os itens podem ficar no nivel
 * primario" + "Visão geral deve ir para primeiro item". Antes (2026-11-19) tudo abria
 * dentro de um submenu "Super Admin".
 *
 * Rótulos escritos à mão de propósito (§5 2026-06-05).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { shell: { sidebar_counts: null, shortcuts: null } } }),
  router: { reload: vi.fn(), get: vi.fn() },
}));

import { SidebarMenu } from '@/Components/cockpit/Sidebar';
import { abrirSuperadmin, type ShellMenuItem } from '@/Components/cockpit/shared';

// Como o backend publica: o item traz as telas com a área de cada uma, e os itens de
// admin chegam soltos, na ordem de registro dos módulos.
const tela = (area: string, label: string, href: string) => ({ key: href, area, label, href });
const MENU: ShellMenuItem[] = [
  { label: 'Visão geral', href: '/home', group: 'landing' },
  { label: 'Backup', href: 'https://oimpresso.com/backup' },
  { label: 'Módulos', href: 'https://oimpresso.com/modulos' },
  { label: 'CMS', href: '/cms/cms-page?type=page', ghosts: [
    { key: 'p', label: 'Páginas', href: '/cms/cms-page' },
    { key: 's', label: 'Configurações do site', href: '/cms/site-details' },
  ] },
  { label: 'Conector', href: '/#', children: [{ label: 'Clientes', href: '/connector/client' }] },
  { label: 'Office Impresso', href: '/officeimpresso/computadores', ghosts: [
    { key: 'e', label: 'Empresas', href: '/officeimpresso/businessall' },
  ] },
  { label: 'Chamados', href: '/voz-do-cliente', group: 'plataforma', pendentes: 3 },
  { label: 'Equipe', href: '/forja/trabalho', group: 'plataforma', ghosts: [
    { key: 'lista', label: 'Lista', href: '/forja/trabalho' },
    { key: 'planejamento', label: 'Planejamento', href: '/forja/roadmap-gantt' },
  ] },
  { label: 'Super Admin', href: '/superadmin', group: 'plataforma', ghosts: [
    tela('Visão geral', 'Visão geral', '/superadmin'),
    tela('Clientes', 'Clientes', '/superadmin/business'),
    tela('Clientes', 'Pacotes', '/superadmin/packages'),
    tela('Associações e clínicas', 'Indicações', '/clinica-plataforma/indicacoes'),
    tela('Manutenção', 'Módulos', '/modulos'),
    tela('Manutenção', 'Backup', '/backup'),
    tela('Manutenção', 'Conector', '/connector/client'),
    tela('Manutenção', 'Saúde do sistema', '/forja/saude'),
  ] },
];

const ROTULOS = ['Visão geral', 'Clientes', 'Chamados', 'Equipe', 'Office Impresso', 'Site', 'Associações e clínicas', 'Manutenção'];

function plataforma(menu: ShellMenuItem[]) {
  render(<SidebarMenu items={menu} />);
  const grupo = screen.getByText('PLATAFORMA').closest('.sb-group')!;
  if (!grupo.querySelector('a.sb-item')) fireEvent.click(screen.getByText('PLATAFORMA'));
  return grupo;
}
const itens = (g: Element) => [...g.querySelectorAll<HTMLAnchorElement>('a.sb-item')];
const rotulo = (a: Element) => a.querySelector('.label')?.textContent;
const marcados = (g: Element) => itens(g).filter((a) => a.getAttribute('aria-current') === 'page').map(rotulo);

beforeEach(() => {
  localStorage.clear();
  window.history.replaceState(null, '', '/');
});
afterEach(cleanup);

describe('UC-SB-16 · PLATAFORMA com 8 itens, sem submenu', () => {
  it('mostra os 8 itens na ordem, com Visão geral em primeiro', () => {
    const links = itens(plataforma(abrirSuperadmin(MENU).menu));
    expect(links.map(rotulo)).toEqual(ROTULOS);
    expect(links[0]!.getAttribute('href')).toBe('/superadmin');
    expect(screen.queryByText('Super Admin')).toBeNull();
  });

  // Uma tela de cada item, inclusive as que só se alcançam por aba.
  it.each([
    ['/superadmin', 'Visão geral'],
    ['/superadmin/packages', 'Clientes'],
    ['/voz-do-cliente', 'Chamados'],
    ['/forja/trabalho', 'Equipe'],
    ['/forja/roadmap-gantt', 'Equipe'],
    ['/forja/aprovacoes', 'Equipe'],
    ['/forja/saude', 'Manutenção'],
    ['/officeimpresso/businessall', 'Office Impresso'],
    ['/cms/site-details', 'Site'],
    ['/clinica-plataforma/indicacoes', 'Associações e clínicas'],
    ['/connector/client', 'Manutenção'],
    ['/backup', 'Manutenção'],
  ])('em %s marca só %s e não abre linhas embaixo', (rota, esperado) => {
    window.history.replaceState(null, '', rota);
    const grupo = plataforma(abrirSuperadmin(MENU).menu);
    expect(marcados(grupo)).toEqual([esperado]);
    expect(itens(grupo)).toHaveLength(ROTULOS.length);
  });

  it('nenhum item sobra para a cascata do avatar', () => {
    expect(abrirSuperadmin(MENU).avulsos).toEqual([]);
  });

  it('sem o item Super Admin, os itens de admin seguem na cascata do avatar', () => {
    const { menu, avulsos } = abrirSuperadmin(MENU.filter((i) => i.label !== 'Super Admin'));
    expect(avulsos.map((i) => i.label)).toEqual(['Backup', 'Módulos', 'CMS', 'Conector', 'Office Impresso']);
    expect(itens(plataforma(menu)).map(rotulo)).toEqual(['Chamados', 'Equipe']);
  });

  it('UC-VOZ-18 · só Chamados mostra número, e zero não mostra nada', () => {
    const numeros = (g: Element) => itens(g).map((a) => a.querySelector('.badge')?.textContent).filter(Boolean);
    expect(numeros(plataforma(abrirSuperadmin(MENU).menu))).toEqual(['3']);
    cleanup();
    const semPendente = MENU.map((i) => (i.label === 'Chamados' ? { ...i, pendentes: undefined } : i));
    expect(numeros(plataforma(abrirSuperadmin(semPendente).menu))).toEqual([]);
  });
});
