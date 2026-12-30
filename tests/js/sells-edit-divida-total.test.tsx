// Cobre UC-SEDIT-10 (resources/js/Pages/Sells/Edit.casos.md) · @covers-us US-ESTOQUE-018.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';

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

import SellsEdit, { type SellsEditPageProps } from '@/Pages/Sells/Edit';

function props(divida: number): SellsEditPageProps {
  return {
    saleId: 7,
    headline: { id: 7, invoice_no: 'NS0007', type: 'sell', status: 'final', current_stage_key: null },
    permissions: { editPrice: true, editDiscount: true, update: true },
    urls: { submit: '/pos/7', cancel: '/sells/7', back: '/sells' },
    versao: 'v1',
    serieTravada: null,
    form: {
      transaction: {
        id: 7, invoice_no: 'NS0007', transaction_date: '2026-12-15 10:00:00', status: 'final', contact_id: 3,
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
      customerDue: '0', users: [], customer: { id: 3, name: 'Cliente Fictício', dues_total: divida },
    },
  } as unknown as SellsEditPageProps;
}

afterEach(cleanup);

describe('UC-SEDIT-10 · o alerta diz dívida total, e não vencida', () => {
  it('mostra o total devido sem chamar de vencido', () => {
    render(<SellsEdit {...props(700)} />);
    expect(screen.getByText(/Dívida total do cliente:/).textContent).toContain('700,00');
    expect(screen.queryByText(/vencid/i)).toBeNull();
  });

  it('sem dívida, não há alerta', () => {
    render(<SellsEdit {...props(0)} />);
    expect(screen.queryByText(/Dívida total/)).toBeNull();
  });
});
