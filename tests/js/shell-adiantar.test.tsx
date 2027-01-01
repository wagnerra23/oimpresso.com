// O menu pede a tela quando o mouse para no item, e o clique usa o que já veio.
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-39 e UC-SHELL-40).
// Aqui o router é o do Inertia de verdade, com um servidor de mentira: é ele quem decide se a tela adiantada serve
// para o clique (compara as opções das duas visitas), e um router de mentira não provaria isso.
import type * as React from 'react';
import { HttpCancelledError, HttpResponseError, http } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { aoClicarNoShell, aoPassarNoShell, aoSairDoShell, navegarNoShell } from '@/Lib/navegar-no-shell';
import { useAvisoAlteracoes } from '@/Pages/Essentials/_components/formulario';

function FormularioSujo() { useAvisoAlteracoes(true); return null; }

type Pedido = { url: string; headers: Record<string, unknown>; responder: (r?: Partial<Resposta>) => Promise<void>; falhar: () => Promise<void>; cancelado: () => boolean };
type Resposta = { status: number; headers: Record<string, string>; data: string };

let pedidos: Pedido[] = [];
let abertas: string[] = [];
let numero = 0;
const MENU = [{ label: 'Produtos', href: '/products' }];

const pagina = (url: string, extra: Record<string, unknown> = {}) => ({
  component: url.split('?')[0], url, version: '1', flash: {}, rememberedState: {}, props: { errors: {}, shell: { menu: MENU, sino: 0 } },
  onceProps: { 'menu-a': { prop: 'shell.menu', expiresAt: null } }, ...extra,
});
const respira = async () => { for (let i = 0; i < 12; i += 1) await Promise.resolve(); await vi.advanceTimersByTimeAsync(1); };
const paraNo = async (texto: string, ms = 130) => { fireEvent.pointerOver(screen.getByText(texto), { pointerType: 'mouse' }); await vi.advanceTimersByTimeAsync(ms); await respira(); };
const clica = async (texto: string) => { fireEvent.click(screen.getByText(texto)); await respira(); };
const para = (rota: string) => pedidos.filter((p) => new URL(p.url).pathname === rota);

const original = window.location;
function trocarLocation() {
  const { origin, href, pathname } = original;
  const assign = vi.fn();
  Object.defineProperty(window, 'location', { configurable: true, value: { origin, href, pathname, search: '', hash: '', assign, toString: () => href } });
  return assign;
}

function menu(): React.ReactElement {
  return (
    <nav onClick={aoClicarNoShell} onPointerOver={aoPassarNoShell} onPointerLeave={aoSairDoShell}>
      {pedidosDoMenu.map((h) => <a key={h} href={h}>{h}</a>)}
      <span>vazio</span>
    </nav>
  );
}
let pedidosDoMenu: string[] = [];

// Pedido adiantado que cai ou é cancelado deixa no Inertia uma promessa rejeitada que ninguém espera: no navegador é uma
// linha no console. Só esses dois motivos passam; qualquer outro reprova.
const motivos: unknown[] = [];
let ouvintes: NodeJS.UnhandledRejectionListener[] = [];
beforeAll(() => {
  ouvintes = process.listeners('unhandledRejection');
  process.removeAllListeners('unhandledRejection');
  process.on('unhandledRejection', (m) => { motivos.push(m); });
});
afterAll(async () => {
  await new Promise((ok) => { setTimeout(ok, 5); });
  process.removeAllListeners('unhandledRejection');
  ouvintes.forEach((o) => process.on('unhandledRejection', o));
  expect(motivos.filter((m) => m !== undefined && (m as Error).message !== 'sem rede')).toEqual([]);
});

