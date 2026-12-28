import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { visit: vi.fn(), get: vi.fn(), post: vi.fn(), reload: vi.fn() },
  usePage: () => ({ props: {}, url: '/fiscal/sped' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import Sped from '@/Pages/Fiscal/Sped';
import SpedSaldos from '@/Pages/Fiscal/_components/SpedSaldos';

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const resumo = { itens: 3, com_terceiros: 1, de_terceiros: 0, avisos: ['Confira o tipo de cada item.'], guardado: false,
  correcoes: [{ dia: '2026-10-31', codigo: 'VINIL', a_mais: 0, a_menos: 4 }] };

it('UC-FSPED-30 · a tela mostra os saldos e a correção, e guarda o arquivo entregue', async () => {
  const fetch = vi.fn(async (url: string) => ({ ok: true, json: async () => (url.includes('entregue') ? { mes: '11/2026', saldos: 3 } : resumo) }));
  vi.stubGlobal('fetch', fetch);
  render(<SpedSaldos mesIso="2026-11" rotulo="nov/26" />);
  fireEvent.click(screen.getByRole('button', { name: /Saldos de estoque/ }));
  expect(await screen.findByText(/VINIL, em 31\/10\/2026: 4 a menos/)).toBeTruthy();
  expect(screen.getByText('Confira o tipo de cada item.')).toBeTruthy();
  expect(fetch).toHaveBeenCalledWith('/fiscal/sped/saldos/2026/11', expect.anything());

  fireEvent.change(screen.getByLabelText(/Guardar o arquivo entregue/), { target: { files: [new File(['|0000|'], 'sped.txt')] } });
  expect(await screen.findByText('Arquivo de 11/2026 guardado, com 3 saldos.')).toBeTruthy();
});

it('UC-FSPED-36 · trocar o arquivo já guardado só vai depois da confirmação', async () => {
  const corpos: FormData[] = [];
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
    if (!url.includes('entregue')) return { ok: true, status: 200, json: async () => resumo };
    const corpo = init?.body as FormData;
    corpos.push(corpo);
    return corpo.has('substituir')
      ? { ok: true, status: 200, json: async () => ({ mes: '11/2026', saldos: 3 }) }
      : { ok: false, status: 409, json: async () => ({ confirmar: true, message: 'Já há outro arquivo de 11/2026 guardado.' }) };
  }));
  render(<SpedSaldos mesIso="2026-11" rotulo="nov/26" />);
  fireEvent.click(screen.getByRole('button', { name: /Saldos de estoque/ }));
  fireEvent.change(await screen.findByLabelText(/Guardar o arquivo entregue/), { target: { files: [new File(['|0000|'], 'sped.txt')] } });
  expect(await screen.findByText('Já há outro arquivo de 11/2026 guardado.')).toBeTruthy();
  expect(corpos).toHaveLength(1);
  expect(corpos[0]!.get('mes')).toBe('2026-11');

  fireEvent.click(screen.getByRole('button', { name: 'Trocar pelo novo' }));
  expect(await screen.findByText('Arquivo de 11/2026 guardado, com 3 saldos.')).toBeTruthy();
  expect(corpos).toHaveLength(2);
});

it('UC-FSPED-38 · trocar de mês durante a leitura não mostra os números do mês anterior', async () => {
  let responder: (v: unknown) => void = () => {};
  vi.stubGlobal('fetch', vi.fn(() => new Promise((r) => { responder = r; })));
  const periodo = (mesIso: string, mes: string) => ({ mesIso, mes, notasAutorizadas: 1, valorAutorizado: 1, status: 'pronto' as const, prazoEntrega: null, checagens: [] });
  render(<Sped periodos={[periodo('2026-11', '11/2026'), periodo('2026-10', '10/2026')]} saldos notice="" previaTxt={null}
    referenciaArquivo={{ disponivel: false, origem: '', bytes: null, linhas: null, sha256: null, emitente: null, blocos: [], amostra: [] }}
    validacaoExterna={{ golden: { presente: false, bytes: null, linhas: null, sha256: null, origem: '' }, pvaSmoke: { executado: false, origem: '' }, apuracaoIcms: { noArquivo: false }, backlog: [] }}
    bypassSuperadmin={{ disponivel: false, travaGlobalLigada: false, reativadaNaSessao: false }} />);
  fireEvent.click(screen.getByRole('button', { name: /Saldos de estoque/ }));
  expect(screen.getByRole('button', { name: /Lendo/ })).toBeTruthy();
  fireEvent.click(screen.getByLabelText('Selecionar competência 10/2026'));
  await act(async () => { responder({ ok: true, status: 200, json: async () => resumo }); });
  expect(screen.queryByText(/VINIL/)).toBeNull();
  expect(screen.getByRole('button', { name: /Saldos de estoque/ })).toBeTruthy();
});

it('UC-FSPED-31 · quando o sistema recusa, a tela diz o motivo', async () => {
  vi.stubGlobal('fetch', vi.fn(async () => ({ ok: false, status: 422, json: async () => ({ message: 'O mês ainda não terminou: o saldo é o do último dia.' }) })));
  render(<SpedSaldos mesIso="2026-12" rotulo="dez/26" />);
  fireEvent.click(screen.getByRole('button', { name: /Saldos de estoque/ }));
  expect((await screen.findByRole('alert')).textContent).toContain('ainda não terminou');
});
