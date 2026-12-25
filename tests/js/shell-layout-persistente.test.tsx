// O menu fica montado ao trocar de tela, e a tela nova começa do topo.
// Caso: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-13).
// O que NÃO prova: a troca feita pelo próprio Inertia. Aqui o React recebe `Page.layout(...)` de uma
// tela e depois da outra, que é o que o Inertia entrega; a navegação real foi conferida no navegador.
import { readFileSync, readdirSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import type { ComponentType, ReactElement, ReactNode } from 'react';

const pagina = {
  component: 'Fiscal/Cockpit',
  url: '/fiscal',
  props: {
    shell: { menu: [{ label: 'Fiscal', icon: 'x', href: '/fiscal' }], topnavs: {}, cockpit: {}, moldura: 'inteira' },
    auth: { user: null },
  },
};
vi.mock('@inertiajs/react', () => ({
  usePage: () => pagina,
  Head: () => null,
  Link: (p: { children?: unknown }) => p.children ?? null,
  useForm: () => ({}),
  Deferred: () => null,
  router: { visit: vi.fn(), reload: vi.fn(), get: vi.fn(), post: vi.fn(), on: vi.fn(() => () => {}) },
}));

type Tela = ComponentType & { layout?: (page: ReactNode) => ReactElement };

/** Pastas de `Pages/` cujas telas já usam layout persistente. Migrou outra? Acrescente aqui. */
const PASTAS = ['Fiscal'];
const TELAS = PASTAS.flatMap((pasta) =>
  readdirSync(`resources/js/Pages/${pasta}`)
    .filter((f) => f.endsWith('.tsx'))
    .map((f) => `${pasta}/${f.replace('.tsx', '')}`),
);
const abrir = async (nome: string) => {
  const [pasta, arquivo] = nome.split('/');
  return (await import(`../../resources/js/Pages/${pasta}/${arquivo}.tsx`)).default as Tela;
};

beforeEach(() => {
  globalThis.ResizeObserver ??= class { observe() {} unobserve() {} disconnect() {} } as never;
  pagina.component = 'Fiscal/Cockpit';
  pagina.url = '/fiscal';
});
afterEach(cleanup);

describe('UC-SHELL-13 · o menu fica montado ao trocar de tela', () => {
  it('UC-SHELL-13 · o Fiscal tem as dez telas na lista', () => {
    expect(TELAS.filter((t) => t.startsWith('Fiscal/'))).toHaveLength(10);
  });

  it.each(TELAS)('UC-SHELL-13 · %s declara o shell no layout, não dentro da tela', async (nome) => {
    const Page = await abrir(nome);
    expect(Page.layout, `${nome} sem .layout`).toBeTypeOf('function');
    render(Page.layout!(<p>CONTEUDO</p>));
    expect(screen.getByText('CONTEUDO').closest('main.main-body')).not.toBeNull();
    // Um só: se a tela também o montasse por dentro, haveria menu dentro de menu.
    const fonte = readFileSync(`resources/js/Pages/${nome}.tsx`, 'utf8');
    expect(fonte.match(/<AppShellV2\b/g)).toHaveLength(1);
  });

  it('UC-SHELL-13 · de uma tela para outra o menu é o mesmo e a rolagem volta ao topo', async () => {
    const [Cockpit, Nfe] = [await abrir('Fiscal/Cockpit'), await abrir('Fiscal/Nfe')];
    const { container, rerender } = render(Cockpit.layout!(<p key="a">UMA</p>));
    const menu = container.querySelector('aside.sb');
    const corpo = container.querySelector('.main-body') as HTMLElement;
    expect(menu).not.toBeNull();
    corpo.scrollTop = 600;

    pagina.component = 'Fiscal/Nfe';
    pagina.url = '/fiscal/nfe';
    rerender(Nfe.layout!(<p key="b">OUTRA</p>));
    expect(screen.getByText('OUTRA')).toBeTruthy();
    expect(container.querySelector('aside.sb')).toBe(menu);
    expect(container.querySelector('.main-body')).toBe(corpo);
    expect(corpo.scrollTop).toBe(0);
  });

  it('UC-SHELL-13 · filtro na mesma tela não mexe na rolagem', async () => {
    const Nfe = await abrir('Fiscal/Nfe');
    pagina.component = 'Fiscal/Nfe';
    const { container, rerender } = render(Nfe.layout!(<p>LISTA</p>));
    const corpo = container.querySelector('.main-body') as HTMLElement;
    corpo.scrollTop = 600;
    pagina.url = '/fiscal/nfe?tab=rejeitadas';
    rerender(Nfe.layout!(<p>LISTA</p>));
    expect(corpo.scrollTop).toBe(600);
  });
});