beforeEach(async () => {
  vi.useFakeTimers();
  window.scrollTo = vi.fn() as never; // o jsdom não rola
  // jsdom não tem PointerEvent: sem isto o `pointerType` se perde e o teste do toque passaria por acaso.
  if (!('PointerEvent' in window)) {
    class P extends MouseEvent { pointerType: string; constructor(t: string, i: PointerEventInit = {}) { super(t, i); this.pointerType = i.pointerType ?? ''; } }
    Object.defineProperty(window, 'PointerEvent', { configurable: true, value: P });
  }
  window.sessionStorage.clear();
  pedidos = [];
  abertas = [];
  numero += 1;
  // Endereços novos a cada teste: o que um teste estragou (rede caída) não conta para o outro.
  pedidosDoMenu = [`/a${numero}`, `/b${numero}`, '/ia/unica', '/atendimento'];
  window.history.replaceState({}, '', '/inicio');
  http.setClient({
    request: (cfg: { url: string; headers?: Record<string, unknown>; signal?: AbortSignal }) => new Promise((ok, erro) => {
      let cancelado = false;
      cfg.signal?.addEventListener('abort', () => { cancelado = true; erro(new HttpCancelledError('cancelado')); });
      pedidos.push({
        url: cfg.url, headers: cfg.headers ?? {}, cancelado: () => cancelado,
        responder: async (r = {}) => {
          const u = new URL(cfg.url);
          const resposta = { status: 200, headers: { 'x-inertia': 'true' }, data: JSON.stringify(pagina(u.pathname + u.search)), ...r };
          if (resposta.status >= 400) erro(new HttpResponseError(`${resposta.status}`, resposta as never));
          else ok(resposta as never);
          await respira();
        },
        falhar: async () => { erro(new Error('sem rede')); await respira(); },
      });
    }),
  } as never);
  router.init({
    initialPage: pagina('/inicio') as never,
    resolveComponent: (async (nome: string) => nome) as never,
    swapComponent: (async ({ page }: { page: { url: string } }) => { abertas.push(page.url); }) as never,
    onFlash: () => undefined,
  });
  await respira();
  abertas = [];
  render(menu());
});
afterEach(async () => {
  aoSairDoShell();
  trocarLocation(); // a visita que cai abre com carga completa, e o jsdom não navega
  // Nenhum pedido fica no ar: o adiantamento é um por vez e o próximo teste esperaria por ele.
  for (const p of pedidos) await p.falhar();
  cleanup();
  router.flushAll();
  Object.defineProperty(window, 'location', { configurable: true, value: original });
  vi.useRealTimers();
});

