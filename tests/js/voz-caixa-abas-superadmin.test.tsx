// /voz-do-cliente — acesso pelo Super Admin (UC-VOZ-18, pedido [W] 2026-12-22).

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', async (original) => ({
  ...(await original<typeof import('@inertiajs/react')>()),
  Head: () => null,
  usePage: () => ({
    url: '/voz-do-cliente',
    props: {
      shell: {
        menu: [
          {
            label: 'Super Admin',
            href: '/superadmin',
            ghosts: [
              { key: 'visao', label: 'Visão geral', href: '/superadmin' },
              { key: 'comunicador', label: 'Comunicador', href: '/superadmin/communicator' },
              { key: 'voz', label: 'Voz do Cliente', href: '/voz-do-cliente' },
            ],
          },
        ],
      },
    },
  }),
}));

vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));

import Caixa from '@/Pages/VozDoCliente/Caixa';

const base = {
  filtro: null,
  limiar_alta: 3,
  contagem: { total: 0, pending: 0, triaged: 0, closed: 0, alta: 0 },
};

afterEach(cleanup);

describe('UC-VOZ-18 · /voz-do-cliente', () => {
  it('para o superadmin mostra as abas do Super Admin, com Voz do Cliente marcada', () => {
    render(<Caixa {...base} todas_empresas />);
    expect(screen.getByRole('tab', { name: 'Comunicador' })).toBeTruthy();
    expect(screen.getByRole('tab', { name: 'Voz do Cliente' }).getAttribute('aria-selected')).toBe('true');
  });

  it('para quem só tria não mostra as abas do Super Admin', () => {
    render(<Caixa {...base} />);
    expect(screen.queryByRole('tab')).toBeNull();
  });
});
