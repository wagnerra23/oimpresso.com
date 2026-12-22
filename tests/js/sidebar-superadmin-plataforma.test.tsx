/**
 * Sidebar — as telas do "Super Admin" são itens do grupo PLATAFORMA (UC-SB-16).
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

// Como o backend publica: o item traz as telas do módulo como ghosts, e os itens de
// admin chegam soltos, na ordem de registro dos módulos.
const MENU: ShellMenuItem[] = [
  { label: 'Visão geral', href: '/home', group: 'landing' },
  { label: 'Backup', href: 'https://oimpresso.com/backup' },
  { label: 'Módulos', href: 'https://oimpresso.com/modulos' },
  { label: 'Plataforma', href: '/plataforma', group: 'plataforma' },
  { label: 'CMS', href: '/cms/cms-page?type=page', ghosts: [{ key: 'p', label: 'Páginas', href: '/cms/cms-page' }] },
  { label: 'Conector', href: '/#', children: [{ label: 'Clientes', href: '/connector/client' }] },
  { label: 'Office Impresso', href: '/officeimpresso/computadores' },
  { label: 'Forja', href: '/forja', group: 'plataforma' },
  { label: 'Super Admin', href: '/superadmin', group: 'plataforma', ghosts: [
    { key: 'visao', label: 'Visão geral', href: '/superadmin' },
    { key: 'negocios', label: 'Clientes', href: '/superadmin/business' },
    { key: 'modulos', label: 'Módulos', href: '/modulos' },
    { key: 'backup', label: 'Backup', href: '/backup' },
  ] },
];

const ROTULOS = ['Visão geral', 'Clientes', 'Módulos', 'Backup', 'CMS', 'Conector', 'Office Impresso', 'Forja', 'Plataforma'];

/** Abre PLATAFORMA (nasce fechado, salvo com a tela ativa nele) e devolve os links do grupo. */
function linksDaPlataforma(menu: ShellMenuItem[]) {
  render(<SidebarMenu items={menu} />);
  const grupo = screen.getByText('PLATAFORMA').closest('.sb-group')!;
  if (!grupo.querySelector('a.sb-item')) fireEvent.click(screen.getByText('PLATAFORMA'));
  return [...grupo.querySelectorAll<HTMLAnchorElement>('a.sb-item:not(.sb-ghost)')];
}
const rotulo = (a: Element) => a.querySelector('.label')?.textContent;

beforeEach(() => {
  localStorage.clear();
  window.history.replaceState(null, '', '/');
});
afterEach(cleanup);

describe('UC-SB-16 · telas do Super Admin no nível primário', () => {
  it('mostra um item por tela, com Visão geral em primeiro e sem a linha "Super Admin"', () => {
    const links = linksDaPlataforma(abrirSuperadmin(MENU).menu);
    expect(links.map(rotulo)).toEqual(ROTULOS);
    expect(links[0].getAttribute('href')).toBe('/superadmin');
    expect(screen.queryByText('Super Admin')).toBeNull();
  });

  it('Conector (dropdown sem link próprio) leva ao filho', () => {
    const conector = abrirSuperadmin(MENU).menu.find((i) => i.label === 'Conector')!;
    expect(conector.href).toBe('/connector/client');
    expect(conector.children).toBeUndefined();
  });

  it('em /superadmin/business só Clientes fica marcado, não a Visão geral', () => {
    window.history.replaceState(null, '', '/superadmin/business');
    const links = linksDaPlataforma(abrirSuperadmin(MENU).menu);
    expect(links.filter((a) => a.getAttribute('aria-current') === 'page').map(rotulo)).toEqual(['Clientes']);
  });

  it('nenhum item sobra para a cascata do avatar', () => {
    expect(abrirSuperadmin(MENU).avulsos).toEqual([]);
  });

  it('sem o item Super Admin, os itens de admin seguem na cascata do avatar', () => {
    const semPai = MENU.filter((i) => i.label !== 'Super Admin');
    const { menu, avulsos } = abrirSuperadmin(semPai);
    expect(avulsos.map((i) => i.label)).toEqual(['Backup', 'Módulos', 'CMS', 'Conector', 'Office Impresso']);
    expect(linksDaPlataforma(menu).map(rotulo)).toEqual(['Forja', 'Plataforma']);
  });
});
