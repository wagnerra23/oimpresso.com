// Navegação do shell: menu, trilha e atalhos trocam só a página filha.
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-10 a UC-SHELL-12).
// O que NÃO prova: que o menu continua montado na troca real de página — isso é do Inertia com
// `Page.layout` e foi conferido no navegador.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, createEvent, fireEvent, render, screen } from '@testing-library/react';

type Opcoes = {
  onHttpException: (r: { status: number; headers: Record<string, string> }) => unknown;
  onNetworkError: () => unknown;
  onSuccess: () => void;
};
const { visit } = vi.hoisted(() => ({ visit: vi.fn() }));
const pagina = {
  url: '/sells',
  props: {
    shell: {
      menu: [
        { label: 'Produtos', icon: 'x', href: '/products', shortcut: 'G P' },
        { label: 'Ajustes', icon: 'x', children: [{ label: 'Impostos', icon: '', href: '/tax-rates' }] },
      ],
      menu_novo: {
        topo: [], conta: [],
        grupos: [
          { chave: 'cadastro', nome: 'Cadastro', icone: 'x', cor: 1, lugares: [{ chave: 'produtos', nome: 'Produtos', icone: 'x', acoes: [], telas: [{ nome: 'Produtos', href: '/products', inertia: true }] }] },
          { chave: 'sistema', nome: 'Sistema', icone: 'x', cor: 2, lugares: [{ chave: 'ajustes', nome: 'Ajustes', icone: 'x', acoes: [], telas: [{ nome: 'Impostos', href: '/tax-rates', inertia: true }] }] },
        ],
      },
      topnavs: {}, cockpit: {}, moldura: 'inteira',
    },
    auth: { user: null },
  },
};
vi.mock('@inertiajs/react', () => ({
  usePage: () => pagina,
  Head: () => null,
  Link: (p: { children?: unknown }) => p.children ?? null,
  router: { visit, reload: vi.fn(), get: vi.fn(), post: vi.fn(), on: vi.fn(() => () => {}) },
}));

import AppShellV2 from '@/Layouts/AppShellV2';
import { aoClicarNoShell, navegarNoShell, telaAbriuNoShell } from '@/Lib/navegar-no-shell';

const original = window.location;
const assign = vi.fn();
function estouEm(caminho: string) {
  const u = new URL(caminho, 'http://localhost');
  Object.defineProperty(window, 'location', {
    configurable: true,
    value: { origin: u.origin, href: u.href, pathname: u.pathname, search: u.search, hash: u.hash, assign },
  });
}
const opcoes = () => visit.mock.calls.at(-1)![1] as Opcoes;
/** Clica e diz se o shell assumiu o clique (o navegador não segue o link). */
function clicar(el: Element, init: MouseEventInit = {}): boolean {
  const e = createEvent.click(el, { button: 0, ...init });
  fireEvent(el, e);
  return e.defaultPrevented;
}

beforeEach(() => {
  globalThis.ResizeObserver ??= class { observe() {} unobserve() {} disconnect() {} } as never;
  window.sessionStorage.clear();
  window.localStorage.clear();
  visit.mockClear();
  assign.mockClear();
  pagina.url = '/sells';
  estouEm('/sells');
});
afterEach(() => {
  cleanup();
  Object.defineProperty(window, 'location', { configurable: true, value: original });
});

const tela = () => <AppShellV2 hideTopbar={false} breadcrumbItems={[{ label: 'Vendas', href: '/sells/lista' }, { label: 'Nova' }]}><p>TELA</p></AppShellV2>;

