// A nota do fornecedor preenche a Nova compra (UC-PURCRE-24 · US-COM-003). O servidor é
// tests/Feature/Estoque/CompraPelaNotaTest.php (UC-EST-50 a 58). Cobre UC-PURCRE-24 (Purchase/Create.casos.md).
// @covers-us US-COM-003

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

import PurchaseCreate from '@/Pages/Purchase/Create';
import { juntarLinhas, prazoDaNota, type LinhaDaNota, type NotaDaCompra } from '@/Pages/Purchase/_components/contasDaNota';

const linha = (item: number, extra: Partial<LinhaDaNota> = {}): LinhaDaNota => ({
  product_name: `Produto ${item}`, product_id: 7, variation_id: 70 + item, unit_id: null, unit_name: 'm2', quantity: 1600, pp_without_discount: 0.65,
  discount_percent: 0, item_tax: 0.0375, tax_id: null, purchase_price: 0.65, purchase_price_inc_tax: 0.6875, lot_number: 'L1', exp_date: '30/06/2027',
  mfg_date: null, item_da_nota: item, nota_quantidade: 10, nota_unidade: 'RL', nota_fator: 160, bonificacao: false, acima_do_ultimo: 12, ...extra,
});
const semProduto = { item: 1, codigo: 'B', descricao: 'Diluente 5L', unidade: 'GL', quantidade: 2, valor: 100, sugestoes: [{ variation_id: 88, nome: 'Diluente', unidade: 'L', motivo: 'nome parecido' }] };
const nota = (extra: Partial<NotaDaCompra> = {}): NotaDaCompra => ({
  id: 5, numero: '1234', serie: '1', data: '2026-12-20 10:00', fornecedor: { id: 9, nome: 'Lonas Fictícias' }, fornecedor_na_nota: 'Lonas', valor_da_nota: 1200,
  bonificado: 0, valor_a_pagar: 1200, compra_id: null, fora_dos_itens: 100, vencimentos: [{ numero: '001', data: '2027-01-23', valor: 1200 }],
  itens_a_ligar: [semProduto], linhas: [linha(0)], pedidos: [], ...extra,
});

let chamadas: { url: string; corpo: unknown }[] = [];
let respostas: Record<string, unknown> = {};
beforeEach(() => {
  vi.setSystemTime(new Date('2026-12-24T13:00:00Z')); // a tela pergunta quando a data da compra está longe de hoje
  chamadas = [];
  postado.mockClear();
  respostas = {
    '/compras/notas': { notas: [{ id: 5, fornecedor: 'Lonas Fictícias', numero: '1234', data: '2026-12-20', valor: 1200, compra_id: null }] },
    '/compras/notas/5': { nota: nota() },
    '/compras/notas/5/ligar': { nota: nota({ itens_a_ligar: [], fora_dos_itens: 0, linhas: [linha(0), linha(1, { product_name: 'Diluente', variation_id: 88, quantity: 10, item_tax: 0, purchase_price_inc_tax: 10, pp_without_discount: 10, purchase_price: 10 })] }) },
  };
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
    chamadas.push({ url, corpo: typeof init?.body === 'string' ? JSON.parse(init.body) : init?.body });
    return { ok: true, status: 200, json: async () => respostas[url] ?? [] };
  }));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); vi.useRealTimers(); });

const abrir = (ligada = true, extra: Partial<ComponentProps<typeof PurchaseCreate>> = {}) => render(
  <PurchaseCreate
    business_locations={{ 1: 'Matriz' }} taxes={[]} order_statuses={{ received: 'Recebido' }} default_purchase_status="received"
    payment_types={{}} customer_groups={{}} accounts={{}} common_settings={{}} default_datetime="2026-12-24 10:00:00"
    currency={{ symbol: 'R$', code: 'BRL', thousand_separator: '.', decimal_separator: ',', decimal: 2 }}
    permissions={{ create_supplier: true, create_customer: false, edit_price: true, view_purchase_price: true }}
    compra_pela_nota={ligada ? { criar_produto: true } : null}
    {...extra}
  />
);
const salvar = async () => {
  fireEvent.submit(screen.getByRole('button', { name: /Salvar compra/ }).closest('form')!);
  await waitFor(() => expect(postado).toHaveBeenCalled());
  return postado.mock.calls[0][1];
};

it('UC-PURCRE-24 · a nota preenche fornecedor, itens, prazo e total, e o item sem produto conta no total', async () => {
  abrir();
  fireEvent.click(await screen.findByRole('button', { name: 'Dar entrada' }));
  await screen.findByText(/1 item ainda sem produto/);
  expect(screen.getByText('Itens da nota ainda sem produto')).toBeTruthy();
  expect(screen.getByText(/12% acima do último custo/)).toBeTruthy();

  const enviado = await salvar();
  // 1600 × 0,6875 = 1100 nas linhas + 100 do item sem produto = 1200, o valor da nota; vence em 30 dias.
  expect(enviado).toMatchObject({ nota_id: 5, contact_id: '9', ref_no: '1234', final_total: '1200', pay_term_number: 30, pay_term_type: 'days' });
  expect(enviado.purchases).toHaveLength(1);
  expect(enviado.purchases[0]).toMatchObject({ quantity: '1600', purchase_price_inc_tax: '0,6875', item_tax: '0,0375', lot_number: 'L1', exp_date: '30/06/2027' });
});

