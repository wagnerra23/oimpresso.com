/**
 * Venda V3 no balcão, só com o teclado (Sells/CreateV3.casos.md · UC-V461).
 *
 * @covers-us US-SELL-081
 *
 * Render real da tela, do lançamento e da conta; só o servidor é de mentira. O teste digita como o
 * balcão digita e não clica em nada.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { post: vi.fn(), put: vi.fn(), get: vi.fn() },
  usePage: () => ({ url: '/sells/create-v3', props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => children,
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

import { router } from '@inertiajs/react';
import SellsCreateV3 from '@/Pages/Sells/CreateV3';
import { posicaoDoCodigo } from '@/Pages/Sells/_components/v3/useTecladoDaBusca';

const cliente = {
  cod: 'CO0001', nome: 'Cliente do balcão', padrao: true, doc: '—', ie: '—', contrib: 'nao' as const, regime: '—',
  fone: '—', email: '—', emailNfe: '—', contato: 'Cliente do balcão', endereco: '—', cidade: 'Cidade de teste', uf: 'SC',
  grupo: '—', prazo: 'À vista', tabela: null,
};
const cena = {
  cliente, clientes: [cliente], itens: [], catalogo: [], tabelas: [], fsm: [], papeisDoUsuario: [], executantes: [],
  permissoes: { editarPrecoItem: true }, transportadoras: [],
};
const gravacao = {
  locationId: 1, contactId: 1, clienteNome: 'Cliente do balcão',
  permissoes: { editarPreco: true, editarDesconto: true, descontoMaximo: null, criarCliente: false, registrarPagamento: true },
  prazo: { numero: null, tipo: null },
  config: {
    dataEditavel: false, descontoDaVenda: true, descontoPadrao: 0, impostoDoPedido: true, precoMinimo: false,
    venderSemEstoque: true, comissionado: { tipo: null, obrigatorio: false }, prazoObrigatorio: false,
    rascunho: true, aPrazo: true, recorrente: true, arredondamento: 0, somaNaLinha: false,
  },
  comissionados: [], tabelas: [{ id: 0, nome: 'Preço padrão' }], tabelaPadraoId: null,
};
const linha = (id: number, name: string, sub_sku: string) => ({
  product_id: id, variation_id: id * 10, name, type: 'single', variation: 'DUMMY', sub_sku, unit: 'm2',
  selling_price: '50.0000', sell_price_inc_tax: '50.0000', variation_group_price: null, enable_stock: 1, qty_available: '100', ean: null,
});
const LONA = linha(1, 'Lona impressa', 'LN-01');
const VINIL = linha(2, 'Lona vinil', 'VINIL');

let daBusca = [LONA, VINIL];
beforeEach(() => {
  daBusca = [LONA, VINIL];
  globalThis.fetch = vi.fn((url: string) =>
    Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve(String(url).startsWith('/products/list') ? daBusca : {}) }),
  ) as unknown as typeof fetch;
});
afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

const abrir = () => render(<SellsCreateV3 businessId={1} cena={cena as never} gravacao={gravacao as never} />);
const campoDaBusca = () => screen.getByRole('combobox', { name: 'Buscar produto' }) as HTMLInputElement;
const tecla = (key: string, extra = {}) => fireEvent.keyDown(document.activeElement ?? document.body, { key, ...extra });
const escrever = (value: string) => fireEvent.change(document.activeElement as HTMLInputElement, { target: { value } });
const esperarAchados = () => screen.findByRole('listbox', { name: 'Produtos encontrados' }, { timeout: 5000 });
const rotulo = () => document.activeElement?.getAttribute('aria-label');

/** Uma linha inteira: busca, seta se precisar, peças, altura, largura, com Enter entre elas. */
async function lancar(busca: string, setas: number, [pecas, altura, largura]: [string, string, string]) {
  campoDaBusca().focus();
  escrever(busca);
  await esperarAchados();
  for (let i = 0; i < setas; i++) tecla('ArrowDown');
  tecla('Enter');
  await screen.findByRole('dialog');
  screen.getByLabelText('Peças').focus();
  escrever(pecas);
  tecla('Enter');
  expect(rotulo()).toBe('Altura');
  escrever(altura);
  tecla('Enter');
  expect(rotulo()).toBe('Largura');
  escrever(largura);
  tecla('Enter');
  await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
  await waitFor(() => expect(document.activeElement).toBe(campoDaBusca()));
}

