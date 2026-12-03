// @covers-us US-LC-016
// UC-SB-21 — profissional em várias associações troca a empresa ativa pelo seletor da sidebar
// (ADR 0472 · US-LC-016 · C3-01). O CompanyPicker já existia com um `alert` de "em breve"; o item
// que o servidor marca com `trocaUrl` agora faz POST nele. Item sem `trocaUrl` (superadmin, Fase 4
// do cockpit) segue como antes. Assert relacional: o POST só sai no clique, e só para a escolhida.

import { render, screen, fireEvent, cleanup } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const post = vi.fn();

vi.mock('@inertiajs/react', () => ({
  router: { post: (...args: unknown[]) => post(...args) },
  usePage: () => ({ props: {} }),
}));

import { CompanyPicker } from '@/Components/cockpit/Sidebar';
import type { BusinessOpt } from '@/Components/cockpit/shared';

const ASSOCIACOES: BusinessOpt[] = [
  { id: 98, nome: 'Associação Origem Fictícia', iniciais: 'AO', ativa: true, trocaUrl: null },
  { id: 99, nome: 'Associação Convidante Fictícia', iniciais: 'AC', ativa: false, trocaUrl: '/profissional/empresas/99/entrar' },
];

beforeEach(() => post.mockClear());
afterEach(cleanup);

describe('seletor de empresa — profissional vinculado a mais de uma associação', () => {
  it('UC-SB-21 · escolher a outra associação faz POST na troca dela; a ativa não faz nada', () => {
    const alerta = vi.spyOn(window, 'alert').mockImplementation(() => undefined);
    render(<CompanyPicker businesses={ASSOCIACOES} fallbackNome="Associação" />);
    expect(post).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: /trocar de empresa/i }));
    fireEvent.click(screen.getByRole('menuitemradio', { name: /Convidante/ }));
    expect(post).toHaveBeenCalledTimes(1);
    expect(post).toHaveBeenCalledWith('/profissional/empresas/99/entrar');
    expect(alerta).not.toHaveBeenCalled();

    // A ativa fecha o menu sem trocar.
    fireEvent.click(screen.getByRole('button', { name: /trocar de empresa/i }));
    fireEvent.click(screen.getByRole('menuitemradio', { name: /Origem/ }));
    expect(post).toHaveBeenCalledTimes(1);
    alerta.mockRestore();
  });
});