describe('UC-SHELL-40 · a tela começa a vir antes do clique', () => {
  it('UC-SHELL-40 · mouse parado no item pede a tela, e o clique abre sem pedir de novo', async () => {
    const [a] = pedidosDoMenu;
    await paraNo(a);
    expect(para(a)).toHaveLength(1);
    expect(para(a)[0].headers.Purpose).toBe('prefetch');
    await para(a)[0].responder();
    expect(abertas).toEqual([]);
    await clica(a);
    expect(abertas).toEqual([a]);
    expect(para(a)).toHaveLength(1);
  });

  it('UC-SHELL-40 · clicar antes de a tela chegar aproveita o pedido que já saiu', async () => {
    const [a] = pedidosDoMenu;
    await paraNo(a);
    await clica(a);
    expect(para(a)).toHaveLength(1);
    await para(a)[0].responder();
    expect(abertas).toEqual([a]);
  });

  it('UC-SHELL-40 · atravessar o menu, ou tocar na tela, não pede nada', async () => {
    const [a, b] = pedidosDoMenu;
    await paraNo(a, 40);
    await paraNo(b, 40);
    await paraNo('vazio');
    fireEvent.pointerOver(screen.getByText(a), { pointerType: 'touch' });
    await vi.advanceTimersByTimeAsync(300);
    expect(pedidos).toHaveLength(0);
  });

  it('UC-SHELL-40 · uma por vez: o segundo item espera o primeiro responder', async () => {
    const [a, b] = pedidosDoMenu;
    await paraNo(a);
    await paraNo(b);
    expect(para(b)).toHaveLength(0);
    await para(a)[0].responder();
    expect(para(b)).toHaveLength(1);
  });

  it.each(['/ia/unica', '/atendimento'])('UC-SHELL-40 · %s grava ao abrir: só o clique pede', async (tela) => {
    await paraNo(tela);
    expect(pedidos).toHaveLength(0);
    await clica(tela);
    expect(pedidos).toHaveLength(1);
    expect(pedidos[0].headers.Purpose).toBeUndefined();
  });

  it('UC-SHELL-40 · depois de cinco segundos a tela é pedida de novo', async () => {
    const [a] = pedidosDoMenu;
    await paraNo(a);
    await para(a)[0].responder();
    await vi.advanceTimersByTimeAsync(5100);
    await clica(a);
    expect(para(a)).toHaveLength(2);
  });

  it('UC-SHELL-40 · gravou alguma coisa: a tela pedida antes não serve mais', async () => {
    const [a] = pedidosDoMenu;
    await paraNo(a);
    await para(a)[0].responder();
    router.post('/grava');
    await respira();
    await para('/grava')[0].responder();
    await clica(a);
    expect(para(a)).toHaveLength(2);
  });

  it('UC-SHELL-40 · gravou com a tela ainda a caminho: ela também não serve', async () => {
    const [a] = pedidosDoMenu;
    await paraNo(a);
    router.post('/grava');
    await respira();
    await para('/grava')[0].responder();
    await para(a)[0].responder();
    await clica(a);
    expect(para(a)).toHaveLength(2);
  });

  it('UC-SHELL-40 · erro no adiantamento não aparece nem fica guardado', async () => {
    const [a] = pedidosDoMenu;
    const aviso = vi.fn();
    const soltar = router.on('httpException' as never, aviso as never) as unknown as () => void;
    await paraNo(a);
    await para(a)[0].responder({ status: 503, headers: {}, data: 'manutenção' });
    expect(aviso).not.toHaveBeenCalled();
    await clica(a);
    expect(para(a)).toHaveLength(2);
    soltar();
  });

  it('UC-SHELL-40 · a rede caiu no adiantamento: a pessoa fica onde está, e o clique tenta de novo', async () => {
    const [a] = pedidosDoMenu;
    const assign = trocarLocation();
    await paraNo(a);
    await para(a)[0].falhar();
    expect(assign).not.toHaveBeenCalled();
    await clica(a);
    expect(para(a)).toHaveLength(2);
    await para(a)[1].falhar();
    expect(assign).toHaveBeenCalledWith(original.origin + a);
  });

  it('UC-SHELL-40 · a rede caiu depois do clique: abre com carga completa, como sempre', async () => {
    const [a] = pedidosDoMenu;
    const assign = trocarLocation();
    await paraNo(a);
    await clica(a);
    await para(a)[0].falhar();
    expect(assign).toHaveBeenCalledWith(original.origin + a);
  });

  it('UC-SHELL-40 · clicou num item e logo foi para outro: abre só o último', async () => {
    const [a, b] = pedidosDoMenu;
    await paraNo(a);
    await clica(a);
    navegarNoShell(b);
    await respira();
    await para(b)[0].responder();
    await para(a)[0].responder();
    expect(para(a)[0].cancelado()).toBe(true);
    expect(abertas).toEqual([b]);
  });

  it('UC-SHELL-40 · com coisa sem salvar, o mouse não pergunta nada; o clique pergunta', async () => {
    const [a] = pedidosDoMenu;
    const confirmar = vi.spyOn(window, 'confirm').mockReturnValue(false);
    render(<FormularioSujo />);
    await paraNo(a);
    expect(confirmar).not.toHaveBeenCalled();
    await para(a)[0].responder();
    await clica(a);
    expect(confirmar).toHaveBeenCalledTimes(1);
    expect(abertas).toEqual([]);
    confirmar.mockRestore();
  });
});

describe('UC-SHELL-39 · o menu só desce quando muda', () => {
  it('UC-SHELL-39 · a visita diz ao servidor o que já tem, e a tela nova continua com o menu', async () => {
    const [a] = pedidosDoMenu;
    navegarNoShell(a);
    await respira();
    expect(para(a)[0].headers['X-Inertia-Except-Once-Props']).toBe('menu-a');
    const trocas: Array<{ props: { shell: { menu?: unknown; sino: number } } }> = [];
    const soltar = router.on('success', (e) => { trocas.push(e.detail.page as never); });
    await para(a)[0].responder({ data: JSON.stringify(pagina(a, { props: { errors: {}, shell: { sino: 3 } } })) });
    expect(trocas[0].props.shell).toEqual({ menu: MENU, sino: 3 });
    soltar();
  });

  it('UC-SHELL-39 · menu mudou: vale o que o servidor mandou', async () => {
    const [a] = pedidosDoMenu;
    navegarNoShell(a);
    await respira();
    const trocas: Array<{ props: { shell: { menu?: unknown } } }> = [];
    const soltar = router.on('success', (e) => { trocas.push(e.detail.page as never); });
    await para(a)[0].responder({ data: JSON.stringify(pagina(a, { props: { errors: {}, shell: { menu: [] } }, onceProps: { 'menu-b': { prop: 'shell.menu', expiresAt: null } } })) });
    expect(trocas[0].props.shell.menu).toEqual([]);
    soltar();
  });
});
