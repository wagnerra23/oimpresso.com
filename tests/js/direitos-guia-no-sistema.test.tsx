// UC-DRG-04: o guia abre com o menu para quem entrou no sistema, e segue público e leve para os outros.
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({ Head: () => null, usePage: () => ({ url: '/meus-direitos/guia', props: {} }) }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div data-testid="sistema"><main>{children}</main></div> }));

import type React from 'react';
import Guia from '@/Pages/Direitos/Public/Guia';

const props = { secoes: [], perguntas: [], direitos: [], links: [], aviso: 'Conteúdo educativo.', versao: { guia: '1', checklist: '1' }, premium: false };
afterEach(cleanup);

/** Como o Inertia faz: chama com as props para saber o formato, depois com a página. */
const abrir = (p: React.ComponentProps<typeof Guia>) => {
  expect(Guia.layout(p)).toHaveProperty('props');
  render(Guia.layout(<Guia {...p} />));
};

it('UC-DRG-04 · dentro do sistema: menu, um <main> só e o título das outras telas', async () => {
  abrir({ ...props, no_sistema: true });
  expect(await screen.findByTestId('sistema')).toBeTruthy();
  expect(screen.getAllByRole('main')).toHaveLength(1);
  expect(screen.getByRole('heading', { level: 1 }).textContent).toBe('Direitos · Guia de direitos');
});

it('UC-DRG-04 · sem login: a página pública de sempre, sem menu', () => {
  abrir(props);
  expect(screen.queryByTestId('sistema')).toBeNull();
  expect(screen.getAllByRole('main')).toHaveLength(1);
  expect(screen.getByRole('heading', { level: 1 }).textContent).toBe('Meus direitos com fibromialgia');
});
