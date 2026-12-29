/**
 * Exclusão que o servidor não confirma fica dita na tela, e copiar só diz "copiado" quando copiou.
 *
 * @covers-us US-CONN-001
 *
 * Contrato: Modules/Connector/Resources/js/Pages/Api/Index.casos.md (UC-CONN-60).
 */
import * as React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

const { excluir, certo, erro } = vi.hoisted(() => ({ excluir: vi.fn(), certo: vi.fn(), erro: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  router: { post: vi.fn(), delete: excluir, replaceProp: vi.fn(), reload: vi.fn() },
  Link: (p: { children: React.ReactNode }) => p.children,
  useForm: (inicial: object) => ({ data: inicial, errors: {}, processing: false, reset: vi.fn(), clearErrors: vi.fn(), setData: vi.fn(), transform: vi.fn(), post: vi.fn(), put: vi.fn() }),
}));
vi.mock('sonner', () => ({ toast: { success: certo, error: erro } }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: (p: { children: React.ReactNode }) => p.children }));
vi.mock('@/Components/shared/SuperadminTabs', () => ({ default: () => null }));
vi.mock('@/Components/shared/PageHeaderTabs', () => ({ default: () => null }));

import Tela from '../../Modules/Connector/Resources/js/Pages/Api/Index';

const client = { id: 7, name: 'App do técnico', user_name: 'Ana', created_at: '2026-12-01', active_tokens_24h: 0, tokens: [], tokens_resto: 0, regras: null, uso: null };
const props = {
  clients: [client], is_demo: false, endpoints_count: 0, credencial: null, areas: [], endpoints: [], modulo: { instalado: true, versao: '2.0', migracoes: 1 }, saude: [],
  webhooks: { destinos: [], avisos: [] }, webhook_eventos: [], webhook_segredo: null, empresa: { id: 98, nome: 'Loja Modelo' },
} as unknown as React.ComponentProps<typeof Tela>;

const menu = async (item: string) => {
  fireEvent.keyDown(screen.getByLabelText('Ações do client App do técnico'), { key: 'Enter' });
  fireEvent.click(await screen.findByText(item));
};
const confirmar = async (flash: object) => {
  excluir.mockImplementation((_url: string, o: { onSuccess: (p: object) => void }) => o.onSuccess({ props: { flash } }));
  render(<Tela {...props} />);
  await menu('Excluir client');
  fireEvent.click(within(await screen.findByRole('alertdialog')).getByText('Excluir client'));
  await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull());
};

describe('UC-CONN-60 · exclusão recusada fica dita na tela', () => {
  beforeEach(() => {
    [excluir, certo, erro].forEach((f) => f.mockReset());
    window.history.replaceState(null, '', '/connector/client');
    vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
    Element.prototype.hasPointerCapture = vi.fn(() => false) as never;
    Element.prototype.scrollIntoView = vi.fn();
  });
  afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

  it('UC-CONN-60 · diz qual credencial não saiu e "Tentar de novo" volta à confirmação', async () => {
    await confirmar({ error: 'Algo deu errado' });
    expect(screen.getByRole('alert').textContent).toContain('“App do técnico” não foi excluído');
    fireEvent.click(screen.getByText('Tentar de novo'));
    expect((await screen.findByRole('alertdialog')).textContent).toContain('App do técnico');
    expect(excluir).toHaveBeenCalledTimes(1);
  });

  it('o botão que confirma a exclusão tem a cor de perigo, não a do botão comum', async () => {
    render(<Tela {...props} />);
    await menu('Excluir client');
    const botao = within(await screen.findByRole('alertdialog')).getByText('Excluir client');
    expect(botao.className.split(/\s+/)).toContain('bg-destructive');
    expect(botao.className.split(/\s+/)).not.toContain('bg-primary');
  });

  it('UC-CONN-60 · exclusão confirmada não deixa aviso', async () => {
    await confirmar({ success: 'Excluído' });
    expect(excluir).toHaveBeenCalledTimes(1);
    expect(screen.queryByRole('alert')).toBeNull();
  });

  it('UC-CONN-60 · copiar só diz que copiou quando o navegador confirmou', async () => {
    const escrever = vi.fn().mockResolvedValueOnce(undefined).mockRejectedValueOnce(new Error('sem permissão'));
    vi.stubGlobal('navigator', Object.assign(Object.create(navigator), { clipboard: { writeText: escrever } }));
    render(<Tela {...props} />);
    await menu('Copiar o ID do client');
    await waitFor(() => expect(certo).toHaveBeenCalledWith('client_id copiado.'));
    await menu('Copiar o ID do client');
    await waitFor(() => expect(erro).toHaveBeenCalledTimes(1));
    expect(certo).toHaveBeenCalledTimes(1);
  });
});
