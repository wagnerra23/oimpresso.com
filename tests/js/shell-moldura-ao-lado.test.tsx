// Moldura "ao lado" do AppShellV2 (RUNBOOK-tela-unica §8, etapa 1).
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-09).
// Monta o AppShellV2 de verdade: com `shell.moldura = 'lado'` a mesma tela sai sem menu, sem barra
// de cima e sem os botões flutuantes, e as navegações seguintes levam o cabeçalho X-Moldura.
// O que NÃO prova: a chave por empresa e o cabeçalho de emoldurar — isso é do Pest
// (tests/Feature/Shell/MolduraAoLadoTest.php).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';

const MENU = [{ label: 'Vendas', icon: 'x', children: [{ label: 'Todas as vendas', icon: '', href: '/sells' }] }];
const props: { shell: Record<string, unknown>; auth: { user: null } } = {
  shell: { menu: MENU, topnavs: {}, cockpit: {}, moldura: 'inteira' },
  auth: { user: null },
};
type Ouvinte = (e: { detail: { visit: { headers: Record<string, string> } } }) => void;
const ouvintes: Ouvinte[] = [];
const aoTerminar: Array<() => void> = [];

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ url: '/sells', props }),
  Head: () => null,
  Link: (p: { children?: unknown }) => p.children ?? null,
  router: {
    visit: vi.fn(),
    reload: vi.fn(),
    get: vi.fn(),
    on: vi.fn((nome: string, fn: Ouvinte) => {
      const lista = (nome === 'success' ? aoTerminar : nome === 'before' ? ouvintes : []) as unknown[];
      lista.push(fn);
      return () => {
        const i = lista.indexOf(fn);
        if (i >= 0) lista.splice(i, 1);
      };
    }),
  },
}));

import AppShellV2 from '@/Layouts/AppShellV2';
import { avisarQueAtualizou, ehAvisoDaTela, TELA_AO_LADO_ATUALIZOU } from '@/Lib/tela-ao-lado';

beforeEach(() => {
  globalThis.ResizeObserver ??= class { observe() {} unobserve() {} disconnect() {} } as never;
  ouvintes.length = 0;
  aoTerminar.length = 0;
});
afterEach(() => {
  cleanup();
  props.shell.moldura = 'inteira';
});

function navegar(): Record<string, string> {
  const visita = { headers: {} as Record<string, string> };
  ouvintes.forEach((fn) => fn({ detail: { visit: visita } }));
  return visita.headers;
}

describe('Moldura ao lado', () => {
  it('UC-SHELL-09 · na moldura inteira a tela vem com o menu, como sempre', () => {
    const { container } = render(<AppShellV2><p>CONTEUDO DA TELA</p></AppShellV2>);
    expect(screen.getByText('CONTEUDO DA TELA')).toBeTruthy();
    expect(container.querySelector('aside.sb')).not.toBeNull();
    expect(container.querySelector('.cockpit')?.getAttribute('data-moldura')).toBe('inteira');
    expect(navegar()['X-Moldura']).toBeUndefined();
  });

  it('UC-SHELL-09 · ao lado a MESMA tela vem sem menu, barra de cima nem botões flutuantes', () => {
    props.shell.moldura = 'lado';
    const { container } = render(<AppShellV2 hideTopbar={false}><p>CONTEUDO DA TELA</p></AppShellV2>);
    expect(screen.getByText('CONTEUDO DA TELA')).toBeTruthy();
    const cockpit = container.querySelector('.cockpit');
    expect(cockpit?.getAttribute('data-moldura')).toBe('lado');
    // O que a pessoa vê é o que sai do DOM (charter: não afirmar modo lendo `data-sidebar`).
    expect(container.querySelector('aside.sb')).toBeNull();
    expect(container.querySelector('.sb-mobile-toggle')).toBeNull();
    expect(container.querySelector('header')).toBeNull();
    expect(container.querySelector('.main')?.getAttribute('data-topbar')).toBe('hidden');
    expect(screen.queryByRole('button', { name: 'Reclamar ou sugerir' })).toBeNull();
  });

  it('UC-SHELL-09 · ao lado, a navegação seguinte pede a moldura de novo pelo cabeçalho', () => {
    props.shell.moldura = 'lado';
    const { unmount } = render(<AppShellV2><p>x</p></AppShellV2>);
    expect(navegar()['X-Moldura']).toBe('lado');
    unmount();
    expect(navegar()['X-Moldura']).toBeUndefined();
  });

  it('UC-JUNICA-33 · ao lado, terminar uma visita (salvou e recarregou) avisa o painel; inteira, não', () => {
    const aviso = vi.spyOn(window.parent, 'postMessage');
    render(<AppShellV2><p>x</p></AppShellV2>);
    expect(aoTerminar).toHaveLength(0);
    cleanup();

    props.shell.moldura = 'lado';
    const { unmount } = render(<AppShellV2><p>x</p></AppShellV2>);
    expect(aoTerminar).toHaveLength(1);
    unmount();
    expect(aoTerminar).toHaveLength(0);
    // Fora de um quadro (window.parent === window) não há a quem avisar.
    expect(aviso).not.toHaveBeenCalled();
    aviso.mockRestore();
  });

  it('UC-JUNICA-33 · o aviso vai só ao pai, na mesma origem; o painel só acredita no próprio quadro', () => {
    const postMessage = vi.fn();
    const pai = { postMessage } as unknown as Window;
    const quadro = { parent: pai, location: { origin: 'https://oimpresso.com' } } as unknown as Window;
    avisarQueAtualizou(quadro);
    expect(postMessage).toHaveBeenCalledWith({ tipo: TELA_AO_LADO_ATUALIZOU }, 'https://oimpresso.com');

    const evento = (origin: string, source: unknown, data: unknown) => ({ origin, source, data }) as MessageEvent;
    const certo = { tipo: TELA_AO_LADO_ATUALIZOU };
    expect(ehAvisoDaTela(evento('https://oimpresso.com', quadro, certo), quadro, 'https://oimpresso.com')).toBe(true);
    expect(ehAvisoDaTela(evento('https://mal.example', quadro, certo), quadro, 'https://oimpresso.com')).toBe(false);
    expect(ehAvisoDaTela(evento('https://oimpresso.com', {}, certo), quadro, 'https://oimpresso.com')).toBe(false);
    expect(ehAvisoDaTela(evento('https://oimpresso.com', quadro, { tipo: 'outro' }), quadro, 'https://oimpresso.com')).toBe(false);
    expect(ehAvisoDaTela(evento('https://oimpresso.com', quadro, certo), null, 'https://oimpresso.com')).toBe(false);
  });
});
