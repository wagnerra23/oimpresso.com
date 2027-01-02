// A compra que a Jana preencheu na conversa, na tela de compra (UC-PURCRE-22 · UC-JUNICA-36): o fornecedor e os
// produtos entram pelo caminho da busca, com o custo do grade-matrix, e o Salvar manda o rascunho. O servidor é
// tests/Feature/Purchase/CompraNovaDaJanaTest.php. Cobre UC-PURCRE-22 (Purchase/Create.casos.md).

import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ComponentProps } from 'react';

const postado = vi.fn();

vi.mock('@inertiajs/react', async () => {
  const React = await vi.importActual<typeof import('react')>('react');
  return {
    router: { visit: vi.fn() },
    usePage: () => ({ props: {}, url: '/purchases/create' }),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, setDados] = React.useState(inicial);
      const fn = React.useRef((d: Record<string, unknown>) => d);
      return {
        data, errors: {}, processing: false, setError: vi.fn(),
        setData: (a: string | Record<string, unknown>, b?: unknown) => (typeof a === 'string' ? setDados((d) => ({ ...d, [a]: b })) : setDados(a)),
        transform: (f: typeof fn.current) => { fn.current = f; },
        post: (url: string) => postado(url, fn.current(data)),
      };
    },
  };
});

vi.mock('@/Pages/Purchase/_components/SupplierCombobox', () => ({
  default: ({ value, onChange }: { value: { label: string } | null; onChange: (s: { id: number; label: string }) => void }) => (
    <button type="button" onClick={() => onChange({ id: 9, label: 'F' })}>{value?.label ?? 'Escolher fornecedor'}</button>
  ),
}));

import PurchaseCreate from '@/Pages/Purchase/Create';

// Lona simples a 49,00 (custo do cadastro); camiseta com grade.
const simples = { product_id: 7, product_name: 'Lona 440 g', type: 'single', mode: 'single', unit_cost: 49, rows: [], cols: [], cellVariationMap: { single__qtd: 70 } };
const grade = {
  product_id: 8, product_name: 'Camiseta', type: 'variable', mode: 'matrix-1d', unit_cost: 10,
  rows: [{ id: 11, label: 'P' }], cols: [{ id: 'qtd', label: 'Qtd' }], cellVariationMap: { '11__qtd': 11 },
};
const urls: string[] = [];

beforeEach(() => {
  vi.setSystemTime(new Date('2026-12-17T13:00:00Z')); // a tela pergunta quando a data da compra está longe de hoje
  urls.length = 0;
  postado.mockClear();
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    urls.push(url);
    return { ok: true, json: async () => (url.includes('product_id=8') ? grade : simples) };
  }));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); vi.useRealTimers(); });

const abrir = (extra: Partial<ComponentProps<typeof PurchaseCreate>> = {}) => render(
  <PurchaseCreate
    business_locations={{ 1: 'Matriz' }} taxes={[]} order_statuses={{ received: 'Recebido' }} default_purchase_status="received"
    payment_types={{}} customer_groups={{}} accounts={{}} common_settings={{}} default_datetime="2026-12-17 10:00:00"
    currency={{ symbol: 'R$', code: 'BRL', thousand_separator: '.', decimal_separator: ',', decimal: 2 }}
    permissions={{ create_supplier: true, create_customer: false, edit_price: true, view_purchase_price: true }}
    {...extra}
  />
);
const rascunho = (itens: { product_id: number; label: string; quantidade: number }[]) => ({
  id: 31, motivo: 'Pedido na conversa', fornecedor: { id: 5, nome: 'Lonas do Sul' }, itens,
});

it('UC-PURCRE-22 · fornecedor e 2 rolos da Jana entram com o custo do cadastro; o Salvar manda o rascunho', async () => {
  abrir({ rascunho_jana: rascunho([{ product_id: 7, label: 'Lona 440 g', quantidade: 2 }]) });
  await waitFor(() => expect(urls).toHaveLength(1));
  expect(urls[0]).toContain('/purchases/grade-matrix?product_id=7');
  expect(screen.getByRole('status').textContent).toContain('A Jana preencheu esta compra');
  expect(screen.getByRole('button', { name: 'Lonas do Sul' })).toBeTruthy();

  fireEvent.submit(screen.getByRole('button', { name: /Salvar compra/ }).closest('form')!);
  await waitFor(() => expect(postado).toHaveBeenCalled());
  const [, enviado] = postado.mock.calls[0];
  // 2 × 49,00 = 98,00: a quantidade é a da Jana, o custo é o da tela.
  expect(enviado).toMatchObject({ contact_id: '5', rascunho: 31, total_before_tax: '98', final_total: '98' });
  expect(enviado.purchases).toHaveLength(1);
  expect(enviado.purchases[0]).toMatchObject({ product_id: 7, variation_id: 70, quantity: '2', purchase_price_inc_tax: '49' });
});

it('UC-PURCRE-22 · item com grade abre a grade e para: os seguintes a pessoa escolhe na busca', async () => {
  abrir({ rascunho_jana: rascunho([{ product_id: 8, label: 'Camiseta', quantidade: 6 }, { product_id: 7, label: 'Lona 440 g', quantidade: 2 }]) });
  await waitFor(() => expect(screen.getByRole('status').textContent).toContain('Divida a quantidade na grade'));
  expect(urls).toHaveLength(1);
});

