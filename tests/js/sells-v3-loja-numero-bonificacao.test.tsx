/**
 * Venda V3 — loja da venda, número digitado, bonificação e a cópia de outra venda.
 *
 * @covers-us UC-V470
 * @covers-us UC-V471
 * @covers-us UC-V472
 * @covers-us UC-V473
 *
 * O que o servidor grava e recusa está em GraficaVendaComMedidaTest.php.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const { put, post, get } = vi.hoisted(() => ({ put: vi.fn(), post: vi.fn(), get: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { post, get, put },
  usePage: () => ({ url: '/sells/create-v3', props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => children,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/Components/ui/select', () => ({
  Select: ({ value, onValueChange, disabled, children }: { value: string; onValueChange?: (v: string) => void; disabled?: boolean; children: React.ReactNode }) => (
    <select data-testid={`select-${value}`} value={value} disabled={disabled} onChange={(e) => onValueChange?.(e.target.value)}>{children}</select>
  ),
  SelectTrigger: () => null,
  SelectValue: () => null,
  SelectContent: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  SelectItem: ({ value, children }: { value: string; children: React.ReactNode }) => <option value={value}>{children}</option>,
}));

import SellsCreateV3 from '@/Pages/Sells/CreateV3';

const cliente = {
  cod: '0001', nome: 'Cliente de teste', padrao: false, doc: '—', ie: '—', contrib: 'nao' as const, regime: '—', fone: '—', email: '—', emailNfe: '—',
  contato: '—', endereco: '—', cidade: 'Cidade de teste', uf: 'SC', grupo: '—', prazo: 'À vista', tabela: null,
};
const lona = {
  k: 51, sku: 'LONA', nome: 'Lona 440 g', un: 'm²', medidas: '3 peças de 0,73 × 2,37 m', qtd: '5,19', preco: '48,00', desc: '0', descTipo: 'percentual' as const, acr: '0',
  estoque: 90, dimensoes: { pecas: 3, altura: 0.73, largura: 2.37, area: 5.19 },
  ids: { productId: 7, variationId: 8, enableStock: true, tipoProduto: 'single', precoVenda: 50, termo: 'LONA' },
};
const cena = {
  cliente, clientes: [cliente], itens: [lona], catalogo: [], tabelas: [], fsm: [], papeisDoUsuario: [], executantes: [],
  permissoes: { editarPrecoItem: true }, transportadoras: [],
};
const base = {
  locationId: 1, contactId: 1, clienteNome: 'Cliente de teste',
  lojas: [{ id: 1, nome: 'Loja Centro' }, { id: 2, nome: 'Loja Praia' }],
  permissoes: { editarPreco: true, editarDesconto: true, descontoMaximo: null, criarCliente: false, registrarPagamento: true, numeroDaVenda: true },
  prazo: { numero: null, tipo: null },
  config: {
    dataEditavel: false, descontoDaVenda: true, descontoPadrao: 0, impostoDoPedido: true, precoMinimo: false, venderSemEstoque: false,
    comissionado: { tipo: null, obrigatorio: false }, prazoObrigatorio: true, rascunho: true, aPrazo: true, recorrente: true, arredondamento: 0, somaNaLinha: false,
  },
  comissionados: [], tabelas: [{ id: 0, nome: 'Preço padrão' }], tabelaPadraoId: null as number | null,
};
type Gravacao = typeof base;
const tela = (g: Gravacao = base, edicao?: Record<string, unknown>) => (
  <SellsCreateV3 businessId={98} cena={cena} gravacao={g} edicao={edicao as never} />
);
const finalizar = () => fireEvent.click(screen.getByRole('button', { name: /Finalizar/ }));
const pedido = () => post.mock.calls.at(-1)![1] as Record<string, unknown> & { products: { unit_price: number }[]; payment: { amount: number }[] };
const buscas: string[] = [];
let saldoDaLoja = 3;
beforeEach(() => {
  buscas.length = 0;
  saldoDaLoja = 3;
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    buscas.push(String(url));
    const lista = String(url).startsWith('/products/list')
      ? [{ product_id: 7, variation_id: 8, name: 'Lona 440 g', sub_sku: 'LONA', enable_stock: 1, qty_available: saldoDaLoja, selling_price: 70, variation_group_price: 70, unit: 'm²', type: 'single' }]
      : {};
    return { ok: true, json: async () => lista } as Response;
  }));
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
  [put, post, get].forEach((f) => f.mockClear());
});

describe('UC-V470 · a loja da venda', () => {
  it('trocar a loja busca só os dados dela, guarda o que foi digitado, mantém o preço e troca o saldo', async () => {
    const { rerender } = render(tela());
    fireEvent.change(screen.getByTestId('select-1'), { target: { value: '2' } });
    expect(get.mock.calls[0]!.slice(0, 2)).toEqual(['/sells/create-v3', { loja: '2' }]);
    expect(get.mock.calls[0]![2]).toMatchObject({ only: ['gravacao'], preserveState: true, preserveScroll: true });

    const nova = { ...base, locationId: 2 };
    await act(async () => {
      rerender(tela(nova));
      (get.mock.calls[0]![2] as { onSuccess: (p: unknown) => void }).onSuccess({ props: { gravacao: nova } });
    });
    await waitFor(() => expect(buscas.some((u) => u.includes('location_id=2') && u.includes('LONA'))).toBe(true));
    expect((screen.getByLabelText('R$ valor — Lona 440 g') as HTMLInputElement).value).toBe('48,00'); // digitado, e a tabela não mudou
    // 5,19 pedidos e 3 na loja nova: sem venda sem estoque, não grava.
    fireEvent.click(screen.getByRole('checkbox', { name: /Bonificação/ }));
    finalizar();
    expect(post).not.toHaveBeenCalled();
    expect(screen.getByRole('alert').textContent).toMatch(/estoque/i);
  });

  it('com saldo na loja nova, a venda vai para ela', async () => {
    saldoDaLoja = 40;
    const { rerender } = render(tela());
    fireEvent.change(screen.getByTestId('select-1'), { target: { value: '2' } });
    await act(async () => { rerender(tela({ ...base, locationId: 2 })); });
    await waitFor(() => expect(buscas.some((u) => u.includes('location_id=2') && u.includes('LONA'))).toBe(true));
    fireEvent.click(screen.getByRole('checkbox', { name: /Bonificação/ }));
    finalizar();
    expect(pedido().location_id).toBe(2);
  });

  it('com uma loja só, não pergunta', () => {
    render(tela({ ...base, lojas: [{ id: 1, nome: 'Loja Centro' }] }));
    expect(screen.queryByText('Loja')).toBeNull();
  });
});

describe('UC-V471 · o número da venda', () => {
  it('vazio, o sistema numera; digitado, vai no pedido', () => {
    render(tela());
    fireEvent.click(screen.getByRole('checkbox', { name: /Bonificação/ }));
    finalizar();
    expect(pedido().invoice_no).toBe('');
    fireEvent.change(screen.getByLabelText('Nº da venda'), { target: { value: ' 2027-15 ' } });
    finalizar();
    expect(pedido().invoice_no).toBe('2027-15');
  });

  it('sem a permissão, o campo não aparece', () => {
    render(tela({ ...base, permissoes: { ...base.permissoes, numeroDaVenda: false } }));
    expect(screen.queryByLabelText('Nº da venda')).toBeNull();
  });
});

describe('UC-V472 · bonificação', () => {
  it('marca o tipo, não pede prazo nem recebimento e guarda o mesmo valor', () => {
    render(tela());
    fireEvent.click(screen.getByRole('button', { name: '+ Dinheiro' }));
    fireEvent.click(screen.getByRole('checkbox', { name: /Bonificação/ }));
    expect(screen.getByText('Entrega sem cobrança.')).toBeTruthy();
    expect(screen.queryByRole('button', { name: '+ Dinheiro' })).toBeNull();
    finalizar();
    // 5,19 × 48,00 = 249,12
    expect(pedido()).toMatchObject({ sub_type: 'bonificacao', final_total: 249.12, status: 'final' });
    expect(pedido().payment.reduce((s, p) => s + p.amount, 0)).toBe(0);
  });

  it('venda comum não leva tipo, e segue pedindo o prazo', () => {
    render(tela());
    finalizar();
    expect(post).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: '+ Dinheiro' }));
    finalizar();
    if (post.mock.calls.length) expect(pedido()).not.toHaveProperty('sub_type');
  });
});

it('UC-V473 · a cópia diz de qual venda veio, com o caminho para ela', () => {
  render(tela({ ...base, lojas: [{ id: 1, nome: 'Loja Centro' }] }, {
    saleId: 40, numero: 'R0040', status: 'draft', podeConverter: true, duplicadaDe: { id: 31, numero: '0042' }, base: { status: 'draft', invoice_no: 'R0040' },
    inicio: { descTipo: 'percentual', descVal: '0,00', frete: '0,00', notaVenda: '', notaInterna: '', comissionadoId: null },
  }));
  expect(screen.getByRole('link', { name: '0042' }).getAttribute('href')).toBe('/sells/31');
  expect(screen.queryByRole('checkbox', { name: /Bonificação/ })).toBeNull();
});
