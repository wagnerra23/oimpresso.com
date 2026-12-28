// Compras — os atalhos que o rodapé anuncia funcionam.
//
// Cobre UC-CMP-16 (resources/js/Pages/Compras/Index.casos.md). O rodapé dizia "/ buscar · Esc fechar
// drawer" e nenhum dos dois existia no código.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';

const router = vi.hoisted(() => ({ get: vi.fn(), visit: vi.fn(), delete: vi.fn(), reload: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  router,
  Link: ({ children, href }: { children?: ReactNode; href?: string }) => <a href={href}>{children}</a>,
  Deferred: ({ children }: { children?: ReactNode }) => <>{children}</>,
  usePage: () => ({ props: {}, url: '/compras' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children?: ReactNode }) => <>{children}</> }));

import ComprasIndex from '@/Pages/Compras/Index';

beforeEach(() => router.get.mockReset());
afterEach(cleanup);

function abrir(selected_id: number | null) {
  // `any` das props: o detalhe fica no estado "Carregando", que também é a gaveta aberta.
  const Pagina = ComprasIndex as unknown as (p: object) => JSX.Element;
  return render(
    <Pagina
      filters={{ q: 'aço', stage: 'received', sort: 'date', dir: 'desc', per_page: 25 }}
      selected_id={selected_id}
      permissions={{ create: true, update: true, delete: true }}
      kpis={null}
      rows={{ data: [], meta: { total: 0, current_page: 1, last_page: 1, per_page: 25, from: 0, to: 0 } }}
      summary={null}
      compra_detalhe={null}
    />,
  );
}
const busca = () => screen.getByPlaceholderText(/Buscar NF-e/) as HTMLInputElement;

describe('UC-CMP-16 · atalhos do rodapé de Compras', () => {
  it('UC-CMP-16 com o detalhe aberto, Esc fecha e mantém a busca e o estágio', () => {
    abrir(77);
    fireEvent.keyDown(document.body, { key: 'Escape' });
    expect(router.get).toHaveBeenCalledTimes(1);
    expect(router.get.mock.calls[0][0]).toBe('/compras');
    expect(router.get.mock.calls[0][1]).toEqual({ q: 'aço', stage: 'received' });
  });

  it('UC-CMP-16 sem detalhe aberto, Esc não pede nada ao servidor', () => {
    abrir(null);
    fireEvent.keyDown(document.body, { key: 'Escape' });
    expect(router.get).not.toHaveBeenCalled();
  });

  it('UC-CMP-16 com um menu aberto por cima, o primeiro Esc é do menu', () => {
    abrir(77);
    const menu = document.createElement('div');
    menu.setAttribute('role', 'menu');
    document.body.appendChild(menu);
    fireEvent.keyDown(document.body, { key: 'Escape' });
    expect(router.get).not.toHaveBeenCalled();
    menu.remove();
    fireEvent.keyDown(document.body, { key: 'Escape' });
    expect(router.get).toHaveBeenCalledTimes(1);
  });

  it('UC-CMP-16 a barra leva para a busca, e dentro dela continua sendo texto', () => {
    abrir(null);
    expect(fireEvent.keyDown(document.body, { key: '/' })).toBe(false);
    expect(document.activeElement).toBe(busca());
    expect(fireEvent.keyDown(busca(), { key: '/' })).toBe(true);
  });
});
