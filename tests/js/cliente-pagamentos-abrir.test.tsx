// Ficha do contato › Pagamentos: o botão só aparece quando leva a algum lugar.
// Cobre UC-CSHW-05 (resources/js/Pages/Cliente/Show.casos.md). A permissão de compra é provada em
// tests/Feature/Estoque/CustoPorOutraPortaTest.php.

import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children, ...rest }: { href: string; children: ReactNode }) => <a href={href} {...rest}>{children}</a>,
}));

import PaymentsTab, { type PaymentRow } from '@/Pages/Cliente/_show/PaymentsTab';

const linha = (id: number, transaction_type: string | null, extra: Partial<PaymentRow> = {}): PaymentRow => ({
  id, paid_on: '2026-12-29T10:00:00', payment_ref_no: `P${id}`, parent_payment_ref_no: null, amount: 10, is_return: 0, method: 'cash', invoice_no: null, ref_no: null,
  transaction_id: id * 10, transaction_type: transaction_type as PaymentRow['transaction_type'], cheque_number: null, card_transaction_number: null, bank_account_number: null, parent_id: null, ...extra,
});
const links = (id: number) => within(screen.getByTestId(`payment-row-${id}`)).queryAllByRole('link').map((a) => a.getAttribute('href'));

afterEach(cleanup);

it('UC-CSHW-05 · venda abre a venda, compra abre a compra de quem pode vê-la, e o resto não tem botão', () => {
  render(<PaymentsTab contactId={1} canViewSell payments={[
    linha(1, 'sell', { invoice_no: 'V1' }), linha(2, 'opening_balance'), linha(3, 'purchase', { ref_no: 'C3', abre_compra: true }), linha(4, 'purchase', { ref_no: 'C4', abre_compra: false }),
    linha(5, 'expense'), linha(6, 'purchase_return'), linha(7, null, { transaction_id: null }),
  ]} />);
  expect([1, 2, 3, 4, 5, 6, 7].map(links)).toEqual([['/sells/10'], [], ['/purchases/30'], [], [], [], []]);
  expect(screen.getByLabelText('Ver compra C3')).toBeTruthy();
});

it('UC-CSHW-05 · quem não vê venda fica sem o botão da venda', () => {
  render(<PaymentsTab contactId={1} payments={[linha(1, 'sell', { invoice_no: 'V1' }), linha(3, 'purchase', { ref_no: 'C3', abre_compra: true })]} />);
  expect([1, 3].map(links)).toEqual([[], ['/purchases/30']]);
});