describe('UC-V461 · venda por medida sem tocar no mouse', () => {
  it('três itens com medida entram e a venda grava com Ctrl+Enter', async () => {
    abrir();
    await lancar('lona', 0, ['3', '2,37', '0,73']);
    await lancar('lona', 1, ['2', '0,50', '1,00']);
    await lancar('lona', 0, ['1', '1,125', '2']);

    // 5,1903 → 5,19 com 2 casas; 1,00; 2,25. O que o servidor recebe sai da mesma linha.
    expect(screen.getByText('3 peças de 2,37 × 0,73 m')).toBeTruthy();
    expect(screen.getByText('1 peça de 1,125 × 2,00 m')).toBeTruthy();
    expect(campoDaBusca().value).toBe('');
    expect(router.post).not.toHaveBeenCalled();
    tecla('Enter', { ctrlKey: true });
    expect(router.post).toHaveBeenCalledTimes(1);
    const envio = (router.post as ReturnType<typeof vi.fn>).mock.calls[0]?.[1] as { products: Record<string, unknown> | unknown[]; producao_linhas: unknown[] };
    expect(Object.values(envio.products)).toHaveLength(3);
    expect(JSON.stringify(Object.values(envio.products).map((p) => (p as { variation_id: number }).variation_id))).toBe('[10,20,10]');
  });

  it('a medida nasce em branco e não deixa adicionar sem ela', async () => {
    abrir();
    campoDaBusca().focus();
    escrever('lona');
    await esperarAchados();
    tecla('Enter');
    await screen.findByRole('dialog');
    expect((screen.getByLabelText('Altura') as HTMLInputElement).value).toBe('');
    expect((screen.getByLabelText('Largura') as HTMLInputElement).value).toBe('');
    expect((screen.getByRole('button', { name: 'Adicionar à venda' }) as HTMLButtonElement).disabled).toBe(true);
  });

  it('leitor de código: o Enter que chega antes da resposta abre só o código lido', async () => {
    abrir();
    campoDaBusca().focus();
    escrever('VINIL');
    tecla('Enter');
    expect(await screen.findByRole('dialog', { name: 'Lançar Lona vinil' })).toBeTruthy();
  });

  it('controle: com vários achados e nenhum código igual, o Enter adiantado não escolhe por ninguém', async () => {
    abrir();
    campoDaBusca().focus();
    escrever('lona');
    tecla('Enter');
    await esperarAchados();
    await act(async () => { await Promise.resolve(); });
    expect(screen.queryByRole('dialog')).toBeNull();
    expect(screen.getAllByRole('option')[0]?.getAttribute('aria-selected')).toBe('true');
  });

  it('a seta dá a volta na lista e o Esc limpa a busca', async () => {
    abrir();
    campoDaBusca().focus();
    escrever('lona');
    await esperarAchados();
    tecla('ArrowUp');
    expect(screen.getAllByRole('option')[1]?.getAttribute('aria-selected')).toBe('true');
    tecla('Escape');
    expect(campoDaBusca().value).toBe('');
  });

  it('código igual vence o primeiro da lista', () => {
    expect(posicaoDoCodigo([{ sku: 'A' }, { sku: 'B', ean: '789' }], ' 789 ')).toBe(1);
    expect(posicaoDoCodigo([{ sku: 'A' }], 'x')).toBe(-1);
    expect(posicaoDoCodigo([{ sku: '' }], '')).toBe(-1);
  });
});

describe('UC-V463 · depois de vender, a próxima venda começa ali', () => {
  const salva = { id: 34, numero: '0034', total: 339.52, ordemDeEntrega: '/sells/34/ordem-de-entrega.pdf' };
  const comSalva = (vendaSalva: typeof salva | (Omit<typeof salva, 'ordemDeEntrega'> & { ordemDeEntrega: null }) | null) =>
    render(<SellsCreateV3 businessId={1} cena={cena as never} gravacao={gravacao as never} vendaSalva={vendaSalva} />);

  it('mostra a venda gravada com o papel, e some quando entra o primeiro item', async () => {
    comSalva(salva);
    expect(screen.getByText(/gravada, R\$\s339,52/)).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Ordem de entrega' }).getAttribute('href')).toBe('/sells/34/ordem-de-entrega.pdf');
    expect(screen.getByRole('link', { name: 'Abrir a venda' }).getAttribute('href')).toBe('/sells/34');
    await lancar('lona', 0, ['1', '1', '1']);
    expect(screen.queryByRole('link', { name: 'Abrir a venda' })).toBeNull();
  });

  it('controle: função desligada não oferece o papel; tela aberta do zero não mostra nada', () => {
    comSalva({ ...salva, ordemDeEntrega: null });
    expect(screen.queryByRole('link', { name: 'Ordem de entrega' })).toBeNull();
    expect(screen.getByRole('link', { name: 'Abrir a venda' })).toBeTruthy();
    cleanup();
    comSalva(null);
    expect(screen.queryByRole('link', { name: 'Abrir a venda' })).toBeNull();
  });
});

describe('UC-V482 · a recusa fica até a venda ser corrigida', () => {
  it('sair do campo sem mudar o valor não apaga o aviso; informar o prazo apaga, e a venda grava', async () => {
    render(<SellsCreateV3 businessId={1} cena={cena as never} gravacao={{ ...gravacao, config: { ...gravacao.config, prazoObrigatorio: true } } as never} />);
    await lancar('lona', 0, ['1', '2', '1']);
    const qtd = screen.getByLabelText(/^R\$ valor — /) as HTMLInputElement;
    fireEvent.change(qtd, { target: { value: '40' } });
    qtd.focus();
    tecla('Enter', { ctrlKey: true });
    expect(screen.getByText(/exige prazo de pagamento/)).toBeTruthy();
    fireEvent.blur(qtd); // "40" vira "40,00": o valor é o mesmo
    expect((screen.getByLabelText(/^R\$ valor — /) as HTMLInputElement).value).not.toBe('40');
    expect(screen.getByText(/exige prazo de pagamento/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: /Observações e produção/ }));
    fireEvent.change(screen.getByLabelText('Prazo de pagamento'), { target: { value: '30' } });
    expect(screen.queryByText(/exige prazo de pagamento/)).toBeNull();
    tecla('Enter', { ctrlKey: true });
    expect(router.post).toHaveBeenCalledTimes(1);
  });
});