it('UC-PURCRE-22 · sem rascunho a tela é a de sempre e o Salvar não manda rascunho', async () => {
  abrir({ produto_inicial: { product_id: 7, label: 'Lona 440 g' } });
  await waitFor(() => expect(urls).toHaveLength(1));
  expect(screen.queryByText(/A Jana preencheu/)).toBeNull();
  fireEvent.click(screen.getByRole('button', { name: 'Escolher fornecedor' }));
  fireEvent.submit(screen.getByRole('button', { name: /Salvar compra/ }).closest('form')!);
  await waitFor(() => expect(postado).toHaveBeenCalled());
  expect(postado.mock.calls[0][1]).not.toHaveProperty('rascunho');
});

it('UC-PURCRE-25 · quem compra em outra moeda informa o câmbio: vem o último, o total aparece em reais e zero não salva', async () => {
  abrir({ rascunho_jana: rascunho([{ product_id: 7, label: 'Lona 440 g', quantidade: 2 }]), cambio: 5.5, currency: { symbol: 'US$', code: 'USD', thousand_separator: ',', decimal_separator: '.', decimal: 2 } });
  await waitFor(() => expect(urls).toHaveLength(1));
  const salvar = () => fireEvent.submit(screen.getByRole('button', { name: /Salvar compra/ }).closest('form')!);
  // O cadastro tem 49,00 em reais: a 5,5 são 8,9091 em dólar; 2 × 8,9091 = 17,82, e 98,00 em reais.
  await waitFor(() => expect(screen.getAllByText(/US\$ 17,82/).length).toBeGreaterThanOrEqual(3)); // linha, subtotal e total
  expect(screen.getByText(/R\$\s98,00/)).toBeTruthy();
  expect(screen.queryByText(/R\$\s17,82/)).toBeNull();
  const campo = screen.getByLabelText(/Câmbio/);
  fireEvent.change(campo, { target: { value: '0' } });
  fireEvent.blur(campo);
  salvar();
  expect(postado).not.toHaveBeenCalled();
  expect(screen.getByText(/Informe o câmbio/)).toBeTruthy();
  fireEvent.change(campo, { target: { value: '5,25' } });
  fireEvent.blur(campo);
  salvar();
  // 49,00 ÷ 5,25 = 9,3333: o custo do cadastro segue o câmbio digitado, e o que é da tela não vai para o servidor.
  expect(postado.mock.calls[0]![1]).toMatchObject({ exchange_rate: 5.25, purchases: [{ pp_without_discount: '9,3333', purchase_price_inc_tax: '9,3333' }] });
  expect(postado.mock.calls[0]![1].purchases[0]).not.toHaveProperty('em_reais');
});

it('UC-PURCRE-26 · o preço que a pessoa digitou em dólar não muda quando ela corrige o câmbio', async () => {
  abrir({ rascunho_jana: rascunho([{ product_id: 7, label: 'Lona 440 g', quantidade: 2 }]), cambio: 5.5, currency: { symbol: 'US$', code: 'USD', thousand_separator: ',', decimal_separator: '.', decimal: 2 } });
  const preco = (await screen.findAllByDisplayValue('8.9091'))[0]!;
  fireEvent.change(preco, { target: { value: '49' } });
  // 2 × 49,00 = 98,00 em dólar; a 5,5 são 539,00 e a 5,25 são 514,50.
  expect(screen.getAllByText(/US\$ 98,00/).length).toBeGreaterThanOrEqual(3);
  expect(screen.getByText(/R\$\s539,00/)).toBeTruthy();
  const campo = screen.getByLabelText(/Câmbio/);
  fireEvent.change(campo, { target: { value: '5,25' } });
  fireEvent.blur(campo);
  expect(screen.getAllByText(/US\$ 98,00/).length).toBeGreaterThanOrEqual(3);
  expect(screen.getByText(/R\$\s514,50/)).toBeTruthy();
});

it('UC-PURCRE-25 · empresa que compra em reais não vê câmbio e manda 1', async () => {
  abrir({ rascunho_jana: rascunho([{ product_id: 7, label: 'Lona 440 g', quantidade: 2 }]) });
  await waitFor(() => expect(urls).toHaveLength(1));
  expect(screen.queryByLabelText(/Câmbio/)).toBeNull();
  fireEvent.submit(screen.getByRole('button', { name: /Salvar compra/ }).closest('form')!);
  expect(postado.mock.calls[0]![1]).toMatchObject({ exchange_rate: 1 });
});

it('UC-PURCRE-29 · compra com data de outro ano é perguntada; confirmada, grava com a data digitada', async () => {
  abrir({ rascunho_jana: rascunho([{ product_id: 7, label: 'Lona 440 g', quantidade: 2 }]), default_datetime: '2031-01-05 10:00:00' });
  await waitFor(() => expect(urls).toHaveLength(1));
  await waitFor(() => expect(document.body.textContent).toContain('98,00'));
  fireEvent.submit(document.querySelector('form')!);
  await waitFor(() => expect(document.querySelector('[data-contract="confirmar-acao"]')?.textContent).toContain('A data da compra é 05/01/2031, daqui a'));
  expect(postado).not.toHaveBeenCalled();
  fireEvent.click(screen.getByRole('button', { name: 'Está certa, salvar' }));
  await waitFor(() => expect(postado).toHaveBeenCalledTimes(1));
  expect((postado.mock.calls[0]![1] as { transaction_date: string }).transaction_date).toContain('2031-01-05');
});
