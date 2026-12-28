/**
 * "Trocar sem parar" pergunta na janela do sistema, não na do navegador, e só troca depois do sim.
 *
 * @covers-us US-CONN-001
 *
 * Contrato: Modules/Connector/Resources/js/Pages/Api/Index.casos.md (UC-CONN-29).
 */
import * as React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

const { post } = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  router: { post, delete: vi.fn(), replaceProp: vi.fn(), reload: vi.fn() },
  Link: (p: { children: React.ReactNode }) => p.children,
  useForm: (inicial: object) => ({ data: inicial, errors: {}, processing: false, reset: vi.fn(), clearErrors: vi.fn(), setData: vi.fn(), transform: vi.fn(), post: vi.fn(), put: vi.fn() }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: (p: { children: React.ReactNode }) => p.children }));
vi.mock('@/Components/shared/SuperadminTabs', () => ({ default: () => null }));
vi.mock('@/Components/shared/PageHeaderTabs', () => ({ default: () => null }));

import Tela from '../../Modules/Connector/Resources/js/Pages/Api/Index';

const client = { id: 7, name: 'App do técnico', user_name: 'Ana', created_at: '2026-12-01', active_tokens_24h: 0, tokens: [], tokens_resto: 0, regras: null, uso: null };
const props = {
  clients: [client], is_demo: false, endpoints_count: 0, credencial: null, areas: [], endpoints: [], modulo: { instalado: true, versao: '2.0', migracoes: 1 }, saude: [],
  webhooks: { destinos: [], avisos: [] }, webhook_eventos: [], webhook_segredo: null, empresa: { id: 98, nome: 'Loja Modelo' },
} as unknown as React.ComponentProps<typeof Tela>;

const pedirTroca = async () => {
  fireEvent.keyDown(screen.getByLabelText('Ações do client App do técnico'), { key: 'Enter' });
  fireEvent.click(await screen.findByText('Trocar sem parar'));
  return screen.findByRole('alertdialog');
};

describe('UC-CONN-29 · trocar a credencial sem parar', () => {
  const doNavegador = vi.fn(() => true);
  beforeEach(() => {
    post.mockReset();
    doNavegador.mockClear();
    window.history.replaceState(null, '', '/connector/client');
    vi.stubGlobal('confirm', doNavegador);
    vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
    Element.prototype.hasPointerCapture = vi.fn(() => false) as never;
    Element.prototype.scrollIntoView = vi.fn();
  });
  afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

  it('UC-CONN-29 · pergunta antes, dizendo qual credencial e por quantos dias a atual vale', async () => {
    render(<Tela {...props} />);
    const caixa = await pedirTroca();
    expect(caixa.textContent).toContain('App do técnico');
    expect(caixa.textContent).toContain('7 dias');
    expect(doNavegador).not.toHaveBeenCalled();
    expect(post).not.toHaveBeenCalled();
    fireEvent.click(within(caixa).getByText('Criar credencial nova'));
    expect(post.mock.calls[0]!.slice(0, 2)).toEqual(['/connector/client/7/trocar', { dias: 7 }]);
  });

  it('UC-CONN-29 · cancelar não troca nada', async () => {
    render(<Tela {...props} />);
    fireEvent.click(within(await pedirTroca()).getByText('Cancelar'));
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull());
    expect(post).not.toHaveBeenCalled();
  });
});