describe('UC-SHELL-10 · troca só a página filha', () => {
  it('UC-SHELL-10 · link do menu e da trilha fazem visita Inertia, sem recarregar', () => {
    const { container } = render(tela());
    container.querySelectorAll('.sb-group-h[aria-expanded="false"]').forEach((b) => fireEvent.click(b));
    expect(clicar(container.querySelector('aside a[href="/products"]')!)).toBe(true);
    expect(visit.mock.calls.at(-1)![0]).toBe('http://localhost/products');
    expect(clicar(screen.getByText('Vendas', { selector: '.bc-link' }))).toBe(true);
    expect(visit.mock.calls.at(-1)![0]).toBe('http://localhost/sells/lista');
    expect(assign).not.toHaveBeenCalled();
  });

  it('UC-SHELL-10 · atalho G P usa o mesmo caminho', () => {
    render(tela());
    fireEvent.keyDown(document.body, { key: 'g' });
    fireEvent.keyDown(document.body, { key: 'p' });
    expect(visit.mock.calls.at(-1)?.[0]).toBe('http://localhost/products');
    expect(assign).not.toHaveBeenCalled();
  });

  it('UC-SHELL-10 · a tela nova começa do topo', () => {
    const { container } = render(tela());
    const corpo = container.querySelector('.main-body') as HTMLElement;
    corpo.scrollTo = vi.fn() as never;
    navegarNoShell('/products');
    opcoes().onSuccess();
    expect(corpo.scrollTo).toHaveBeenCalledWith(0, 0);
  });

  it('UC-SHELL-10 · chegar numa tela abre o grupo dela sem remontar o menu', () => {
    const { container, rerender } = render(tela());
    const item = () => container.querySelector('aside a[href="/tax-rates"][aria-current="page"]');
    const aside = container.querySelector('aside');
    expect(item()).toBeNull();
    pagina.url = '/tax-rates';
    estouEm('/tax-rates');
    rerender(tela());
    expect(item()).not.toBeNull();
    expect(container.querySelector('aside')).toBe(aside);
  });

  it('UC-SHELL-10 · escolher uma tela fecha o menu da conta', () => {
    render(tela());
    const botao = screen.getByLabelText(/menu da conta/i);
    fireEvent.click(botao);
    expect(botao.getAttribute('aria-expanded')).toBe('true');
    clicar(screen.getByText('Meu perfil'));
    expect(visit.mock.calls.at(-1)![0]).toBe('http://localhost/perfil');
    expect(botao.getAttribute('aria-expanded')).toBe('false');
  });

  it.each([
    ['ctrl', { ctrlKey: true }, <a href="/x">L</a>],
    ['cmd', { metaKey: true }, <a href="/x">L</a>],
    ['shift', { shiftKey: true }, <a href="/x">L</a>],
    ['botão do meio', { button: 1 }, <a href="/x">L</a>],
    ['nova aba', {}, <a href="/x" target="_blank">L</a>],
    ['download', {}, <a href="/x" download>L</a>],
    ['âncora', {}, <a href="#">L</a>],
    ['aba por hash', {}, <a href="/business/settings#pos">L</a>],
    ['outro domínio', {}, <a href="https://exemplo.com/x">L</a>],
    ['sair', {}, <a href="/logout">L</a>],
    ['entrar como', {}, <a href="/sign-in-as-user/7">L</a>],
  ])('UC-SHELL-10 · %s segue com o navegador', (_nome, init, link) => {
    render(<div onClick={aoClicarNoShell}>{link}</div>);
    expect(clicar(screen.getByText('L'), init)).toBe(false);
    expect(visit).not.toHaveBeenCalled();
  });
});

describe('UC-SHELL-11 · tela antiga abre igual a antes', () => {
  it('UC-SHELL-11 · resposta que não é Inertia abre com carga completa e o próximo clique vai direto', () => {
    navegarNoShell('/contacts?type=customer');
    expect(opcoes().onHttpException({ status: 200, headers: {} })).toBe(false);
    expect(assign).toHaveBeenCalledWith('http://localhost/contacts?type=customer');
    visit.mockClear();
    navegarNoShell('/contacts?type=customer');
    expect(visit).not.toHaveBeenCalled();
    navegarNoShell('/contacts?type=supplier');
    expect(visit).toHaveBeenCalledTimes(1);
  });

  it('UC-SHELL-11 · a tela que passou a abrir em React volta a trocar só a filha', () => {
    navegarNoShell('/contacts');
    opcoes().onHttpException({ status: 200, headers: {} });
    visit.mockClear();
    telaAbriuNoShell('/contacts');
    navegarNoShell('/contacts');
    expect(visit).toHaveBeenCalledTimes(1);
  });

  it('UC-SHELL-11 · erro abre com carga completa, sem condenar a rota', () => {
    navegarNoShell('/products');
    expect(opcoes().onHttpException({ status: 500, headers: {} })).toBe(false);
    expect(opcoes().onNetworkError()).toBe(false);
    expect(assign).toHaveBeenCalledTimes(2);
    visit.mockClear();
    navegarNoShell('/products');
    expect(visit).toHaveBeenCalledTimes(1);
  });

  it('UC-SHELL-11 · 503 do deploy e erro em página Inertia ficam com quem já trata', () => {
    navegarNoShell('/products');
    expect(opcoes().onHttpException({ status: 503, headers: {} })).toBeUndefined();
    expect(opcoes().onHttpException({ status: 403, headers: { 'x-inertia': 'true' } })).toBeUndefined();
    expect(assign).not.toHaveBeenCalled();
  });
});

describe('UC-SHELL-12 · o estilo de uma tela não muda a seguinte', () => {
  it('UC-SHELL-12 · sair de /producao/ordens recarrega', () => {
    estouEm('/producao/ordens');
    navegarNoShell('/products');
    expect(visit).not.toHaveBeenCalled();
    expect(assign).toHaveBeenCalledWith('/products');
  });
});
