// Editar compra devolve o que recebeu (US-COM-037): unidade do item, moeda da compra, data e total gravado.
// Cobre UC-PUREDT-11 e UC-PUREDT-12 (Purchase/Edit.casos.md). O servidor é tests/Feature/Purchase/EditarCompraSemPerdaTest.php.
// @covers-us US-COM-037

import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const postado = vi.fn();

vi.mock('@inertiajs/react', async () => {
  const React = await vi.importActual<typeof import('react')>('react');
  return {
    router: { visit: vi.fn() },
    usePage: () => ({ props: {}, url: '/purchases/1/edit' }),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, setDados] = React.useState(inicial);
      const fn = React.useRef((d: Record<string, unknown>) => d);
      return {
        data, errors: {}, processing: false,
        setData: (a: string, b: unknown) => setDados((d) => ({ ...d, [a]: b })),
        transform: (f: typeof fn.current) => { fn.current = f; },
        post: (url: string) => postado(url, fn.current(data)),
      };
    },
  };
});

import PurchaseEdit, { type PurchaseEditPageProps } from '@/Pages/Purchase/Edit';

const CAMBIO = 5.123;
/** 10 caixas de 12 a 24,00 (25,20 com imposto) na moeda da empresa; a tela recebe na moeda da compra. */
const props = (cambio: number): PurchaseEditPageProps => ({
  purchase: {
    id: 1, ref_no: 'C-1', status: 'received', contact_id: 5, contact_name: 'F', transaction_date: '2026-12-21 09:41:27', location_id: 3,
    discount_type: 'fixed', discount_amount: 10 / cambio, tax_id: null, tax_amount: 5 / cambio, shipping_charges: 7 / cambio,
    additional_expenses: [{ key: 'Carga', value: 3 / cambio }, { key: null, value: 0 }, { key: null, value: 0 }, { key: null, value: 0 }],
    additional_notes: null, exchange_rate: cambio, total_before_tax: 252 / cambio, final_total: 257 / cambio,
    purchase_lines: [{
      id: 9, product_name: 'Parafuso', product_id: 7, variation_id: 8, product_unit_id: 2, sub_unit_id: 4, unit_name: 'CX', quantity: 10,
      pp_without_discount: 24 / cambio, discount_percent: 0, item_tax: 1.2 / cambio, tax_id: null, purchase_price: 24 / cambio, purchase_price_inc_tax: 25.2 / cambio,
    }],
  },
  business_locations: { 3: 'Loja' }, taxes: [], order_statuses: { received: 'Recebida' },
  currency: { symbol: 'US$', code: 'USD', thousand_separator: ',', decimal_separator: '.', decimal: 2 },
  permissions: { edit_price: true, view_purchase_price: true },
});
const lido = (v: unknown) => Number(String(v).replace(',', '.'));
const salvar = (container: HTMLElement) => {
  fireEvent.submit(container.querySelector('form') as HTMLFormElement);
  return postado.mock.calls[0]?.[1] as Record<string, unknown> & { purchases: Array<Record<string, unknown>> };
};

beforeEach(() => postado.mockClear());

it('UC-PUREDT-21 · o fornecedor aparece pelo nome; salvar sem mexer manda o mesmo, e a busca troca', async () => {
  const p = props(1);
  p.purchase.contact_name = 'Papelaria Fictícia';
  const { container } = render(<PurchaseEdit {...p} />);
  expect(screen.getByTestId('fornecedor-escolhido').textContent).toBe('Papelaria Fictícia');
  expect(screen.queryByText(/Fornecedor \(ID\)/)).toBeNull();
  expect(screen.queryByDisplayValue('5')).toBeNull();
  expect(salvar(container).contact_id).toBe('5');

  // Sem fornecedor não salva, e a tela diz por quê.
  postado.mockClear();
  fireEvent.click(screen.getByLabelText('Trocar fornecedor'));
  fireEvent.submit(container.querySelector('form') as HTMLFormElement);
  expect(postado).not.toHaveBeenCalled();
  expect(screen.getByText('Escolha o fornecedor.')).toBeTruthy();

  const busca = vi.fn(async (_url: string) => ({ ok: true, json: async () => [{ id: 77, text: 'Gráfica Fictícia', business_name: null, contact_id: 'F77' }] }));
  vi.stubGlobal('fetch', busca);
  fireEvent.change(screen.getByLabelText('Fornecedor'), { target: { value: 'graf' } });
  fireEvent.click(await screen.findByText('Gráfica Fictícia'));
  vi.unstubAllGlobals();
  expect(String(busca.mock.calls[0]?.[0])).toBe('/purchases/get_suppliers?q=graf');
  expect(screen.getByTestId('fornecedor-escolhido').textContent).toBe('Gráfica Fictícia');
  expect(salvar(container).contact_id).toBe('77');
});
afterEach(cleanup);

