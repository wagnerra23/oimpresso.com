// Sells/Show — excluir pede confirmação no AlertDialog do DS; falha de impressão vira toast.
//
// Âncora: PRE-MERGE-UI / Constituição UI v2 (confirmações e avisos pelos componentes do DS,
// não `window.confirm`/`window.alert`) e PT-01 §Estados (erro com caminho de saída). O
// servidor do DELETE é o mesmo de antes (SellPosController::destroy, coberto no Pest).

import { describe, it, expect, afterEach, beforeEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, waitFor, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Deferred: () => null,
  Head: () => null,
  Link: ({ href, children, ...rest }: any) => <a href={href} {...rest}>{children}</a>,
  router: { visit: vi.fn(), reload: vi.fn() },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <div>{children}</div> }));
vi.mock('@/Pages/Sells/_components/VdNextActionPanel', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/FsmActionPanel', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/VdNfeEmitModal', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/VdNfseEmitModal', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/SaleReciboPrint80mm', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/SaleOrcamentoA4', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/SellsCheatSheet', () => ({ default: () => null, SELLS_SHOW_SHORTCUTS: [] }));
vi.mock('@/Pages/Sells/_components/SaleTimeline', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/SaleJourneyStepper', () => ({ default: () => null }));
vi.mock('@/Components/shared/MercosulPlate', () => ({ default: () => null }));
vi.mock('@/Components/shared/KpiCard', () => ({ default: ({ label }: any) => <div>{label}</div> }));
vi.mock('@/Components/shared/EmptyState', () => ({ default: ({ title }: any) => <p>{title}</p> }));
const toastErro = vi.fn();
vi.mock('sonner', () => ({ toast: { error: (...a: unknown[]) => toastErro(...a), success: vi.fn() } }));

import Show from '@/Pages/Sells/Show';

const props = {
  saleId: 7,
  headline: {
    id: 7,
    invoice_no: 'V-7',
    transaction_date: '2026-11-30 10:00:00',
    final_total: 10,
    total_paid: 10,
    payment_status: 'paid',
    status: 'final',
    current_stage_key: null,
    customer: null,
    location: null,
  },
  permissions: { edit: false, delete: true, print: false },
  urls: { edit: '/sells/7/edit', destroy: '/sells/7', print: '/sells/7/print', sheet_data: '/x', back: '/sells' },
};

beforeEach(() => {
  toastErro.mockReset();
  vi.stubGlobal(
    'fetch',
    vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ success: true, msg: 'ok' }) }) as Response),
  );
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('Sells/Show · confirmações pelo DS', () => {
  it('UC-VSHOW-27 · Excluir abre o AlertDialog com o número da venda; cancelar não chama o servidor', async () => {
    const confirmNativo = vi.spyOn(window, 'confirm');
    render(<Show {...(props as any)} />);

    fireEvent.click(screen.getByRole('button', { name: /Excluir/ }));
    const dialogo = await screen.findByRole('alertdialog');
    expect(dialogo.textContent).toContain('Excluir a venda #V-7?');
    expect(confirmNativo).not.toHaveBeenCalled();

    fireEvent.click(within(dialogo).getByRole('button', { name: 'Cancelar' }));
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull());
    expect(fetch).not.toHaveBeenCalled();
  });

  it('UC-VSHOW-27 · confirmar no AlertDialog envia o DELETE da venda', async () => {
    render(<Show {...(props as any)} />);
    fireEvent.click(screen.getByRole('button', { name: /Excluir/ }));
    const dialogo = await screen.findByRole('alertdialog');
    fireEvent.click(within(dialogo).getByRole('button', { name: 'Excluir venda' }));
    await waitFor(() => expect(fetch).toHaveBeenCalledTimes(1));
    const [url, init] = (fetch as any).mock.calls[0];
    expect(url).toBe('/sells/7');
    expect(init.method).toBe('DELETE');
  });
});
