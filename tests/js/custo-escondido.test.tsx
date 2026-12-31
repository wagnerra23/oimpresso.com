// @covers-us US-ESTOQUE-014
// Quem não vê o custo (regra `custo_so_para_quem_ve`): a tela mostra "—" ou some com o campo, nunca zero, e não manda
// custo nem % de lucro — UC-EST-91, UC-EST-92 (Movimentacao.casos.md) e UC-OP-26 (Manufacturing/Index.casos.md).
// O servidor é que não manda o valor (tests/Feature/Estoque/CustoEscondidoTest.php); aqui, o que a tela faz com o nulo.
// Comando: npx vitest run tests/js/custo-escondido.test.tsx
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const enviado: { payload: Record<string, any> | null } = { payload: null };
const recarregar = vi.fn();

vi.mock('@inertiajs/react', async () => {
  const React = await import('react');
  return {
    Head: () => null,
    Deferred: ({ children }: { children: React.ReactNode }) => children,
    Link: ({ href, children, ...resto }: any) => React.createElement('a', { href, ...resto }, children),
    router: { get: vi.fn(), visit: vi.fn(), delete: vi.fn(), reload: () => recarregar() },
    usePage: () => ({ props: {} }),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, setData] = React.useState(inicial);
      const transformar = React.useRef((d: Record<string, unknown>) => d);
      const enviar = () => { enviado.payload = transformar.current(data); };
      return {
        data, errors: {}, processing: false, put: enviar, post: enviar,
        setData: (k: any, v?: unknown) => setData((d) => (typeof k === 'function' ? k(d) : typeof k === 'object' ? k : { ...d, [k]: v })),
        transform: (fn: (d: Record<string, unknown>) => Record<string, unknown>) => { transformar.current = fn; },
      };
    },
  };
});
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => children }));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

import { toast } from 'sonner';
import Ordens from '@/Pages/Manufacturing/Index';
import ProdutoBulkEdit from '@/Pages/Produto/BulkEdit';
import ProdutoEdit from '@/Pages/Produto/Edit';
import { camposDaGradeEditada, gradeEditadaInicial } from '@/Pages/Produto/_components/formulario/gradeEditar';
import Compra from '@/Pages/Purchase/Show';
import Compras from '@/Pages/Purchase/Index';

beforeEach(() => { enviado.payload = null; recarregar.mockReset(); });
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const produto = {
  id: 9, name: 'Banner lona', sku: 'BAN-01', type: 'single' as const, brandId: null, unitId: 4, subUnitIds: null, categoryId: 1, subCategoryId: null, tax: null,
  taxType: 'exclusive' as const, origemMercadoria: 0, barcodeType: 'C128', enableStock: true, alertQuantity: null, weight: null, productDescription: null, productLocations: [3],
  image: null, warrantyId: null, camposPersonalizados: {}, expiryPeriod: null, expiryPeriodType: null, precoSimples: { variacaoId: 31, compra: null, margem: null, venda: 27.14 },
};
const cadastro = {
  categories: { 1: 'Banner' }, brands: {}, units: { 4: 'Unidade (UN)' }, subUnits: {}, taxes: { '': 'Nenhum' }, taxAttributes: {}, barcodeTypes: { C128: 'Code 128' }, subCategories: {},
  businessLocations: { 3: 'Matriz' }, rackDetails: null, productTypes: { single: 'Único' }, warranties: {}, permissions: { opening_stock: false, delete: false },
};

describe('UC-EST-92 · Editar produto sem ver o custo', () => {
  it('UC-EST-92 mostra só a venda e avisa que o custo fica como está', () => {
    render(<ProdutoEdit {...(cadastro as any)} product={produto} margemMinima={null} />);
    expect(screen.queryByLabelText('Compra sem imposto')).toBeNull();
    expect(screen.queryByLabelText('% de lucro')).toBeNull();
    expect((screen.getByLabelText('Venda sem imposto') as HTMLInputElement).value).toBe('27,14');
    expect(screen.getByText(/o custo do produto fica como está/)).toBeTruthy();
  });

  it('UC-EST-92 mudar a venda manda só a venda; sem mexer, nenhum preço', () => {
    render(<ProdutoEdit {...(cadastro as any)} product={produto} margemMinima={null} />);
    const formulario = document.querySelector('form') as HTMLFormElement;
    fireEvent.submit(formulario);
    expect(Object.keys(enviado.payload ?? {}).filter((k) => /single_|profit/.test(k))).toEqual([]);
    const venda = screen.getByLabelText('Venda sem imposto');
    fireEvent.change(venda, { target: { value: '30,00' } });
    fireEvent.blur(venda);
    fireEvent.submit(formulario);
    expect(enviado.payload).toMatchObject({ single_variation_id: 31, single_dsp: '30', single_dsp_inc_tax: '30' });
    expect(enviado.payload).not.toHaveProperty('single_dpp');
    expect(enviado.payload).not.toHaveProperty('single_dpp_inc_tax');
    expect(enviado.payload).not.toHaveProperty('profit_percent');
  });

  it('UC-EST-92 a grade segue a mesma regra', () => {
    const gravada = { modelo: 'Cor', linhas: [{ variacaoId: 5, valor: 'Azul', subSku: 'A', compra: null, margem: null, venda: 20 }, { variacaoId: 6, valor: 'Preto', subSku: 'P', compra: null, margem: null, venda: 20 }] };
    const linhas = gradeEditadaInicial(gravada);
    expect(camposDaGradeEditada(gravada, linhas, 0, false)).toEqual({});
    linhas[0]!.preco = { ...linhas[0]!.preco, venda: 25 };
    expect(camposDaGradeEditada(gravada, linhas, 0, false)).toEqual({ variacoes_editadas: { 5: { dsp: '25', dsp_inc_tax: '25' } } });
  });

  it('UC-EST-92 a edição em massa mostra só a venda e não oferece a tela antiga', () => {
    const variacao = { id: 31, name: 'DUMMY', subSku: 'BAN-01', defaultPurchasePrice: null, purchasePriceIncTax: null, profitPercent: null, defaultSellPrice: 27.14, sellPriceExcTax: 27.14, groupPrices: {} };
    render(<ProdutoBulkEdit {...({ ...cadastro, priceGroups: {} } as any)}
      products={[{ id: 9, name: 'Banner lona', sku: 'BAN-01', type: 'single', categoryId: 1, subCategoryId: null, brandId: null, tax: null, productLocations: [3], variations: [variacao] }] as any} />);
    const precos = within(screen.getByRole('group', { name: 'Preços de Banner lona' }));
    expect(precos.getAllByRole('textbox')).toHaveLength(2);
    expect(precos.queryByText('% de lucro')).toBeNull();
    expect(screen.queryByRole('button', { name: 'Abrir na tela antiga' })).toBeNull();
  });
});

