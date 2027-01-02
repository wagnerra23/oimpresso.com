// Cobre UC-SEDIT-56 (resources/js/Pages/Sells/Edit.casos.md).
import { afterEach, describe, expect, it, vi } from 'vitest';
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
vi.mock('@/Hooks/usePageProps', () => ({ useAuth: () => null, useBusiness: () => null }));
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
      taxes: {}, commissionAgents: [], customerGroups: {}, invoiceSchemes: [], defaultInvoiceScheme: null,
      redeemDetails: [], permissions: { editDiscount: true, editPrice: true }, shippingStatuses: {}, warranties: [],
      statuses: { final: 'Final' }, salesOrders: [], paymentTypes: {}, accounts: [], paymentLines: [], isOrderRequestEnabled: false,
      customerDue: '0', users: [], customer: null,
    },
  } as unknown as SellsEditPageProps;
}

const enviado = (n: number) => vi.mocked(router.put).mock.calls[n]![1] as unknown as Record<string, unknown> & { products: Array<Record<string, unknown>> };

afterEach(() => { cleanup(); vi.clearAllMocks(); });

const atalho = (alvo: Element = document.body) => fireEvent.keyDown(alvo, { key: 'Enter', ctrlKey: true });

describe('UC-SEDIT-56 · o Ctrl+Enter na edição salva o que está na tela', () => {
  it('quantidade e série mudadas vão no envio, como no botão', () => {
    render(<SellsEdit {...props('v1')} />);
    fireEvent.change(screen.getByDisplayValue('1'), { target: { value: '3' } });
    fireEvent.change(screen.getByLabelText('IMEI ou número de série de Celular'), { target: { value: 'B2' } });
    atalho();
    fireEvent.click(screen.getByRole('button', { name: /Salvar venda/ }));
    expect(enviado(0).products[0]).toMatchObject({ imei_number: 'B2' });
    expect(String(enviado(0).products[0]!.quantity)).toMatch(/^3/);
    expect(enviado(0)).toEqual(enviado(1));
  });
  it('com uma janela aberta, a tecla é da janela', () => {
    render(<SellsEdit {...props('v1')} />);
    const janela = document.createElement('div'); janela.setAttribute('role', 'dialog'); document.body.append(janela);
    atalho(janela);
    expect(router.put).not.toHaveBeenCalled();
    janela.remove();
  });
});
