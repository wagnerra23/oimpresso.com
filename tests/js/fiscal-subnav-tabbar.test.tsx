// A barra de abas do Fiscal é a MESMA da Fabricação ([F] 2026-12-10: "não estão seguindo o
// modelo da barra da tela de fabricação"). No protótipo as duas são o `TabBar` do DS
// (`fiscal-page.jsx` FxSubnav → `CliTabs`; `manufacturing-page.jsx` → `TabBar`); no React o
// par do `TabBar` é o `PageHeaderTabs`, que a `FabricacaoAbas` já usa.
//
// O teste compara as CLASSES das abas renderizadas pelos dois módulos, ativa com ativa e
// inativa com inativa. Comparar com a Fabricação, e não com uma string fixa, é o que mede
// "segue o modelo": se uma das duas barras voltar a ter desenho próprio, as classes divergem.

import { render, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href, ...rest }: { children: React.ReactNode; href: string }) => (
    <a href={href} {...rest}>{children}</a>
  ),
  router: { visit: vi.fn() },
  usePage: () => ({ props: { permissions: { receita: true, prod: true }, shell: { menu: menuAtual } } }),
}));

// O item "Fiscal" do `shell.menu`, como o DataController do módulo monta. Só a rota importa aqui.
let menuAtual: Array<{ label: string; ghosts: Array<{ key: string; href: string }> }> = [];

import FxShell from '@/Pages/Fiscal/_components/FxShell';
import FabricacaoAbas from '@/Pages/Manufacturing/_components/FabricacaoAbas';
import { FX_PAGES } from '@/Pages/Fiscal/_lib/paginas-fiscais';

const abasFiscal = (route: string) => {
  const { container, unmount } = render(
    <FxShell route={route} title="t"><div>conteúdo</div></FxShell>,
  );
  const nav = container.querySelector('[data-contract="fiscal-subnav"]') as HTMLElement;
  const tabs = within(nav).getAllByRole('tab');
  const out = tabs.map(t => ({ label: t.textContent, ativa: t.getAttribute('aria-selected') === 'true', classe: t.className }));
  unmount();
  return out;
};

const abasFabricacao = () => {
  const { container, unmount } = render(<FabricacaoAbas ativa="insumos" />);
  const tabs = within(container).getAllByRole('tab');
  const out = tabs.map(t => ({ ativa: t.getAttribute('aria-selected') === 'true', classe: t.className }));
  unmount();
  return out;
};

describe('Fiscal · a barra de abas segue o modelo da Fabricação (PageHeaderTabs do DS)', () => {
  it('desenha uma aba por página do Fiscal, na ordem do FX_PAGES, com a da rota marcada', () => {
    const abas = abasFiscal('fiscal_tributacao');

    expect(abas.map(a => a.label)).toEqual(FX_PAGES.filter(p => !p.soComMenu).map(p => p.label));
    expect(abas.filter(a => a.ativa).map(a => a.label)).toEqual(['Tributação']);
  });

  it('aba ativa e aba inativa têm as mesmas classes da barra da Fabricação', () => {
    const fiscal = abasFiscal('nfe');
    const fab = abasFabricacao();

    const ativaFab = fab.find(a => a.ativa)!.classe;
    const inativaFab = fab.find(a => !a.ativa)!.classe;

    expect(fiscal.find(a => a.ativa)!.classe).toBe(ativaFab);
    for (const a of fiscal.filter(x => !x.ativa)) expect(a.classe).toBe(inativaFab);
  });

  it('Apuração do DAS: aparece por último quando o menu do Fiscal traz a rota; sem ela, some', () => {
    menuAtual = [{ label: 'Fiscal', ghosts: [{ key: 'das', href: '/fiscal/das' }] }];
    const com = abasFiscal('das');
    expect(com.map(a => a.label)).toEqual(FX_PAGES.filter(p => !p.soComMenu || p.id === 'das').map(p => p.label));
    expect(com.at(-1)).toMatchObject({ label: 'Apuração do DAS', ativa: true });

    menuAtual = [{ label: 'Fiscal', ghosts: [{ key: 'nfe', href: '/fiscal/nfe' }] }];
    expect(abasFiscal('nfe').map(a => a.label)).not.toContain('Apuração do DAS');
    menuAtual = [];
  });

  it('MDF-e · CT-e: entra depois da NFS-e quando o menu do Fiscal traz a rota; sem ela, some', () => {
    menuAtual = [{ label: 'Fiscal', ghosts: [{ key: 'transporte', href: '/fiscal/transporte' }] }];
    const com = abasFiscal('transporte').map(a => a.label);
    expect(com.indexOf('MDF-e · CT-e')).toBe(com.indexOf('NFS-e') + 1);
    expect(com).not.toContain('Apuração do DAS');

    menuAtual = [];
    expect(abasFiscal('nfe').map(a => a.label)).not.toContain('MDF-e · CT-e');
  });

  it('não sobra chip próprio do Fiscal', () => {
    const { container } = render(<FxShell route="nfe" title="t"><div /></FxShell>);
    expect(container.querySelector('.fx-subnav-chip')).toBeNull();
  });
});