it.each([1, CAMBIO])('UC-PUREDT-11 · salvar sem mexer devolve unidade, data, valores e total como vieram (câmbio %s)', (cambio) => {
  const { container } = render(<PurchaseEdit {...props(cambio)} />);
  // O navegador não pode barrar o custo com muitas casas nem a data vazia.
  expect((container.querySelector('form') as HTMLFormElement).checkValidity()).toBe(true);
  expect(container.querySelector<HTMLInputElement>('input[type="datetime-local"]')?.value).toBe('2026-12-21T09:41');

  const c = salvar(container);
  const [item] = c.purchases;
  expect(item).toMatchObject({ purchase_line_id: 9, product_unit_id: 2, sub_unit_id: 4, quantity: '10' });
  for (const ausente of ['lot_number', 'mfg_date', 'exp_date', 'purchase_order_line_id']) expect(item).not.toHaveProperty(ausente);
  expect(c.transaction_date).toBe('2026-12-21 09:41:27');
  // O servidor multiplica pelo câmbio e divide por 12: tem que dar o gravado com as 10 casas do banco.
  expect(((lido(item?.purchase_price) * cambio) / 12).toFixed(10)).toBe('2.0000000000');
  expect(((lido(item?.purchase_price_inc_tax) * cambio) / 12).toFixed(10)).toBe('2.1000000000');
  expect((lido(c.discount_amount) * cambio).toFixed(8)).toBe('10.00000000');
  expect((lido(c.additional_expense_value_1) * cambio).toFixed(8)).toBe('3.00000000');
  expect((lido(c.total_before_tax) * cambio).toFixed(8)).toBe('252.00000000');
  expect((lido(c.final_total) * cambio).toFixed(8)).toBe('257.00000000');
});

it('UC-PUREDT-12 · mostra a unidade do item e a moeda da compra, e a quantidade digitada refaz o total', () => {
  const { container } = render(<PurchaseEdit {...props(CAMBIO)} />);
  expect(screen.getByText('CX')).toBeTruthy();
  expect(screen.getByText(/Valores em US\$\. No câmbio 5,123, R\$\s257,00\./)).toBeTruthy();

  fireEvent.change(screen.getByLabelText('Quantidade de Parafuso, em CX'), { target: { value: '11' } });
  const c = salvar(container);
  expect(c.purchases[0]?.quantity).toBe('11');
  expect((lido(c.final_total) * CAMBIO).toFixed(6)).toBe('282.200000');
});

it('UC-PUREDT-11 · quando o total gravado não fecha com os itens, a tela avisa que vai valer a soma', () => {
  const p = props(1);
  p.purchase.final_total = 300;
  const { container } = render(<PurchaseEdit {...p} />);
  expect(screen.getByRole('status').textContent).toMatch(/O total gravado é R\$\s300,00 e a soma dos itens dá R\$\s257,00\./);
  expect(lido(salvar(container).final_total)).toBeCloseTo(257, 8);
});

it('UC-PURCRE-29 · a edição pergunta quando a data muda para outro ano; a compra antiga com a data dela, não', async () => {
  const antiga = props(1);
  antiga.purchase.transaction_date = '2026-01-10 09:41:27';
  const { container } = render(<PurchaseEdit {...antiga} />);
  salvar(container);
  expect(postado).toHaveBeenCalledTimes(1); // corrigir outra coisa numa compra de um ano atrás não pergunta

  fireEvent.change(container.querySelector('input[type="datetime-local"]') as HTMLInputElement, { target: { value: '2028-01-10T09:41' } });
  fireEvent.submit(container.querySelector('form') as HTMLFormElement);
  expect(postado).toHaveBeenCalledTimes(1);
  expect((await screen.findByRole('alertdialog')).textContent).toContain('10/01/2028');
  fireEvent.click(screen.getByRole('button', { name: 'Está certa, salvar' }));
  expect(postado).toHaveBeenCalledTimes(2);
  expect(postado.mock.calls[1]![1]).toMatchObject({ transaction_date: '2028-01-10 09:41' });
});
