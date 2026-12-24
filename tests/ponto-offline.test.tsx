// Ponto sem internet: a batida fica no aparelho, sobe sozinha quando a conexão volta e não some se o servidor falhar. UC-REPP-20.
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ComponentType, ReactNode } from 'react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async () => {
  const { useState } = await import('react');
  return {
    router: { visit: vi.fn(), get: vi.fn(), post: vi.fn(), reload: vi.fn() }, Head: () => null, Deferred: () => null,
    usePage: () => ({ props: { shell: { menu: [] } }, url: '/ponto/mobile' }),
    Link: ({ children }: { children: ReactNode }) => <>{children}</>,
    useForm: (d: object) => { const [data, set] = useState<Record<string, unknown>>(d as never); return { data, setData: (k: string, v: unknown) => set((a) => ({ ...a, [k]: v })), processing: false, errors: {} }; },
  };
});
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
import Mobile from '@/Pages/Ponto/Mobile/Index';

const Tela = Mobile as unknown as ComponentType<object>;
const props = (aceita: boolean) => ({ colaborador: { nome: 'Ana', matricula: null }, marcacoes_hoje: [], pode_ver_modulo: false, tipos: [], hoje: '2026-11-10', mes: '2026-11', limites: { accuracy_max: 500, drift_max: 300, aceita_offline: aceita } });
const fila = () => JSON.parse(localStorage.getItem('ponto.fila_offline') ?? '[]') as unknown[];

beforeEach(() => {
  localStorage.clear();
  Object.defineProperty(navigator, 'geolocation', { configurable: true, value: { getCurrentPosition: (ok: (p: object) => void) => ok({ coords: { latitude: -28.3, longitude: -48.9, accuracy: 10 } }) } });
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

async function bater() {
  const botao = await waitFor(() => { const b = screen.getAllByRole('button').find((x) => /bater|marcar|registrar/i.test(x.textContent ?? '')); expect(b).toBeTruthy(); expect(b).toHaveProperty('disabled', false); return b as HTMLElement; });
  await act(async () => { fireEvent.click(botao); });
}

it('guarda sem internet, tenta de novo quando volta e só então tira da fila', async () => {
  const rede = vi.fn().mockRejectedValue(new TypeError('offline'));
  vi.stubGlobal('fetch', rede);
  render(<Tela {...props(true)} />);
  await bater();
  expect(fila()).toHaveLength(1);
  expect(screen.getByText(/1 marcação guardada/)).toBeTruthy();

  rede.mockResolvedValueOnce({ status: 500, json: async () => ({}) });
  await act(async () => { window.dispatchEvent(new Event('online')); });
  expect(fila()).toHaveLength(1); // o servidor falhou: não perde

  rede.mockResolvedValueOnce({ status: 201, json: async () => ({ marcacao: { id: 'm1', nsr: 1, tipo: 'ENTRADA', momento: '2026-11-10T08:00:00-03:00', revisar: true } }) });
  await act(async () => { window.dispatchEvent(new Event('online')); });
  await waitFor(() => expect(fila()).toHaveLength(0));
  expect(JSON.parse((rede.mock.calls.at(-1)?.[1] as { body: string }).body)).toMatchObject({ offline: true, lat: -28.3 });
});

it('na empresa que não aceita, nada fica guardado', async () => {
  vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('offline')));
  render(<Tela {...props(false)} />);
  await bater();
  expect(fila()).toHaveLength(0);
});