const compra = {
  id: 98, ref_no: 'CP-98', transaction_date: '2026-12-29 10:00:00', type: 'purchase', status: 'pending', payment_status: 'due', additional_notes: null, supplier_name: 'Fornecedor fictício',
  supplier_business_name: null, location_name: 'Matriz', document_path: null, document_name: null, net_total: null, discount_type: 'fixed', discount_amount: null, discount_value: null, tax_breakdown: [],
  shipping_charges: null, additional_expenses: [], final_total: null, amount_paid: null, payment_due: null, payment_lines: [], itens_texto: [], itens_texto_total: null,
  purchase_lines: [{ id: 1, product_name: 'Lona', sku: 'L1', variation_name: null, quantity: 3, unit_name: 'm²', pp_without_discount: null, discount_percent: null, purchase_price: null, item_tax: null, tax_name: null, purchase_price_inc_tax: null, subtotal: null, lot_number: null, mfg_date: null, exp_date: null }],
};
const semCusto = { update: false, print: false, delete: false, payments: false, aprovar_preco: false, devolver: false, receber: true };

describe('UC-EST-91 · Compras sem ver o preço', () => {
  it('UC-EST-91 o detalhe mostra a quantidade e nenhum valor zerado', () => {
    render(<Compra purchase={compra as any} permissions={semCusto} />);
    expect(screen.getByText('Lona')).toBeTruthy();
    expect(document.body.textContent).not.toMatch(/0,00|NaN/);
    expect(screen.getByText('Os valores desta compra não aparecem no seu acesso.')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Imprimir' })).toBeNull();
  });

  it('UC-EST-91 marcar como recebida pede confirmação e avisa quando não dá', async () => {
    const chamar = vi.fn().mockResolvedValueOnce({ ok: true, json: async () => ({ success: 0, msg: 'Período fechado.' }) }).mockResolvedValueOnce({ ok: true, json: async () => ({ success: 1 }) });
    vi.stubGlobal('fetch', chamar);
    render(<Compra purchase={compra as any} permissions={semCusto} />);
    const receber = async () => {
      fireEvent.click(screen.getByRole('button', { name: 'Marcar como recebida' }));
      fireEvent.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Marcar como recebida' }));
    };
    await receber();
    await waitFor(() => expect(toast.error).toHaveBeenCalledWith('Período fechado.'));
    expect(recarregar).not.toHaveBeenCalled();
    await receber();
    await waitFor(() => expect(recarregar).toHaveBeenCalledTimes(1));
    expect(JSON.parse(chamar.mock.calls[1]![1].body)).toEqual({ purchase_id: 98, status: 'received' });
  });

  it('UC-EST-91 a lista mostra "—" no lugar do total e do que falta pagar', () => {
    const linha = { id: 98, ref_no: 'CP-98', transaction_date: '2026-12-29 10:00:00', location_name: 'Matriz', supplier_name: 'Fornecedor fictício', supplier_business_name: null, status: 'pending', payment_status: 'due', final_total: null, amount_paid: null, payment_due: null, added_by_name: '', return_exists: false, return_due: null, document: null, pode_devolver: false };
    render(<Compras rows={[linha] as any} total={1} filters={{ location_id: '', supplier_id: '', status: '', payment_status: '', start_date: '', end_date: '' } as any} business_locations={[]} suppliers={[]} order_statuses={[]}
      permissions={{ view: true, print: false, create: false, update: false, delete: false, update_status: true, payments: false }} />);
    const celulas = within(screen.getByText('CP-98').closest('tr') as HTMLElement);
    expect(celulas.getAllByText('—')).toHaveLength(2);
    expect(celulas.queryByRole('button', { name: /Imprimir compra/ })).toBeNull();
  });
});

describe('UC-OP-26 · Ordens de fabricação sem ver o custo', () => {
  it('UC-OP-26 o custo nulo aparece como "—", nunca zero', () => {
    const ordem = { id: 1, ref_no: 'OP-1', transaction_date: '2026-12-29 10:00:00', location_name: 'Matriz', product_name: 'Placa', quantity: 2, unit_name: 'un', final_total: null, custo_unitario: null, mfg_is_final: 1, is_final: true };
    render(<Ordens {...({ productions: [ordem], summary: { total_count: 1, final_count: 1, pending_count: 0, total_value: null }, business_locations: {}, recipes_count: 1, filters: {}, custo_da_lista: null } as any)} />);
    expect(screen.getAllByText('OP-1').length).toBeGreaterThan(0);
    expect(document.body.textContent).toContain('—');
    expect(document.body.textContent).not.toMatch(/R\$\s*0,00/);
  });
});
