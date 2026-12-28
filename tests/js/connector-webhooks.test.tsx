/**
 * Aba Webhooks do Conector: o segredo não some antes da hora nem volta depois, e nada é enviado pela metade.
 *
 * @covers-us US-CONN-021
 *
 * Contrato: Modules/Connector/Resources/js/Pages/Api/Index.casos.md. Backend: ApiClientsPanelTest.php.
 */
import * as React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

const { post, apagar, replaceProp, erro, ok, form, enviar, reler } = vi.hoisted(() => ({
  enviar: vi.fn(), reler: vi.fn(), post: vi.fn(), apagar: vi.fn(), replaceProp: vi.fn(), erro: vi.fn(), ok: vi.fn(), form: { errors: {} as Record<string, string> },
}));
vi.mock('@inertiajs/react', async () => {
  const R = await import('react');
  return {
    router: { delete: apagar, replaceProp, post: enviar, reload: reler },
    useForm: (inicial: Record<string, unknown>) => {
      const [data, set] = R.useState(inicial);
      const t = R.useRef((d: Record<string, unknown>) => d);
      return {
        data, errors: form.errors, processing: false, reset: vi.fn(), clearErrors: vi.fn(),
        setData: (k: string | Record<string, unknown>, v?: unknown) => set(d => (typeof k === 'string' ? { ...d, [k]: v } : k)),
        transform: (f: typeof t.current) => { t.current = f; },
        post: (url: string, o: { onSuccess?: () => void }) => post(url, t.current(data), o),
      };
    },
  };
});
vi.mock('sonner', () => ({ toast: Object.assign(vi.fn(), { success: ok, error: erro }) }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: (p: { children: React.ReactNode }) => p.children }));
vi.mock('@/Components/shared/SuperadminTabs', () => ({ default: () => null }));
vi.mock('@/Components/shared/PageHeaderTabs', () => ({
  default: (p: { ghosts: { key: string; label: string }[]; onGhostChange: (k: string) => void }) => <>{p.ghosts.map(g => <button key={g.key} onClick={() => p.onGhostChange(g.key)}>aba {g.label}</button>)}</>,
}));

import Tela from '../../Modules/Connector/Resources/js/Pages/Api/Index';

const venda = { chave: 'venda.finalizada', nome: 'Venda finalizada', vai: 'Número e total' };
const conversa = { chave: 'conversa.situacao', nome: 'Conversa do atendimento mudou', vai: 'O que mudou' };
const destino = { id: 7, empresa: 'Loja Modelo', url: 'https://erp.example/aviso', avisa: ['Venda finalizada'], ativo: true, criado: '02/12/2026', ultimo_aviso: null };
const segredo = { empresa: 'Loja Modelo', url: 'https://erp.example/aviso', segredo: 'abc123segredo' };
const props = (mais: object = {}) => ({
  clients: [], is_demo: false, endpoints_count: 0, credencial: null, endpoints: [], modulo: { instalado: true, versao: '2.0', migracoes: 1 }, saude: [],
  webhooks: { destinos: [destino], avisos: [] }, webhook_eventos: [venda, conversa], webhook_segredo: null, empresa: { id: 98, nome: 'Loja Modelo' }, ...mais,
}) as unknown as React.ComponentProps<typeof Tela>;

