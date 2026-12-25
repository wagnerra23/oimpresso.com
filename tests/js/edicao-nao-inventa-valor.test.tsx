/**
 * Cobre UC-SEDIT-25 (resources/js/Pages/Sells/Edit.casos.md) e UC-CEDI-06 (resources/js/Pages/Cliente/Edit.casos.md).
 *
 * Abrir e salvar sem mexer: a tela devolve o que leu, e não o padrão que ela mostra quando o cadastro não tem a resposta.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

const { put, enviado } = vi.hoisted(() => ({ put: vi.fn(), enviado: vi.fn() }));
vi.mock('@inertiajs/react', async () => {
  const React = await vi.importActual<typeof import('react')>('react');
  return {
    Head: () => null,
    Deferred: ({ children }: { children: unknown }) => children,
    Link: ({ children }: { children: unknown }) => children,
    router: { put: (...a: unknown[]) => put(...a), post: vi.fn(), reload: vi.fn() },
    usePage: () => ({ props: {}, url: '/' }),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, set] = React.useState(inicial);
      let muda = (d: unknown) => d;
      const setData = (k: string | Record<string, unknown>, v?: unknown) =>
        typeof k === 'string' ? set((d) => ({ ...d, [k]: v })) : set(k);
      return {
        data, setData, processing: false, errors: {},
        transform: (f: (d: unknown) => unknown) => { muda = f; },
        put: (url: string) => enviado(url, muda(data)),
      };
    },
  };
});
vi.mock('@/Hooks/usePageProps', () => ({ useAuth: () => null, useBusiness: () => null }));
vi.mock('@/Pages/Sells/_components/CustomerSearchAutocomplete', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/ProductSearchAutocomplete', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/CommissionSplitEditor', () => ({ default: () => null }));

import SellsEdit, { type SellsEditPageProps } from '@/Pages/Sells/Edit';
import ClienteEdit, { type ClienteEditPageProps } from '@/Pages/Cliente/Edit';

const venda = (status: string) => ({
  saleId: 7,
  headline: { id: 7, invoice_no: 'OR0007', type: 'sell', status: 'draft', current_stage_key: null },
  permissions: { editPrice: true, editDiscount: true, update: true },
  urls: { submit: '/pos/7', cancel: '/sells/7', back: '/sells' },
  rascunhoJana: null,
  form: {
    transaction: {
      id: 7, invoice_no: 'OR0007', transaction_date: '2026-12-15 10:00:00', status, contact_id: 3, location_id: 1, final_total: 100,
      discount_type: 'fixed', discount_amount: 0, tax_id: null, tax_amount: 0, shipping_details: '', shipping_address: '', shipping_charges: 0,
      shipping_status: null, additional_notes: '', invoice_scheme_id: null, pay_term_number: null, pay_term_type: null, commission_split: null,
    },
    sellDetails: [{
      transaction_sell_lines_id: 501, product_id: 9, variation_id: 19, product_name: 'Banner', quantity_ordered: '2.0000',
      unit_price_before_discount: '50.0000', sell_price_inc_tax: '50.0000', line_discount_amount: '0', line_discount_type: 'fixed', item_tax: '0',
    }],
    taxes: {}, commissionAgents: [], customerGroups: {}, posSettings: {}, invoiceSchemes: [], defaultInvoiceScheme: null, redeemDetails: [],
    permissions: { editDiscount: true, editPrice: true }, shippingStatuses: {}, warranties: [],
    statuses: { final: 'Final', draft: 'Rascunho', quotation: 'Orçamento' }, salesOrders: [], paymentTypes: {}, accounts: [], paymentLines: [],
    isOrderRequestEnabled: false, customerDue: '0', users: [], customer: null,
  },
}) as unknown as SellsEditPageProps;

const cliente = (extra: Record<string, unknown>) => ({
  contact: { id: 5, type: 'customer', name: 'Padaria Exemplo', first_name: 'Padaria Exemplo', ...extra },
  types: { customer: 'Cliente' }, customer_groups: [], opening_balance: '0',
}) as unknown as ClienteEditPageProps;

beforeEach(() => vi.clearAllMocks());

describe('abrir e salvar sem mexer', () => {
  it('UC-SEDIT-25 · o orçamento volta como orçamento, com o status que a tela leu', () => {
    render(<SellsEdit {...venda('quotation')} />);
    fireEvent.submit(screen.getByRole('button', { name: /Salvar venda/ }).closest('form')!);
    expect(put.mock.calls[0]![1]).toMatchObject({ status: 'quotation', status_lido: 'quotation' });
  });

  it('UC-CEDI-06 · o cadastro sem a resposta volta sem resposta; o respondido volta igual', () => {
    const { container, unmount } = render(<ClienteEdit {...cliente({ contact_type: null, consumidor_final: null, contribuinte: null })} />);
    fireEvent.submit(container.querySelector('form')!);
    expect(enviado.mock.calls[0]![1]).toMatchObject({ contact_type_radio: null, consumidor_final: null, contribuinte: null });
    unmount();

    const outro = render(<ClienteEdit {...cliente({ contact_type: 'business', consumidor_final: false, contribuinte: true })} />);
    fireEvent.submit(outro.container.querySelector('form')!);
    expect(enviado.mock.calls[1]![1]).toMatchObject({ contact_type_radio: 'business', consumidor_final: false, contribuinte: true });
  });
});
