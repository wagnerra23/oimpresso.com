// Consulta de vendas — "Cancelar venda…" no menu da linha abre a gaveta já na confirmação.
//
// Cobre UC-SIDX-43 (resources/js/Pages/Sells/Index.casos.md). A ação, a permissão e a recusa são as do
// painel Etapa da gaveta; aqui se confere que o menu chega nelas e não cria outro caminho.
//
// Comando: npx vitest run tests/js/sells-cancelar-pela-lista.test.tsx
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';

const avisos = vi.hoisted(() => ({ error: vi.fn(), success: vi.fn() }));
vi.mock('sonner', () => ({ toast: avisos }));
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: {}, url: '/sells' }),
  Link: ({ href, children, ...resto }: { href: string; children: ReactNode }) => <a href={href} {...resto}>{children}</a>,
}));

import FsmActionPanel from '@/Pages/Sells/_components/FsmActionPanel';
import { AcoesDaVenda, type SaleRow } from '@/Pages/Sells/_components/SellsTabelaUnificada';

const linha = (extra: Partial<SaleRow> = {}) => ({ id: 42, invoice_no: 'V-0042', status: 'final', payment_status: 'due', current_stage_key: 'aprovado', ...extra }) as unknown as SaleRow;
const acao = (key: string, label: string, destino: string, can_execute = true) => ({
  key, label, target_stage: { key: destino, name: destino, color: null }, is_critical: true, requires_confirmation: true, exige_motivo: false, has_side_effect: true, can_execute,
});
const painel = (actions: unknown[]) => ({
  transaction_id: 42, in_pipeline: true, current_stage: { key: 'aprovado', name: 'Aprovado', color: null }, process: { name: 'Venda' }, actions,
  stages: [
    { key: 'aprovado', name: 'Aprovado', is_terminal: false, is_cancelled: false }, { key: 'faturado', name: 'Faturado', is_terminal: false, is_cancelled: false },
    { key: 'perdido', name: 'Perdido', is_terminal: true, is_cancelled: true }, { key: 'cancelada', name: 'Cancelada', is_terminal: true, is_cancelled: true },
  ],
});
function servidor(actions: unknown[], resposta: { status: number; corpo: unknown } = { status: 200, corpo: { ok: true } }) {
  const f = vi.fn(async (url: string, init?: RequestInit) => {
    if (init?.method === 'POST') return { ok: resposta.status < 400, status: resposta.status, json: async () => resposta.corpo };
    return { ok: true, status: 200, json: async () => painel(actions) };
  });
  vi.stubGlobal('fetch', f);
  return f;
}
function menu(row: SaleRow, onCancelar?: () => void) {
  render(<AcoesDaVenda row={row} onView={() => {}} onChange={() => {}} onCancelar={onCancelar} />);
  fireEvent.keyDown(screen.getByRole('button', { name: 'Ações da venda' }), { key: 'Enter' });
}
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
  avisos.error.mockClear();
});

describe('UC-SIDX-43 · cancelar a venda pelo menu da linha', () => {
  it('a venda que segue as etapas oferece "Cancelar venda…", e o clique só abre a confirmação', () => {
    const onCancelar = vi.fn();
    const f = servidor([]);
    menu(linha(), onCancelar);
    fireEvent.click(screen.getByRole('menuitem', { name: 'Cancelar venda…' }));
    expect(onCancelar).toHaveBeenCalledTimes(1);
    expect(f).not.toHaveBeenCalled();
  });

  it.each([['rascunho', { status: 'draft' }], ['cancelada', { status: 'cancelled' }], ['venda fora das etapas', { current_stage_key: null }]])('%s não oferece', (_n, extra) => {
    menu(linha(extra as Partial<SaleRow>), vi.fn());
    expect(screen.queryByRole('menuitem', { name: 'Cancelar venda…' })).toBeNull();
    expect(screen.getByRole('menuitem', { name: /Excluir/ })).toBeTruthy();
  });

  it('UC-SIDX-48 quem não pode cancelar não lê "Cancelar venda…", e a bonificação não oferece pagamento', () => {
    menu(linha({ pode_cancelar: false, bonificacao: true } as Partial<SaleRow>), vi.fn());
    expect(screen.queryByRole('menuitem', { name: 'Cancelar venda…' })).toBeNull();
    expect(screen.queryByRole('menuitem', { name: 'Adicionar pagamento' })).toBeNull();
    cleanup();
    menu(linha({ pode_cancelar: true } as Partial<SaleRow>), vi.fn());
    expect(screen.getByRole('menuitem', { name: 'Adicionar pagamento' })).toBeTruthy();
    expect(screen.getByRole('menuitem', { name: 'Cancelar venda…' })).toBeTruthy();
  });

  it('abre já perguntando, com a ação de cancelar da venda, e só executa depois de "Cancelar a venda"', async () => {
    const f = servidor([acao('faturar', 'Faturar', 'faturado'), acao('marcar_perdido', 'Marcar perdido', 'perdido'), acao('cancelar_venda', 'Cancelar venda', 'cancelada')]);
    render(<FsmActionPanel saleId={42} enabled variante="etapa" cancelarAoAbrir />);
    expect(await screen.findByText('Cancelar esta venda?')).toBeTruthy();
    expect(document.body.textContent).toContain('O estoque volta e a conta a receber é cancelada.');
    expect(f.mock.calls.filter(([, i]) => i?.method === 'POST')).toHaveLength(0);

    fireEvent.change(screen.getByLabelText(/Motivo/), { target: { value: 'Cliente desistiu' } });
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar a venda' }));
    await waitFor(() => expect(f.mock.calls.some(([, i]) => i?.method === 'POST')).toBe(true));
    const [url, init] = f.mock.calls.find(([, i]) => i?.method === 'POST')!;
    expect(url).toBe('/sells/42/fsm-action');
    expect(JSON.parse(String(init!.body))).toEqual({ action_key: 'cancelar_venda', payload: { motivo: 'Cliente desistiu' } });
  });

  it('com dinheiro recebido, o motivo do servidor aparece e a pergunta continua aberta', async () => {
    servidor([acao('cancelar_venda', 'Cancelar venda', 'cancelada')], { status: 422, corpo: { error: 'A venda tem R$ 100,00 recebidos.' } });
    render(<FsmActionPanel saleId={42} enabled variante="etapa" cancelarAoAbrir />);
    fireEvent.click(within((await screen.findByText('Cancelar esta venda?')).closest('.max-w-md') as HTMLElement).getByRole('button', { name: 'Cancelar a venda' }));
    await waitFor(() => expect(avisos.error).toHaveBeenCalledWith('A venda tem R$ 100,00 recebidos.'));
    expect(screen.getByText('Cancelar esta venda?')).toBeTruthy();
  });

  it('sem permissão ou sem essa ação na etapa, avisa e não pergunta', async () => {
    servidor([acao('cancelar_venda', 'Cancelar venda', 'cancelada', false)]);
    render(<FsmActionPanel saleId={42} enabled variante="etapa" cancelarAoAbrir />);
    await waitFor(() => expect(avisos.error).toHaveBeenCalledWith('Você não tem permissão para cancelar esta venda.'));
    expect(screen.queryByText('Cancelar esta venda?')).toBeNull();
    cleanup();
    servidor([acao('faturar', 'Faturar', 'faturado')]);
    render(<FsmActionPanel saleId={42} enabled variante="etapa" cancelarAoAbrir />);
    await waitFor(() => expect(avisos.error).toHaveBeenCalledWith('Esta venda não pode ser cancelada na etapa em que está.'));
  });
});