beforeEach(() => {
  [post, apagar, replaceProp, erro, ok, enviar, reler].forEach(f => f.mockReset());
  form.errors = {};
  window.history.replaceState(null, '', '/connector/client?aba=webhooks');
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  Element.prototype.hasPointerCapture = vi.fn(() => false) as never;
  Element.prototype.scrollIntoView = vi.fn();
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('US-CONN-021 · aba Webhooks', () => {
  it('UC-CONN-36 · só cadastra com endereço https e pelo menos um aviso, e leva a empresa da tela', () => {
    render(<Tela {...props()} />);
    fireEvent.click(screen.getByText('Cadastrar destino'));
    const campo = screen.getByLabelText('Endereço que recebe o aviso');
    fireEvent.change(campo, { target: { value: 'http://erp.example' } });
    fireEvent.click(screen.getByLabelText('Venda finalizada')); // já vem marcada: desmarca
    fireEvent.click(screen.getByText('Cadastrar'));
    expect(post).not.toHaveBeenCalled();
    expect(screen.getByText('Use um endereço completo que comece com https://')).toBeTruthy();
    expect(screen.getByText('Escolha pelo menos um aviso.')).toBeTruthy();

    fireEvent.change(campo, { target: { value: ' https://erp.example/novo ' } });
    fireEvent.click(screen.getByLabelText('Conversa do atendimento mudou'));
    fireEvent.click(screen.getByText('Cadastrar'));
    expect(post.mock.calls[0]!.slice(0, 2)).toEqual(['/connector/webhooks', { empresa_id: 98, url: 'https://erp.example/novo', eventos: ['conversa.situacao'] }]);
  });

  it('UC-CONN-31 · a recusa do servidor aparece no formulário, que continua aberto', () => {
    form.errors = { empresa_id: 'A empresa ativa mudou desde que esta tela foi aberta.', url: 'Esse endereço já está cadastrado e ativo.' };
    render(<Tela {...props()} />);
    fireEvent.click(screen.getByText('Cadastrar destino'));
    expect(screen.getByText('A empresa ativa mudou desde que esta tela foi aberta.')).toBeTruthy();
    expect(screen.getByText('Esse endereço já está cadastrado e ativo.')).toBeTruthy();
  });

  it('UC-CONN-37 · o segredo fica até fechar, sai do histórico do navegador e não volta', () => {
    const { rerender } = render(<Tela {...props({ webhook_segredo: segredo })} />);
    expect(replaceProp).toHaveBeenCalledWith('webhook_segredo', null);
    rerender(<Tela {...props()} />); // desativou outro destino: a página voltou sem o segredo
    fireEvent.click(screen.getByText('aba Módulo'));
    fireEvent.click(screen.getByText('aba Webhooks'));
    expect(screen.getByText('abc123segredo')).toBeTruthy();

    fireEvent.click(screen.getByText('Fechar'));
    fireEvent.click(screen.getByText('aba Módulo'));
    fireEvent.click(screen.getByText('aba Webhooks'));
    expect(screen.queryByText('abc123segredo')).toBeNull();
  });

  it('UC-CONN-37 · se a cópia falhar, a pessoa sabe', async () => {
    const writeText = vi.fn().mockRejectedValueOnce(new Error('x')).mockResolvedValueOnce(undefined);
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    render(<Tela {...props({ webhook_segredo: segredo })} />);
    fireEvent.click(screen.getByLabelText('Copiar segredo'));
    await waitFor(() => expect(erro).toHaveBeenCalled());
    fireEvent.click(screen.getByLabelText('Copiar segredo'));
    await waitFor(() => expect(ok).toHaveBeenCalledWith('Segredo copiado.'));
  });

  it('UC-CONN-35 · desativar pede confirmação, e destino desativado não tem o que desativar', async () => {
    render(<Tela {...props({ webhooks: { destinos: [destino, { ...destino, id: 8, url: 'https://velho.example', ativo: false }], avisos: [] } })} />);
    expect(screen.queryByLabelText('Ações do destino https://velho.example')).toBeNull();
    fireEvent.keyDown(screen.getByLabelText('Ações do destino https://erp.example/aviso'), { key: 'Enter' });
    fireEvent.click(await screen.findByText('Desativar destino'));
    const caixa = await screen.findByRole('alertdialog');
    expect(apagar).not.toHaveBeenCalled();
    expect(within(caixa).getByText('Desativar destino').dataset.variant).toBe('destructive');
    fireEvent.click(within(caixa).getByText('Desativar destino'));
    expect(apagar.mock.calls[0]![0]).toBe('/connector/webhooks/7');
  });

  it('UC-CONN-34 · na demonstração não há como cadastrar', () => {
    render(<Tela {...props({ is_demo: true, webhooks: { destinos: [], avisos: [] } })} />);
    expect(screen.getByText('Webhooks desligados na demonstração')).toBeTruthy();
    expect(screen.queryByText('Cadastrar destino')).toBeNull();
  });

  it('UC-CONN-50 · só o aviso que falhou tem "Enviar de novo", e o filtro mostra os não entregues', () => {
    const aviso = { quando: '25/12/2026 10:00', url: destino.url, detalhe: 'HTTP 503', tentativas: 5 };
    render(<Tela {...props({ webhooks: { destinos: [destino], avisos: [
      { ...aviso, id: 1, aviso: 'Venda V1 finalizada', situacao: 'falhou', pode_reenviar: true },
      { ...aviso, id: 2, aviso: 'Venda V2 finalizada', situacao: 'entregue', pode_reenviar: false },
    ], historico: { so_falhas: false, ate: 20, total: 130, falharam: 1, proximo: 100 } } })} />);
    expect(screen.getAllByText('Enviar de novo')).toHaveLength(1);
    fireEvent.click(screen.getByLabelText('Enviar de novo: Venda V1 finalizada'));
    expect(enviar.mock.calls[0]![0]).toBe('/connector/webhooks/avisos/1/enviar');
    fireEvent.click(screen.getByText('Ver só os não entregues (1)'));
    expect(reler.mock.calls[0]![0]).toMatchObject({ only: ['webhooks'], data: { avisos: 'falhou' } });
    fireEvent.click(screen.getByText('Ver mais antigos'));
    expect(reler.mock.calls[1]![0].data.ate).toBe(100);
  });
});
