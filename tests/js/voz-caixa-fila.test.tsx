// /voz-do-cliente — fila de chamados e chamado aberto (UC-VOZ-19 · UC-VOZ-20, redesenho [W] 2026-12-22).

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';

const { reload } = vi.hoisted(() => ({ reload: vi.fn() }));

vi.mock('@inertiajs/react', async (original) => ({
  ...(await original<typeof import('@inertiajs/react')>()),
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  router: { reload, get: vi.fn() },
  usePage: () => ({ url: '/voz-do-cliente', props: { shell: { menu: [] } } }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));

import Caixa from '@/Pages/VozDoCliente/Caixa';

const chamado = (id: number, extra = {}) => ({
  id, empresa: 'Empresa A', quando: new Date(Date.now() - 50 * 36e5).toISOString(), autor: 'Ana', texto: `texto ${id}`,
  onde: '/sells/create', tela: null, tipo: 'problema', canal: 'sistema', severidade: 1, status: 'pending' as const, us: null, ...extra,
});
const abrir = (data: ReturnType<typeof chamado>[], extra = {}) =>
  render(
    <Caixa
      filtro={null}
      todas_empresas
      limiar_alta={3}
      contagem={{ total: data.length, pending: data.length, triaged: 0, closed: 0, alta: 1 }}
      mais_antigo={data[0].quando}
      sinais={{ data, total: data.length, current_page: 1, last_page: 1, from: 1, to: data.length, links: [], ...extra }}
    />,
  );

afterEach(cleanup);

describe('UC-VOZ-20 · fila e chamado aberto', () => {
  it('abre o primeiro da fila e troca ao clicar em outro', () => {
    abrir([chamado(1), chamado(2)]);
    expect(within(screen.getByRole('article', { name: 'Chamado 1' })).getByText('texto 1')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: /texto 2/ }));
    expect(within(screen.getByRole('article', { name: 'Chamado 2' })).getByText('texto 2')).toBeTruthy();
    expect(screen.queryByRole('article', { name: 'Chamado 1' })).toBeNull();
  });

  it.each(['javascript:alert(1)', '//fora.example/x', '/\\fora.example', 'https://fora.example'])(
    'não transforma %s em link',
    (onde) => {
      abrir([chamado(1, { onde })]);
      expect(screen.queryByRole('link', { name: /Abrir esta tela/ })).toBeNull();
    },
  );

  it('caminho do próprio sistema vira link', () => {
    abrir([chamado(1)]);
    expect(screen.getByRole('link', { name: /Abrir esta tela/ }).getAttribute('href')).toBe('/sells/create');
  });

  it('pagina a fila sem recarregar o resto', () => {
    abrir([chamado(1)], { last_page: 2 });
    fireEvent.click(screen.getByRole('button', { name: 'Próxima' }));
    expect(reload).toHaveBeenCalledWith({ data: { page: 2 }, only: ['sinais'] });
  });
});

describe('UC-VOZ-19 · o topo', () => {
  it('diz quantos esperam, há quanto tempo e quantos são graves', () => {
    abrir([chamado(1), chamado(2)]);
    expect(screen.getByText('2 pendentes · o mais antigo há 2 dias · 1 de gravidade alta')).toBeTruthy();
  });
});
