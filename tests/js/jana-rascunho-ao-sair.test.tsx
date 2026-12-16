/** Rascunho da Jana sem salvar pergunta antes de sair da conversa: contrato em Pages/Jana/TelaUnica.casos.md (UC-JUNICA-34). */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, renderHook, waitFor } from '@testing-library/react';

type Antes = (e: { detail: { visit: { method: string; url: URL } }; preventDefault: () => void }) => boolean | void;
const ouvintes: Antes[] = [];
vi.mock('@inertiajs/react', () => ({
  router: {
    on: vi.fn((nome: string, f: Antes) => {
      if (nome === 'before') ouvintes.push(f);
      return () => ouvintes.splice(ouvintes.indexOf(f), 1);
    }),
  },
}));

import { frasePraSair, saiDaConversa, useRascunhoAoSair } from '@/Pages/Jana/_components/unica/rascunhoAoSair';

const OS = { tipo: 'os_grafica', id: 12, rotulo: 'OS 12', valor: null, destaque: null };
const CLIENTE = { tipo: 'cliente', id: 5, rotulo: 'Padaria', valor: null, destaque: null };

let abertos: { tipo: string; id: number }[] = [];
const fetchMock = vi.fn(async () => new Response(JSON.stringify({ abertos }), { status: 200 }));

/** Uma visita GET do Inertia; devolve se ela seguiu. */
function visitar(url: string): boolean {
  let barrada = false;
  for (const f of [...ouvintes]) {
    const r = f({ detail: { visit: { method: 'get', url: new URL(url, window.location.origin) } }, preventDefault: () => { barrada = true; } });
    if (r === false) barrada = true;
  }
  return !barrada;
}

beforeEach(() => {
  abertos = [{ tipo: 'os_grafica', id: 12 }];
  fetchMock.mockClear();
  vi.stubGlobal('fetch', fetchMock);
});
afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

describe('UC-JUNICA-34: rascunho sem salvar ao sair da conversa', () => {
  it('pergunta antes de trocar de conversa; "não" fica, "sim" sai', async () => {
    const confirmar = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
    renderHook(() => useRascunhoAoSair([OS, CLIENTE], 1, true));
    await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1));
    expect(JSON.parse(String((fetchMock.mock.calls[0] as unknown as [string, RequestInit])[1].body))).toEqual({
      registros: [{ tipo: 'os_grafica', id: 12 }, { tipo: 'cliente', id: 5 }],
    });
    await waitFor(() => expect(visitar('/ia/unica?conversa=2')).toBe(false));
    expect(confirmar).toHaveBeenLastCalledWith(frasePraSair([OS]));
    expect(frasePraSair([OS])).toContain('um rascunho sem salvar em OS 12');
    expect(visitar('/ia/conversas/nova?volta=unica')).toBe(true);
  });

  it('recarga parcial da mesma conversa não pergunta', async () => {
    const confirmar = vi.spyOn(window, 'confirm');
    renderHook(() => useRascunhoAoSair([OS], 1, true));
    await waitFor(() => expect(fetchMock).toHaveBeenCalled());
    expect(visitar('/ia/unica?conversa=1')).toBe(true);
    expect(visitar('/ia/unica')).toBe(true);
    expect(confirmar).not.toHaveBeenCalled();
    expect(saiDaConversa(new URL('http://x/financeiro'), 1)).toBe(true);
  });

  it('sem rascunho aberto, ou depois que a tela ao lado salvou, sai sem perguntar', async () => {
    const confirmar = vi.spyOn(window, 'confirm');
    renderHook(() => useRascunhoAoSair([OS], 1, true));
    await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1));
    // A tela ao lado salvou e avisou: o painel pergunta de novo ao servidor.
    abertos = [];
    window.dispatchEvent(new MessageEvent('message', { origin: window.location.origin, data: {} }));
    await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(2));
    await waitFor(() => expect(visitar('/ia/unica?conversa=2')).toBe(true));
    expect(confirmar).not.toHaveBeenCalled();
  });

  it('fechar a aba com rascunho avisa', async () => {
    renderHook(() => useRascunhoAoSair([OS], 1, true));
    await waitFor(() => expect(fetchMock).toHaveBeenCalled());
    await waitFor(() => {
      const e = new Event('beforeunload', { cancelable: true });
      window.dispatchEvent(e);
      expect(e.defaultPrevented).toBe(true);
    });
  });

  it('com a chave desligada ou sem registro aberto, nem pergunta ao servidor', async () => {
    renderHook(() => useRascunhoAoSair([OS], 1, false));
    renderHook(() => useRascunhoAoSair([], 1, true));
    await new Promise((r) => setTimeout(r, 10));
    expect(fetchMock).not.toHaveBeenCalled();
    expect(visitar('/ia/unica?conversa=2')).toBe(true);
  });
});
