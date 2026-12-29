// Cobre UC-SEDIT-51 (resources/js/Pages/Sells/Edit.casos.md) · @covers-us US-ESTOQUE-018.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', async () => {
  const React = await vi.importActual<typeof import('react')>('react');
  return {
    Head: () => null,
    // Como o de verdade: sem o dado, mostra o esqueleto.
    Deferred: ({ fallback }: { fallback: unknown }) => fallback,
    Link: ({ children }: { children: unknown }) => children,
    router: { put: vi.fn(), post: vi.fn(), reload: vi.fn() },
    usePage: () => ({ props: {}, url: '/sells/7/edit' }),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, set] = React.useState(inicial);
      const setData = (k: string | Record<string, unknown>, v?: unknown) =>
        typeof k === 'string' ? set((d) => ({ ...d, [k]: v })) : set(k);
      return { data, setData, processing: false, errors: {} };
    },
  };
});
const auth = { user: { id: 5 } };
const empresa = { id: 98 };
vi.mock('@/Hooks/usePageProps', () => ({ useAuth: () => auth, useBusiness: () => empresa }));
vi.mock('@/Pages/Sells/_components/CustomerSearchAutocomplete', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/ProductSearchAutocomplete', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/CommissionSplitEditor', () => ({ default: () => null }));

import { router } from '@inertiajs/react';
import SellsEdit, { type SellsEditPageProps } from '@/Pages/Sells/Edit';

function props(versao: string, status = 'final'): SellsEditPageProps {
  return {
    saleId: 7,
    headline: { id: 7, invoice_no: 'NS0007', type: 'sell', status: 'final', current_stage_key: null },
    permissions: { editPrice: true, editDiscount: true, update: true },
    urls: { submit: '/pos/7', cancel: '/sells/7', back: '/sells' },
    versao,
    serieTravada: null,
    form: {
      transaction: {
        id: 7, invoice_no: 'NS0007', transaction_date: '2026-12-15 10:00:00', status, contact_id: 3,
        location_id: 1, final_total: 100, discount_type: 'fixed', discount_amount: 0, tax_id: null, tax_amount: 0,
        shipping_details: '', shipping_address: '', shipping_charges: 0, shipping_status: null, additional_notes: '',
        invoice_scheme_id: null, pay_term_number: null, pay_term_type: null, commission_split: null,
      },
      sellDetails: [{
        transaction_sell_lines_id: 501, product_id: 9, variation_id: 19, product_name: 'Celular', quantity_ordered: '1.0000',
        unit_price_before_discount: '100.0000', sell_price_inc_tax: '100.0000', line_discount_amount: '0', line_discount_type: 'fixed', item_tax: '0',
        sell_line_note: 'A1',
      }],
      taxes: {}, commissionAgents: [], customerGroups: {}, posSettings: {}, invoiceSchemes: [], defaultInvoiceScheme: null,
      redeemDetails: [], permissions: { editDiscount: true, editPrice: true }, shippingStatuses: {}, warranties: [],
      statuses: { final: 'Final' }, salesOrders: [], paymentTypes: {}, accounts: [], paymentLines: [], isOrderRequestEnabled: false,
      customerDue: '0', users: [], customer: null,
    },
  } as unknown as SellsEditPageProps;
}

const campo = () => screen.getByLabelText('IMEI ou número de série de Celular') as HTMLTextAreaElement;
const CHAVE = 'oimpresso.sells.b98.u5.edit.7.draft';
const espera = (ms: number) => act(async () => { await vi.advanceTimersByTimeAsync(ms); });

beforeEach(() => { vi.useFakeTimers(); localStorage.clear(); });
afterEach(() => { cleanup(); vi.clearAllMocks(); vi.useRealTimers(); vi.unstubAllGlobals(); });

describe('UC-SEDIT-51 · descartar o rascunho devolve a venda gravada', () => {
  it('o botão volta os campos ao que está gravado, apaga o rascunho e leva a versão de agora', async () => {
    const primeira = render(<SellsEdit {...props('v1')} />);
    fireEvent.change(campo(), { target: { value: 'B2' } });
    await espera(600);
    expect(localStorage.getItem(CHAVE)).toContain('B2');
    primeira.unmount();

    const perguntar = vi.fn(() => true);
    vi.stubGlobal('confirm', perguntar);
    const { rerender } = render(<SellsEdit {...props('v1')} />);
    expect(perguntar).toHaveBeenCalledTimes(1);
    expect(campo().value).toBe('B2');

    fireEvent.click(screen.getByRole('button', { name: /Descartar rascunho/ }));
    // Enquanto a venda gravada não chega, nada se perde.
    expect(campo().value).toBe('B2');
    expect(localStorage.getItem(CHAVE)).toContain('B2');
    const pedido = vi.mocked(router.reload).mock.calls[0]![0] as unknown as { only: string[]; onSuccess: () => void };
    expect(pedido.only).toEqual(['form', 'versao']);
    act(() => { rerender(<SellsEdit {...props('v2')} />); pedido.onSuccess(); });

    expect(campo().value).toBe('A1');
    expect(screen.queryByRole('button', { name: /Descartar rascunho/ })).toBeNull();
    await espera(600);
    expect(localStorage.getItem(CHAVE)).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: /Salvar venda/ }));
    expect(vi.mocked(router.put).mock.calls[0]![1]).toMatchObject({ _versao: 'v2' });
  });

  it('abrir a venda e sair sem mexer não guarda rascunho nem pergunta na próxima vez', async () => {
    const perguntar = vi.fn(() => true);
    vi.stubGlobal('confirm', perguntar);
    const primeira = render(<SellsEdit {...props('v1')} />);
    await espera(600);
    expect(localStorage.getItem(CHAVE)).toBeNull();
    primeira.unmount();
    render(<SellsEdit {...props('v1')} />);
    expect(perguntar).not.toHaveBeenCalled();
  });
});
