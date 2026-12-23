// /voz-do-cliente se chama "Chamados" (UC-VOZ-18, [W] 2026-12-22 · nome da ADR 0495).

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', async (original) => ({
  ...(await original<typeof import('@inertiajs/react')>()),
  Head: () => null,
  usePage: () => ({ url: '/voz-do-cliente', props: { shell: { menu: [] } } }),
}));

vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));

import Caixa from '@/Pages/VozDoCliente/Caixa';

const base = {
  filtro: { situacao: 'pending' as const, modulo: '', busca: '', mostrar: 20, chamado: null },
  contagem: { pending: 0, triaged: 0, closed: 0 },
};

afterEach(cleanup);

describe('UC-VOZ-18 · /voz-do-cliente', () => {
  it.each([[true], [false]])('o título é Chamados e o texto não nega o chamado (todas as empresas: %s)', (todas) => {
    render(<Caixa {...base} todas_empresas={todas} />);
    expect(screen.getByRole('heading', { level: 1 }).textContent).toContain('Chamados');
    expect(document.body.textContent).not.toContain('Voz do Cliente');
    expect(document.body.textContent).not.toContain('não abre chamado');
  });
});
