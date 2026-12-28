// UC-VLOJ-813 · a tela da venda abre sem internet: o que se guarda, de quem, e o que o public/sw-venda.js entrega.
import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { conferirOAcesso, esquecerATela, guardarATela, limparCopias, nomeDaCopia } from '@/Lib/telaSemInternet';

const ORIGEM = 'http://localhost:3000';
const cheio = (e: string | { url: string }) => new URL(typeof e === 'string' ? e : e.url, ORIGEM).href;
let gavetas: Map<string, Map<string, Response>>;
let registros: Array<{ scope: string; unregister: () => Promise<boolean> }>;
let rede: ReturnType<typeof vi.fn>;

const gaveta = (nome: string) => {
  if (!gavetas.has(nome)) gavetas.set(nome, new Map());
  const g = gavetas.get(nome)!;
  return {
    match: async (e: string | { url: string }) => g.get(cheio(e))?.clone(),
    put: async (e: string | { url: string }, r: Response) => { g.set(cheio(e), r); },
    keys: async () => [...g.keys()].map((url) => ({ url })),
    delete: async (e: string | { url: string }) => g.delete(cheio(e)),
    addAll: async (lista: string[]) => { for (const a of lista) { const r = await rede(a) as Response; if (!r.ok) throw new TypeError('falhou'); g.set(cheio(a), r); } },
  };
};

beforeEach(() => {
  gavetas = new Map(); registros = [];
  rede = vi.fn(async (u: string) => (u === '/sells/create' ? new Response('<html>venda</html>') : u.startsWith('/loja/') ? Response.json({ token: 't', arquivos: ['/build-inertia/a.js', '/build-inertia/b.css'] }) : new Response(`conteudo ${u}`)));
  vi.stubGlobal('fetch', rede);
  vi.stubGlobal('caches', { open: async (n: string) => gaveta(n), keys: async () => [...gavetas.keys()], delete: async (n: string) => gavetas.delete(n) });
  Object.defineProperty(navigator, 'serviceWorker', { configurable: true, value: {
    register: async (_: string, { scope }: { scope: string }) => { registros.push({ scope: ORIGEM + scope, unregister: async () => { registros = registros.filter((r) => r.scope !== ORIGEM + scope); return true; } }); },
    getRegistrations: async () => registros } });
  window.history.pushState({}, '', '/sells/create');
});
afterEach(() => { vi.unstubAllGlobals(); Reflect.deleteProperty(navigator, 'serviceWorker'); });

const guardados = (nome: string) => [...(gavetas.get(nome)?.keys() ?? [])].map((u) => new URL(u).pathname).sort();

