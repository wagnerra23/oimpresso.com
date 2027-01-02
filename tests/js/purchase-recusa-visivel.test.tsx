// UC-PURCRE-28: a compra recusada diz por quê, na nova e na edição. O servidor responde com a chave da linha
// (`purchases.0.quantity`), que nenhum campo lia, e a tela voltava calada.
import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, render } from '@testing-library/react';
import type { ComponentProps } from 'react';

const erros = vi.hoisted(() => ({ agora: {} as Record<string, string> }));
vi.mock('@inertiajs/react', async () => {
  const React = await vi.importActual<typeof import('react')>('react');
  return {
    router: { visit: vi.fn() },
    usePage: () => ({ props: {}, url: '/purchases/create' }),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, setDados] = React.useState(inicial);
      return { data, errors: erros.agora, processing: false, setError: vi.fn(), transform: vi.fn(), post: vi.fn(), setData: (a: string, b: unknown) => setDados((d) => ({ ...d, [a]: b })) };
    },
  };
});

import PurchaseCreate from '@/Pages/Purchase/Create';
import PurchaseEdit, { type PurchaseEditPageProps } from '@/Pages/Purchase/Edit';
import { erroDosItens } from '@/Pages/Purchase/_components/erroDosItens';

afterEach(() => { cleanup(); erros.agora = {}; });
const moeda = { symbol: 'R$', code: 'BRL', thousand_separator: '.', decimal_separator: ',', decimal: 2 };
const nova = () => render(
  <PurchaseCreate {...({
    business_locations: { 1: 'Matriz' }, taxes: [], order_statuses: { received: 'Recebido' }, default_purchase_status: 'received', payment_types: {}, customer_groups: {}, accounts: {}, common_settings: {},
    default_datetime: '2027-01-01 10:00:00', currency: moeda, permissions: { create_supplier: true, create_customer: false, edit_price: true, view_purchase_price: true },
  } as unknown as ComponentProps<typeof PurchaseCreate>)} />,
);
const edicao = () => render(
  <PurchaseEdit {...({
    purchase: {
      id: 1, ref_no: 'C-1', status: 'received', contact_id: 5, contact_name: 'F', transaction_date: '2027-01-01 09:00:00', location_id: 3, discount_type: 'fixed', discount_amount: 0, tax_id: null, tax_amount: 0,
      shipping_charges: 0, additional_expenses: [], additional_notes: null, exchange_rate: 1, total_before_tax: 20, final_total: 20,
      purchase_lines: [{ id: 9, product_name: 'Parafuso', product_id: 7, variation_id: 8, product_unit_id: 2, sub_unit_id: null, unit_name: 'UN', quantity: 1, pp_without_discount: 20, discount_percent: 0, item_tax: 0, tax_id: null, purchase_price: 20, purchase_price_inc_tax: 20 }],
    },
    business_locations: { 3: 'Loja' }, taxes: [], order_statuses: { received: 'Recebida' }, currency: moeda, permissions: { edit_price: true, view_purchase_price: true },
  } as unknown as PurchaseEditPageProps)} />,
);
const alertas = (c: HTMLElement) => [...c.querySelectorAll('[role=alert]')].map((x) => x.textContent);

it('UC-PURCRE-28 · a recusa da linha aparece com o nome do item', () => {
  erros.agora = { 'purchases.0.quantity': 'A quantidade precisa ser maior que zero.' };
  expect(alertas(edicao().container)).toEqual(['Parafuso: A quantidade precisa ser maior que zero.']);
  cleanup();
  expect(alertas(nova().container)).toEqual(['Item 1: A quantidade precisa ser maior que zero.']);
});

it('UC-PURCRE-28 · a recusa do desconto aparece no desconto', () => {
  erros.agora = { discount_amount: 'O desconto é maior que o valor da compra. Confira o desconto.' };
  for (const abrir of [nova, edicao]) {
    expect(alertas(abrir().container)).toEqual(['O desconto é maior que o valor da compra. Confira o desconto.']);
    cleanup();
  }
});

it('UC-PURCRE-28 · erro que não é de linha não vira erro de item', () => {
  expect(erroDosItens({ purchases: 'x', contact_id: 'y' }, [])).toBeUndefined();
});
