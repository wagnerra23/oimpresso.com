/**
 * Sidebar — Configurações e Gerenciamento de usuários no grupo SISTEMA.
 *
 * [W] 2026-11-04: "o configurações [...] ficou muito escondido" no menu do avatar
 * (rodapé) — "ir para coluna do Sistema". O item vem do dropdown core do
 * AdminSidebarMenu (`__('business.settings')` = "Configurações"), que NÃO declara
 * `group`: chega ao grupo pelo match de label em SIDEBAR_GROUPS.sistema.
 *
 * Render, não leitura de constante: o que importa é o que APARECE no menu.
 * Rótulos escritos à mão de propósito (§5 2026-06-05).
 */
import { describe, expect, it, vi, beforeEach } from 'vitest';
import { render } from '@testing-library/react';

const { acesso } = vi.hoisted(() => ({
  acesso: { documentacao: { interna: true, casos: true } as { interna: boolean; casos: boolean } | null },
}));

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { shell: { sidebar_counts: null, shortcuts: null, documentacao: acesso.documentacao } } }),
  router: { reload: vi.fn(), get: vi.fn() },
}));

import { SidebarMenu } from '@/Components/cockpit/Sidebar';
import { isUserMenuItem, type ShellMenuItem } from '@/Components/cockpit/shared';

const MENU: ShellMenuItem[] = [
  { label: 'Visão geral', href: '/home', group: 'landing' },
  { label: 'Auditoria', href: '/auditoria', group: 'sistema' },
  // Sem `group`, como o core publica hoje.
  { label: 'Configurações', href: '/business/settings' },
  { label: 'Gerenciamento de usuários', href: '/users' },
];

/** Rótulo do grupo dono de um link, subindo até o `.sb-group`. */
const grupoDe = (rotulo: string): string | null => {
  const link = Array.from(document.querySelectorAll('.sb-body a, a')).find(
    (a) => a.textContent?.trim() === rotulo
  );
  const grupo = link?.closest('.sb-group');
  return grupo?.querySelector('.sb-group-l')?.textContent?.trim() ?? null;
};

beforeEach(() => {
  localStorage.clear();
  acesso.documentacao = { interna: true, casos: true };
});

describe('Sidebar · Configurações em SISTEMA', () => {
  it('renderiza Configurações dentro do grupo SISTEMA', () => {
    render(<SidebarMenu items={MENU} />);
    expect(grupoDe('Configurações')).toBe('SISTEMA');
  });

  it('Configurações deixou de ser item do menu do avatar', () => {
    expect(isUserMenuItem('Configurações')).toBe(false);
    expect(isUserMenuItem('Settings')).toBe(false);
  });

  it('Gerenciamento de usuários também fica em SISTEMA, fora do rodapé', () => {
    expect(isUserMenuItem('Gerenciamento de usuários')).toBe(false);
    render(<SidebarMenu items={MENU} />);
    expect(grupoDe('Gerenciamento de usuários')).toBe('SISTEMA');
  });
});

describe('Rodapé · Casos de uso por tela sob Documentação', () => {
  it('o menu do avatar leva a /documentacao/casos-por-tela, logo abaixo de Documentação', async () => {
    const { fireEvent } = await import('@testing-library/react');
    const { SidebarFooter } = await import('@/Components/cockpit/Sidebar');
    render(
      <SidebarFooter
        nome="Wagner Rocha"
        email="wagner@oimpresso.com.br"
        cargo="Administrador"
        iniciais="WR"
        superadminItems={[]}
        userMenuItems={[]}
      />
    );
    fireEvent.click(document.querySelector('.sb-user-btn') as HTMLElement);

    const hrefs = Array.from(document.querySelectorAll('.user-menu a')).map((a) =>
      a.getAttribute('href')
    );
    const doc = hrefs.indexOf('/documentacao');
    expect(doc).toBeGreaterThanOrEqual(0);
    expect(hrefs[doc + 1]).toBe('/documentacao/casos-por-tela');
  });
});

describe('Rodapé · sem link duplicado pra /documentacao', () => {
  it('só UM item do menu do avatar leva a /documentacao', async () => {
    const { fireEvent } = await import('@testing-library/react');
    const { SidebarFooter } = await import('@/Components/cockpit/Sidebar');
    render(
      <SidebarFooter
        nome="Wagner Rocha"
        email="wagner@oimpresso.com.br"
        cargo="Administrador"
        iniciais="WR"
        superadminItems={[]}
        userMenuItems={[]}
      />
    );
    fireEvent.click(document.querySelector('.sb-user-btn') as HTMLElement);

    const paraDoc = Array.from(document.querySelectorAll('.user-menu a')).filter(
      (a) => a.getAttribute('href') === '/documentacao'
    );
    expect(paraDoc).toHaveLength(1);
  });
});

describe('UC-SB-28 · Rodapé: documentação só para quem pode abrir', () => {
  const linksDaDocumentacao = async () => {
    const { fireEvent } = await import('@testing-library/react');
    const { SidebarFooter } = await import('@/Components/cockpit/Sidebar');
    render(<SidebarFooter nome="Ana" email="ana@exemplo.com.br" cargo="Vendas" iniciais="A" superadminItems={[]} userMenuItems={[]} />);
    fireEvent.click(document.querySelector('.sb-user-btn') as HTMLElement);
    return Array.from(document.querySelectorAll('.user-menu a'))
      .map((a) => a.getAttribute('href'))
      .filter((h) => h?.startsWith('/documentacao'));
  };

  it.each([
    ['sem nenhuma das permissões', { interna: false, casos: false }, []],
    ['sem resposta do servidor', null, []],
    ['só casos por tela', { interna: false, casos: true }, ['/documentacao/casos-por-tela']],
    ['só o nível Interno', { interna: true, casos: false }, ['/documentacao']],
  ])('%s', async (_nome, documentacao, esperado) => {
    acesso.documentacao = documentacao;
    expect(await linksDaDocumentacao()).toEqual(esperado);
  });
});