describe('UC-VLOJ-813 · a tela da venda abre sem internet', () => {
  it('UC-VLOJ-813 · guarda a página e os arquivos dela, uma vez por hora, e tira os do sistema antigo', async () => {
    await (gaveta(nomeDaCopia(98, 7))).put('/build-inertia/velho.js', new Response('velho'));
    await guardarATela(98, 7);
    expect(guardados(nomeDaCopia(98, 7))).toEqual(['/build-inertia/a.js', '/build-inertia/b.css', '/sells/create']);
    expect(registros.map((r) => r.scope)).toEqual([`${ORIGEM}/sells/create`]);
    const chamadas = rede.mock.calls.length;
    await guardarATela(98, 7);
    expect(rede.mock.calls.length).toBe(chamadas);
  });

  it('UC-VLOJ-813 · arquivo que não desceu, sessão vencida ou sistema sem a lista: não guarda pela metade', async () => {
    rede.mockImplementation(async (u: string) => (u === '/sells/create' ? new Response('<html/>') : u.startsWith('/loja/') ? Response.json({ arquivos: ['/build-inertia/a.js'] }) : new Response('', { status: 404 })));
    await guardarATela(98, 7);
    expect(guardados(nomeDaCopia(98, 7))).not.toContain('/sells/create');
    const login = new Response('<html>entrar</html>'); Object.defineProperty(login, 'redirected', { value: true });
    rede.mockImplementation(async (u: string) => (u === '/sells/create' ? login : Response.json({ arquivos: ['/build-inertia/a.js'] })));
    await guardarATela(98, 7);
    expect(guardados(nomeDaCopia(98, 7))).not.toContain('/sells/create');
    window.history.pushState({}, '', '/home');
    await guardarATela(98, 7);
    expect(registros.some((r) => r.scope.endsWith('/home'))).toBe(false);
  });

  it('UC-VLOJ-813 · [T0] a cópia de outra pessoa ou de outra empresa sai; desligar a regra apaga tudo', async () => {
    await guardarATela(98, 7);
    await limparCopias(nomeDaCopia(98, 7));
    expect(gavetas.size).toBe(1);
    await limparCopias(nomeDaCopia(99, 7));
    expect(gavetas.size).toBe(0);
    await guardarATela(98, 7);
    await limparCopias(null);
    expect(gavetas.size).toBe(0);
    await guardarATela(98, 7);
    await esquecerATela();
    expect([gavetas.size, registros.length]).toEqual([0, 0]);
  });

  it('UC-VLOJ-813 · [T0] outra pessoa abre a venda no mesmo computador: só sobra a dela', async () => {
    await guardarATela(98, 7);
    await guardarATela(98, 8);
    expect([...gavetas.keys()]).toEqual([nomeDaCopia(98, 8)]);
    await guardarATela(99, 8);
    expect([...gavetas.keys()]).toEqual([nomeDaCopia(99, 8)]);
  });

  it('UC-VLOJ-813 · perdeu o acesso: a recusa do servidor apaga a cópia, na tela da venda e em qualquer outra', async () => {
    const nome = nomeDaCopia(98, 7);
    const agora = Date.now();
    const relogio = vi.spyOn(Date, 'now').mockReturnValue(agora);
    await guardarATela(98, 7);
    // Hora seguinte, sem permissão: a página da venda responde 403.
    relogio.mockReturnValue(agora + 61 * 60_000);
    rede.mockImplementation(async (u: string) => (u === '/sells/create' ? new Response('', { status: 403 }) : Response.json({ arquivos: ['/build-inertia/a.js'] })));
    await guardarATela(98, 7);
    expect(gavetas.size).toBe(0);
    // Em outra tela: pergunta ao servidor a cada cinco minutos.
    const copia = () => gaveta(nome).put('/sells/create', new Response('x'));
    const responder = (r: () => Response) => rede.mockImplementation(async () => r());
    let t = agora + 120 * 60_000;
    const passo = async () => { t += 6 * 60_000; relogio.mockReturnValue(t); await conferirOAcesso(nome); return gavetas.size; };
    await copia();
    responder(() => Response.json({ token: 't', vende: true })); expect(await passo()).toBe(1);
    responder(() => new Response('', { status: 500 })); expect(await passo()).toBe(1);
    rede.mockRejectedValue(new TypeError('sem rede')); expect(await passo()).toBe(1);
    responder(() => Response.json({ token: 't', vende: false })); expect(await passo()).toBe(0);
    await copia();
    responder(() => new Response('', { status: 404 })); expect(await passo()).toBe(0);
    vi.restoreAllMocks();
  });

  it('UC-VLOJ-813 · com internet vale o servidor; sem rede entrega a cópia do dia; envio e outras telas nunca passam por aqui', async () => {
    const ouvintes: Record<string, (e: unknown) => void> = {};
    const self = { location: { origin: ORIGEM }, skipWaiting: vi.fn(), clients: { claim: vi.fn() }, addEventListener: (n: string, f: (e: unknown) => void) => { ouvintes[n] = f; } };
    new Function('self', readFileSync('public/sw-venda.js', 'utf8'))(self);
    const pedir = (caminho: string, mais: Record<string, unknown> = {}) => {
      let resposta: Promise<Response> | null = null;
      ouvintes.fetch!({ request: { method: 'GET', mode: 'navigate', url: ORIGEM + caminho, ...mais }, respondWith: (r: Promise<Response>) => { resposta = r; } });
      return resposta as Promise<Response> | null;
    };
    await guardarATela(98, 7);
    rede.mockImplementation(async () => new Response('do servidor'));
    expect(await (await pedir('/sells/create')!).text()).toBe('do servidor');
    rede.mockRejectedValue(new TypeError('sem rede'));
    expect(await (await pedir('/sells/create')!).text()).toBe('<html>venda</html>');
    // Recusada com a rede de volta (403, login): apaga, e na queda seguinte não abre.
    rede.mockImplementation(async () => new Response('', { status: 403 }));
    expect((await pedir('/sells/create')!).status).toBe(403);
    expect(gavetas.size).toBe(0);
    rede.mockRejectedValue(new TypeError('sem rede'));
    await expect(pedir('/sells/create')!).rejects.toThrow('sem rede');
    rede.mockImplementation(async (u: string) => (u === '/sells/create' ? new Response('<html>venda</html>') : u.startsWith('/loja/') ? Response.json({ arquivos: ['/build-inertia/a.js'] }) : new Response(`conteudo ${u}`)));
    await guardarATela(98, 7);
    rede.mockRejectedValue(new TypeError('sem rede'));
    expect(await (await pedir('/build-inertia/a.js', { mode: 'cors' })!).text()).toContain('/build-inertia/a.js');
    expect(pedir('/pos', { method: 'POST' })).toBeNull();
    expect(pedir('/sells')).toBeNull();
    expect(pedir('/contacts/customers', { mode: 'cors' })).toBeNull();
    // Um dia depois a cópia não vale mais: preço e permissão podem ter mudado.
    vi.spyOn(Date, 'now').mockReturnValue(Date.now() + 25 * 60 * 60 * 1000);
    await expect(pedir('/sells/create')!).rejects.toThrow('sem rede');
    vi.restoreAllMocks();
  });
});