it('UC-PURCRE-24 · ligar o item manda a conversão e a linha entra pronta', async () => {
  abrir();
  fireEvent.click(await screen.findByRole('button', { name: 'Dar entrada' }));
  fireEvent.click(await screen.findByRole('button', { name: /Diluente \(nome parecido\)/ }));
  const campo = screen.getByLabelText('Quantas unidades de estoque cabem em 1 GL');
  fireEvent.focus(campo);
  fireEvent.change(campo, { target: { value: '5' } });
  fireEvent.blur(campo);
  await screen.findByText(/2 × 5 = 10 no estoque/);
  fireEvent.click(screen.getByRole('button', { name: 'Ligar' }));
  await waitFor(() => expect(screen.queryByText(/ainda sem produto/)).toBeNull());
  expect(chamadas.find((c) => c.url.endsWith('/ligar'))?.corpo).toEqual({ item: 1, variation_id: 88, fator: 5 });
  expect((await salvar()).purchases).toHaveLength(2);
});

it('UC-PURCRE-24 · nota de compra já gravada só confere: não preenche a compra nova', async () => {
  respostas['/compras/notas/5'] = { nota: nota({ compra_id: 40, linhas: [] }) };
  abrir();
  fireEvent.click(await screen.findByRole('button', { name: 'Dar entrada' }));
  await screen.findByText(/A compra já está gravada/);
  expect(screen.getByText('Nenhum item adicionado.')).toBeTruthy();
  fireEvent.submit(screen.getByRole('button', { name: /Salvar compra/ }).closest('form')!);
  expect(postado).not.toHaveBeenCalled();
});

it('UC-PURCRE-24 · desligada na empresa, a tela é a de sempre e não pergunta por notas', () => {
  abrir(false);
  expect(screen.queryByText('Pela nota do fornecedor')).toBeNull();
  expect(chamadas).toHaveLength(0);
});

it('UC-PURCRE-24 · ligar outro item guarda o que a pessoa já ajustou; trocar o produto tira a linha', () => {
  const ajustada = linha(0, { quantity: 1500 });
  expect(juntarLinhas([ajustada], nota({ linhas: [linha(0), linha(1)] })).map((l) => l.quantity)).toEqual([1500, 1600]);
  expect(juntarLinhas([ajustada], nota({ linhas: [] }))).toEqual([]);
  expect(prazoDaNota(nota({ vencimentos: [] }), '2026-12-24')).toBeNull();
  expect(prazoDaNota(nota(), '2027-02-01 08:00')).toBe(0);
});

it.each([
  ['o custo do cadastro volta exato', null, '49'],
  ['o preço digitado em dólar vira reais pelo câmbio', '10', '55'],
])('UC-PURCRE-27 · produto lançado em dólar e nota importada depois: %s', async (_caso, digitado, esperado) => {
  respostas['/purchases/grade-matrix?product_id=7&location_id=1'] = { product_id: 7, product_name: 'Lona 440 g', type: 'single', mode: 'single', unit_cost: 49, rows: [], cols: [], cellVariationMap: { single__qtd: 70 } };
  abrir(true, { produto_inicial: { product_id: 7, label: 'Lona 440 g' }, cambio: 5.5, currency: { symbol: 'US$', code: 'USD', thousand_separator: ',', decimal_separator: '.', decimal: 2 } });
  const preco = (await screen.findAllByDisplayValue('8.9091'))[0]!; // 49,00 a 5,50
  if (digitado) fireEvent.change(preco, { target: { value: digitado } });
  const frete = screen.getByLabelText(/Frete/);
  fireEvent.change(frete, { target: { value: '2' } });
  fireEvent.blur(frete);
  fireEvent.click(await screen.findByRole('button', { name: 'Dar entrada' }));
  await screen.findByText(/1 item ainda sem produto/);
  expect(screen.queryByText(/US\$/, { ignore: 'option' })).toBeNull();

  const enviado = await salvar();
  expect(enviado.purchases[0]).toMatchObject({ pp_without_discount: esperado, purchase_price_inc_tax: esperado });
  // Nota de 1200,00 + a lona + o frete de 2,00 em dólar, que são 11,00; tudo em reais, com câmbio 1.
  expect(enviado).toMatchObject({ exchange_rate: 1, shipping_charges: '11', final_total: String(1200 + Number(esperado) + 11) });
});
