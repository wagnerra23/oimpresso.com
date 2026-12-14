/**
 * Macros do atendimento (/atendimento/macros) — confirmação no DS e busca na lista.
 *
 * Contrato: Modules/Whatsapp/Resources/js/Pages/Atendimento/Macros/Index.casos.md (UC-MAC-05, UC-MAC-06).
 * Antes a remoção usava o `confirm()` do navegador (caixa fora do DS, botão "OK" sem verbo) e a
 * lista não tinha busca. O teste renderiza a tela de verdade, com o Inertia simulado.
 */
import * as React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const routerDelete = vi.fn();

vi.mock('@inertiajs/react', () => ({
  router: { delete: (...a: unknown[]) => routerDelete(...a), post: vi.fn(), put: vi.fn(), get: vi.fn(), reload: vi.fn() },
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => <a href={href} {...rest}>{children}</a>,
  usePage: () => ({ props: {} }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));

import MacrosIndex from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/Macros/Index';

const macros = [
  { id: 1, label: 'Saudação', shortcut: 'oi', body: 'Olá! Como posso ajudar?', actions_json: [{ type: 'add_tag' as const, tag_id: 3 }], used_count: 9, variants_count: 0, created_at: null, updated_at: null },
  { id: 2, label: 'Pedir CNPJ', shortcut: 'cnpj', body: 'Pode me passar o CNPJ da empresa?', actions_json: [], used_count: 2, variants_count: 1, created_at: null, updated_at: null },
];

beforeEach(() => {
  (globalThis as unknown as { route: (n: string) => string }).route = (n: string) => `/${n}`;
  routerDelete.mockReset();
});
afterEach(cleanup);

describe('Macros — confirmação e busca', () => {
  it('UC-MAC-05 · remover pede confirmação na própria tela; Cancelar não remove e confirmar remove', async () => {
    render(<MacrosIndex macros={macros} availableTags={[]} availableStatuses={[]} />);

    fireEvent.click(screen.getByRole('button', { name: 'Remover Saudação' }));
    const dialogo = await screen.findByRole('alertdialog');
    expect(dialogo.textContent).toContain('Remover a macro "Saudação"?');

    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull());
    expect(routerDelete).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: 'Remover Saudação' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Remover macro' }));
    await waitFor(() => expect(routerDelete).toHaveBeenCalledTimes(1));
    expect(routerDelete.mock.calls[0]?.[0]).toBe('/atendimento.macros.destroy');
  });

  it('UC-MAC-06 · a busca filtra por nome, /atalho ou texto e mostra quantas sobraram', () => {
    render(<MacrosIndex macros={macros} availableTags={[]} availableStatuses={[]} />);
    const busca = screen.getByRole('searchbox', { name: 'Buscar macro' });

    fireEvent.change(busca, { target: { value: '/cnpj' } });
    expect(screen.queryByText('Saudação')).toBeNull();
    expect(screen.getByText('Pedir CNPJ')).toBeTruthy();
    expect(screen.getByText('1 de 2')).toBeTruthy();

    fireEvent.change(busca, { target: { value: 'nada-casa' } });
    fireEvent.click(screen.getByRole('button', { name: 'Limpar busca' }));
    expect(screen.getByText('Saudação')).toBeTruthy();
    expect(screen.getByText('2 de 2')).toBeTruthy();
  });

  it('UC-MAC-06 · a coluna Ações mostra o efeito em português, não o código', () => {
    render(<MacrosIndex macros={macros} availableTags={[]} availableStatuses={[]} />);
    expect(screen.getByText('Aplica tag')).toBeTruthy();
    expect(screen.queryByText('add_tag')).toBeNull();
  });
});
