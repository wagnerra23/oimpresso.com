/**
 * Cobre UC-JUNICA-36 (resources/js/Pages/Jana/TelaUnica.casos.md).
 * Edição da venda · a quantidade que a Jana preencheu na conversa (UC-JUNICA-36).
 *
 * A edição abre com a quantidade da Jana já na linha e uma faixa com o antes → depois e o total que o servidor
 * calculou. O Salvar é o de sempre (PUT /pos/{id}) e leva o rascunho e o total mostrado, que o servidor confere.
 * Se a pessoa mexeu na venda depois, o Salvar não leva o rascunho. Venda que mudou depois: nada é trocado.
 */
import { describe, expect, it, vi, beforeEach } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

const put = vi.fn();
vi.mock('@inertiajs/react', async () => {
  const React = await vi.importActual<typeof import('react')>('react');
  return {
    Head: () => null,
    Deferred: ({ children }: { children: unknown }) => children,
    Link: ({ children }: { children: unknown }) => children,
    router: { put: (...a: unknown[]) => put(...a), post: vi.fn(), reload: vi.fn() },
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

import SellsEdit, { type SellsEditPageProps } from '@/Pages/Sells/Edit';
import type { RascunhoJanaVenda } from '@/Pages/Sells/_components/rascunhoJanaVenda';

const rascunho: RascunhoJanaVenda = {
  id: 46,
  itens: [{ linha: 501, rotulo: 'Item 1 (Banner), quantidade', de: '2', para: '3' }],
  total: { de: '100.00', para: '150.00' },
  vencido: false,
  erro: null,
};

function props(r: RascunhoJanaVenda | null): SellsEditPageProps {
  return {
    saleId: 7,
    headline: { id: 7, invoice_no: 'JV0007', type: 'sell', status: 'final', current_stage_key: null },
    permissions: { editPrice: true, editDiscount: true, update: true },
    urls: { submit: '/pos/7', cancel: '/sells/7', back: '/sells' },
    rascunhoJana: r,
    form: {
      transaction: {
        id: 7, invoice_no: 'JV0007', transaction_date: '2026-12-15 10:00:00', status: 'final', contact_id: 3,
        location_id: 1, final_total: 100, discount_type: 'fixed', discount_amount: 0, tax_id: null, tax_amount: 0,
        shipping_details: '', shipping_address: '', shipping_charges: 0, shipping_status: null, additional_notes: '',
        invoice_scheme_id: null, pay_term_number: null, pay_term_type: null, commission_split: null,
      },
      sellDetails: [{
        transaction_sell_lines_id: 501, product_id: 9, variation_id: 19, product_name: 'Banner', quantity_ordered: '2.0000',
        unit_price_before_discount: '50.0000', sell_price_inc_tax: '50.0000', line_discount_amount: '0', line_discount_type: 'fixed', item_tax: '0',
      }],
      taxes: {}, commissionAgents: [], customerGroups: {}, posSettings: {}, invoiceSchemes: [], defaultInvoiceScheme: null,
      redeemDetails: [], permissions: { editDiscount: true, editPrice: true }, shippingStatuses: {}, warranties: [],
      statuses: { final: 'Final' }, salesOrders: [], paymentTypes: {}, accounts: [], paymentLines: [], isOrderRequestEnabled: false,
      customerDue: '0', users: [], customer: null,
    },
  } as unknown as SellsEditPageProps;
}

const faixa = () => document.querySelector('[data-contract="rascunho-venda-jana"]') as HTMLElement | null;
/** O texto da faixa com o espaço do Intl (R$ ) virado espaço comum. */
const texto = () => (faixa()?.textContent ?? '').replace(/\u00a0/g, ' ');
const salvar = () => fireEvent.submit(screen.getByRole('button', { name: /Salvar venda/ }).closest('form')!);
const enviado = () => put.mock.calls[0]![1] as Record<string, unknown>;

beforeEach(() => put.mockReset());

describe('quantidade preenchida pela Jana', () => {
  it('abre com a quantidade da Jana e mostra o antes → depois e o total', () => {
    render(<SellsEdit {...props(rascunho)} />);
    expect(texto()).toContain('A Jana preencheu: Item 1 (Banner), quantidade de 2 para 3');
    expect(texto()).toContain('O total vai de R$ 100,00 para R$ 150,00.');
    expect(texto()).toContain('não volta pelo Desfazer');
    expect((document.querySelector('input[type="number"][step="1"]') as HTMLInputElement).value).toBe('3');
  });

  it('o Salvar leva a quantidade, o rascunho e o total mostrado', () => {
    render(<SellsEdit {...props(rascunho)} />);
    salvar();
    expect(put).toHaveBeenCalledTimes(1);
    expect(enviado()).toMatchObject({ rascunho: 46, total_mostrado: '150.00', calcular_total_no_servidor: 1 });
    expect((enviado().products as { quantity: string }[])[0]!.quantity).toBe('3,0000');
  });

  it('mexeu na venda depois: o Salvar não leva o rascunho', () => {
    render(<SellsEdit {...props(rascunho)} />);
    fireEvent.change(document.querySelector('input[type="number"][step="1"]')!, { target: { value: '4' } });
    expect(texto()).toContain('Você mudou a venda depois');
    salvar();
    expect(enviado()).not.toHaveProperty('rascunho');
    expect(enviado()).not.toHaveProperty('total_mostrado');
  });

  it('descartar volta a quantidade gravada e o Salvar não leva o rascunho', () => {
    render(<SellsEdit {...props(rascunho)} />);
    fireEvent.click(screen.getByRole('button', { name: 'Descartar o que a Jana preencheu' }));
    expect(faixa()).toBeNull();
    expect((document.querySelector('input[type="number"][step="1"]') as HTMLInputElement).value).toBe('2');
    salvar();
    expect(enviado()).not.toHaveProperty('rascunho');
  });

  it('venda que mudou depois: nada é trocado e a tela avisa', () => {
    render(<SellsEdit {...props({ ...rascunho, vencido: true, total: null })} />);
    expect(faixa()).toBeNull();
    expect(document.querySelector('[data-contract="rascunho-venda-jana-vencido"]')?.textContent).toContain('Nada foi trocado');
    expect((document.querySelector('input[type="number"][step="1"]') as HTMLInputElement).value).toBe('2');
    salvar();
    expect(enviado()).not.toHaveProperty('rascunho');
  });

  it('sem rascunho, nada muda', () => {
    render(<SellsEdit {...props(null)} />);
    expect(faixa()).toBeNull();
    salvar();
    expect(enviado()).not.toHaveProperty('rascunho');
  });
});
