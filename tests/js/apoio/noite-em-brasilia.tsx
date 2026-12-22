// Apoio dos testes "hoje é o dia de Brasília, também depois das 21h".
//
// `new Date().toISOString()` dá o dia em UTC: das 21h à meia-noite de Brasília já é o dia seguinte.
// O relógio fica em 20/12/2026 22h de Brasília = 21/12/2026 01h UTC, e o fuso do processo é fixado:
// sem isso o teste passaria no código errado num runner em UTC.

import { useRef, useState, type ReactNode } from 'react';
import { afterAll, afterEach, beforeAll, beforeEach, expect, it, vi } from 'vitest';
import { cleanup } from '@testing-library/react';

export const HOJE = '2026-12-20';
export const AMANHA = '2026-12-21';

export interface Envio { metodo: string; url: string; dados: Record<string, unknown> }
/** O que a tela mandou pelo Inertia (useForm ou router), na ordem. */
export const envios: Envio[] = [];
export const ultimoEnvio = () => envios.at(-1);

/** Liga o relógio em cada teste do arquivo e registra o caso-controle do cenário. */
export function noiteEmBrasilia(uc: string) {
  const fusoAntes = process.env.TZ;
  beforeAll(() => { process.env.TZ = 'America/Sao_Paulo'; });
  afterAll(() => {
    if (fusoAntes === undefined) delete process.env.TZ;
    else process.env.TZ = fusoAntes;
  });
  beforeEach(() => {
    envios.length = 0;
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-20T22:00:00-03:00'));
  });
  afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

  it(`${uc} controle: neste relógio o dia em UTC já virou e o local não`, () => {
    expect(new Date().toISOString().slice(0, 10)).toBe(AMANHA);
    expect(new Date().getDate()).toBe(20);
  });
}

export const campo = (id: string) => {
  const el = document.getElementById(id) as HTMLInputElement | null;
  if (!el) throw new Error(`campo #${id} não está na tela`);
  return el;
};

/** `@inertiajs/react` de mentira: formulário com estado de verdade e envio registrado em `envios`. */
export function inertiaFalso() {
  const registrar = (metodo: string) => (url: string, dados: unknown = {}) => {
    envios.push({ metodo, url, dados: dados as Record<string, unknown> });
  };
  type Dados = Record<string, unknown>;
  return {
    Head: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
    Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
    usePage: () => ({ url: '/', props: { auth: { user: { id: 1, business_id: 98 } }, errors: {}, shell: { menu: [], sidebar_counts: null, shortcuts: {} } } }),
    router: {
      get: vi.fn(), visit: vi.fn(), on: () => () => {},
      reload: (o?: { onSuccess?: () => void }) => o?.onSuccess?.(),
      post: registrar('post'), put: registrar('put'), patch: registrar('patch'), delete: registrar('delete'),
    },
    useForm: (inicial: Dados) => {
      const [data, setDataState] = useState<Dados>(inicial);
      const transformar = useRef<(d: Dados) => unknown>((d) => d);
      const enviar = (metodo: string) => (url: string) => registrar(metodo)(url, transformar.current(data));
      return {
        data, errors: {}, processing: false, isDirty: false, progress: null,
        setData: (k: string | Dados | ((d: Dados) => Dados), v?: unknown) =>
          setDataState((d) => (typeof k === 'function' ? k(d) : typeof k === 'string' ? { ...d, [k]: v } : k)),
        transform: (f: (d: Dados) => unknown) => { transformar.current = f; },
        reset: vi.fn(), clearErrors: vi.fn(), setError: vi.fn(), setDefaults: vi.fn(),
        post: enviar('post'), put: enviar('put'), patch: enviar('patch'), delete: enviar('delete'),
      };
    },
  };
}

export const shellFalso = () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> });
