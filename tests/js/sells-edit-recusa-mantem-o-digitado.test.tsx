// Cobre UC-SEDIT-49 (resources/js/Pages/Sells/Edit.casos.md) · @covers-us US-ESTOQUE-018.
// A recusa é um redirecionamento de volta: o Inertia troca as props por outras SEM `form`, que chega num segundo pedido.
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
      taxes: {}, commissionAgents: [], customerGroups: {}, posSettings: {}, invoiceSchemes: [], defaultInvoiceScheme: null,
      redeemDetails: [], permissions: { editDiscount: true, editPrice: true }, shippingStatuses: {}, warranties: [],
      statuses: { final: 'Final' }, salesOrders: [], paymentTypes: {}, accounts: [], paymentLines: [], isOrderRequestEnabled: false,
      customerDue: '0', users: [], customer: null,
    },
  } as unknown as SellsEditPageProps;
}

const campo = () => screen.getByLabelText('IMEI ou número de série de Celular') as HTMLTextAreaElement;
const enviado = (n: number) => vi.mocked(router.put).mock.calls[n]![1] as unknown as Record<string, unknown> & { products: Array<Record<string, unknown>> };

afterEach(() => { cleanup(); vi.clearAllMocks(); });

describe('UC-SEDIT-49 · a venda recusada mantém o que a pessoa digitou', () => {
  it('o texto fica enquanto o formulário não chega e depois que ele chega, e vai no segundo salvar', () => {
    const { rerender } = render(<SellsEdit {...props('v1')} />);
    const antes = campo();
    fireEvent.change(antes, { target: { value: 'B2' } });
    fireEvent.click(screen.getByRole('button', { name: /Salvar venda/ }));
    expect(enviado(0).products[0]!.imei_number).toBe('B2');

    act(() => rerender(<SellsEdit {...props('v1')} form={undefined} />));
    expect(campo().value).toBe('B2');
    act(() => rerender(<SellsEdit {...props('v1')} />));
    expect(campo().value).toBe('B2');
    expect(campo()).toBe(antes); // não desmontou: o arquivo escolhido e o foco também ficam

    fireEvent.click(screen.getByRole('button', { name: /Salvar venda/ }));
    expect(enviado(1).products[0]!.imei_number).toBe('B2');
  });

  it('se outra pessoa mudou a venda no meio, o segundo salvar ainda leva a versão que esta tela leu', () => {
    const { rerender } = render(<SellsEdit {...props('v1')} />);
    fireEvent.change(campo(), { target: { value: 'B2' } });
    act(() => rerender(<SellsEdit {...props('v2', 'draft')} form={undefined} />));
    act(() => rerender(<SellsEdit {...props('v2', 'draft')} />));
    fireEvent.click(screen.getByRole('button', { name: /Salvar venda/ }));
    expect(enviado(0)).toMatchObject({ _versao: 'v1', status_lido: 'final' });
  });

  it('na primeira abertura mostra o esqueleto e depois os dados gravados', () => {
    const { rerender } = render(<SellsEdit {...props('v1')} form={undefined} />);
    expect(screen.queryByLabelText('IMEI ou número de série de Celular')).toBeNull();
    act(() => rerender(<SellsEdit {...props('v1')} />));
    expect(campo().value).toBe('A1');
  });
});
