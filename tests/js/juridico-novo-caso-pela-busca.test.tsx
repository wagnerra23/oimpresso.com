// UC-ESCRIT-05: a busca do menu acha "Novo caso" e abre a tela com o diálogo pronto.
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';

const recarregar = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', async (original) => ({
  ...(await original<Record<string, unknown>>()),
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { reload: recarregar, visit: vi.fn(), get: vi.fn() },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));

import type React from 'react';
import Escritorio from '@/Pages/Juridico/Escritorio';

const props = { aviso: '', q: '', paginacao: { pagina: 1, paginas: 1, total: 0 }, casos: [], beneficios: [], tem_perfil_oab: true, clientes: undefined };
afterEach(() => { cleanup(); recarregar.mockClear(); });

it('UC-ESCRIT-05 · com ?novo=1 o diálogo abre sozinho e pede os clientes; sem ele, não', () => {
  window.history.pushState({}, '', '/juridico/escritorio?novo=1');
  render(<Escritorio {...props} />);
  expect(screen.getByRole('dialog', { name: 'Novo caso' })).toBeTruthy();
  expect(recarregar).toHaveBeenCalledWith({ only: ['clientes'] });
  cleanup();
  recarregar.mockClear();
  window.history.pushState({}, '', '/juridico/escritorio');
  render(<Escritorio {...props} />);
  expect(screen.queryByRole('dialog')).toBeNull();
  expect(recarregar).not.toHaveBeenCalled();
});
