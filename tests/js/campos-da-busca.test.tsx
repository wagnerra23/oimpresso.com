/**
 * UC-V456 (CreateV3.casos.md): o operador escolhe em quais campos a busca de produto procura.
 * Âncora: pedido do [W] em 2026-12-29 e o "Configurar busca" do Blade.
 * REGRA MESTRE (valor): a troca de tabela refaz a busca de cada linha e NÃO pode depender da escolha.
 */
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { post: vi.fn(), get: vi.fn() },
  usePage: () => ({ url: '/sells/create-v3', props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => children,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import SellsCreateV3 from '@/Pages/Sells/CreateV3';
import { alternarCampo, juntarCamposDaBusca, loadSearchFields, saveSearchFields } from '@/Lib/campos-da-busca';
import { parametrosDaBusca } from '@/Pages/Sells/_components/v3/tabela-preco-dominio';
import { enviarProdutoEscolhido } from '@/Lib/produto-escolhido';

const ANTIGA = 'oimpresso.sells.product_search_fields';
const NOVA = 'oimpresso.sells.product_search_fields.v2';

const cliente = {
  cod: 'CO0001', nome: 'Cliente do balcão', padrao: true, doc: '—', ie: '—', contrib: 'nao' as const, regime: '—', fone: '—',
  email: '—', emailNfe: '—', contato: 'Cliente do balcão', endereco: '—', cidade: 'Cidade do Cadastro', uf: 'PR', grupo: '—', prazo: 'À vista', tabela: null,
};
const cena = {
  cliente, clientes: [cliente], itens: [], catalogo: [], tabelas: [], fsm: [], papeisDoUsuario: [],
  executantes: [], permissoes: { editarPrecoItem: true }, transportadoras: [],
};
const gravacao = {
  locationId: 1, contactId: 1, clienteNome: 'Cliente do balcão', nomesDosCampos: { 1: 'Referência' },
  permissoes: { editarPreco: true, editarDesconto: true, descontoMaximo: null, criarCliente: false, registrarPagamento: true },
  prazo: { numero: null, tipo: null },
  config: {
    dataEditavel: false, descontoDaVenda: true, descontoPadrao: 0, impostoDoPedido: true, precoMinimo: false, venderSemEstoque: true,
    comissionado: { tipo: null, obrigatorio: false }, prazoObrigatorio: false, rascunho: true, aPrazo: true, recorrente: true, arredondamento: 0, somaNaLinha: false,
  },
  comissionados: [], tabelas: [{ id: 0, nome: 'Preço padrão' }], tabelaPadraoId: null,
};
const LONA = { product_id: 42, variation_id: 420, name: 'Lona 440g', variation: 'DUMMY', type: 'single', enable_stock: 1, qty_available: '18', selling_price: '37.5', sub_sku: 'LON-7', unit: 'un' };

let pedidos: URLSearchParams[] = [];
const campos = (q: URLSearchParams | undefined) => q?.getAll('search_fields[]') ?? null;
beforeEach(() => {
  pedidos = [];
  window.localStorage.clear();
  vi.spyOn(window, 'focus').mockImplementation(() => {});
  vi.spyOn(globalThis, 'fetch').mockImplementation(async (url: RequestInfo | URL) => {
    const [rota, qs] = String(url).split('?');
    if (rota !== '/products/list') return new Response('{}', { status: 200 });
    const q = new URLSearchParams(qs);
    pedidos.push(q);
    // Como o servidor: sem `search_fields` vale nome e SKU; o SKU só acha quando está entre os campos.
    const pedidosCampos = q.getAll('search_fields[]');
    const acha = q.get('term') === 'LON-7' && (pedidosCampos.length === 0 || pedidosCampos.includes('sku'));
    return new Response(JSON.stringify(acha ? [LONA] : []), { status: 200 });
  });
});
afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

describe('UC-V456 · a escolha guardada', () => {
  it('sem escolha, procura em nome, SKU, EAN e lote; com conteúdo inválido, também', () => {
    expect(loadSearchFields()).toEqual(['name', 'sku', 'ean', 'lot']);
    window.localStorage.setItem(NOVA, '{quebrado');
    expect(loadSearchFields()).toEqual(['name', 'sku', 'ean', 'lot']);
    window.localStorage.setItem(NOVA, '["inventado"]');
    expect(loadSearchFields()).toEqual(['name', 'sku', 'ean', 'lot']);
  });

  it('a escolha antiga com SKU continua achando pelo EAN; sem SKU, não ganha o EAN', () => {
    window.localStorage.setItem(ANTIGA, '["sku","product_custom_field3"]');
    expect(loadSearchFields()).toEqual(['sku', 'product_custom_field3', 'ean']);
    window.localStorage.setItem(ANTIGA, '["name"]');
    expect(loadSearchFields()).toEqual(['name']);
    // Desmarcar o EAN depois vale mais que a escolha antiga.
    window.localStorage.setItem(ANTIGA, '["sku"]');
    saveSearchFields(['sku']);
    expect(loadSearchFields()).toEqual(['sku']);
  });

  it('desmarcar o último campo volta para o nome', () => {
    expect(alternarCampo(['sku'], 'sku')).toEqual(['name']);
  });

  it('só o SKU marcado avisa o servidor para não levar o EAN junto', () => {
    expect(campos(juntarCamposDaBusca(new URLSearchParams(), ['sku']))).toEqual(['sku', 'sem_ean']);
    expect(campos(juntarCamposDaBusca(new URLSearchParams(), ['sku', 'ean']))).toEqual(['sku', 'ean']);
    expect(campos(juntarCamposDaBusca(new URLSearchParams(), ['name']))).toEqual(['name']);
  });
});

describe('UC-V456 · a troca de tabela não usa a escolha', () => {
  it('os parâmetros que refazem o preço de cada linha saem sem campos, qualquer que seja a escolha', () => {
    saveSearchFields(['product_custom_field1']);
    expect(campos(parametrosDaBusca('Lona 440g', 1, 7))).toEqual([]);
  });
});

describe('UC-V456 · na Venda V3', () => {
  const buscar = (termo: string) => fireEvent.change(screen.getByPlaceholderText(/Buscar produto por nome/), { target: { value: termo } });

  it('mostra o nome que a empresa deu, e desmarcar um campo refaz a busca sem ele', async () => {
    render(<SellsCreateV3 cena={cena as never} gravacao={gravacao as never} />);
    buscar('LON-7');
    await screen.findByRole('button', { name: /Lona 440g/ }, { timeout: 2000 });
    expect(campos(pedidos.at(-1))).toEqual(['name', 'sku', 'ean', 'lot']);

    fireEvent.click(screen.getByRole('button', { name: 'Configurar campos de busca' }));
    const painel = within(await screen.findByRole('group', { name: 'Campos de busca' }));
    expect(painel.getByLabelText('Referência')).toBeTruthy();
    expect(painel.queryByLabelText('Campo personalizado 1')).toBeNull();
    expect(painel.getByLabelText('Campo personalizado 2')).toBeTruthy();

    fireEvent.click(painel.getByLabelText('EAN (código de barras)'));
    await waitFor(() => expect(campos(pedidos.at(-1))).toEqual(['name', 'sku', 'lot', 'sem_ean']), { timeout: 2000 });
    expect(JSON.parse(window.localStorage.getItem(NOVA) ?? '[]')).toEqual(['name', 'sku', 'lot']);
  });

  it('com o SKU desmarcado, o produto escolhido na lista ainda abre o lançamento', async () => {
    saveSearchFields(['name']);
    render(<SellsCreateV3 cena={cena as never} gravacao={gravacao as never} />);
    const abrir = vi.spyOn(window, 'open').mockReturnValue(null);
    fireEvent.click(screen.getByRole('button', { name: 'Procurar na lista de produtos' }));
    const canal = new URLSearchParams(String(abrir.mock.calls[0]?.[0]).split('?')[1]).get('canal') ?? '';

    // O mesmo termo já digitado, sem resultado: a mensagem tem de procurar de novo.
    buscar('LON-7');
    await waitFor(() => expect(campos(pedidos.at(-1))).toEqual(['name']), { timeout: 2000 });
    await act(async () => {
      enviarProdutoEscolhido({ canal, produtoId: 42, sku: 'LON-7', nome: 'Lona 440g' });
    });
    await waitFor(() => expect(screen.queryByRole('dialog')?.textContent).toContain('Lona 440g'), { timeout: 2000 });
    expect(campos(pedidos.at(-1))).toEqual([]);
  });
});
