/**
 * Venda V3 — "Consultar produto… F3" abre a consulta em tabela e lança o item escolhido.
 *
 * @covers-us UC-V412 · UC-V426 · UC-V451 · UC-V453 · UC-V454 · UC-V455 · UC-V456
 * @covers-us US-SELL-088
 *
 * Âncora: `ConsultaProduto` de `prototipo-ui/cowork/Wagner/venda-v3.jsx`. A consulta não tem
 * busca própria: usa a do passo 2 (catálogo da cena; gravando, `/products/list`). Gravando, o
 * EAN vem da busca (UC-V453); a categoria (UC-V426) e o código de fábrica (UC-V454), da rota da
 * V3. O filtro por categoria (UC-V455) é pedido ao servidor, e não aplicado sobre a lista.
 *
 * Fixtures e mocks copiados de `sells-v3-fechamento-prototipo.test.tsx` (UC-V409), com um
 * catálogo de cena preenchido.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { post: vi.fn(), get: vi.fn() },
  usePage: () => ({ url: '/sells/create-v3', props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => children,
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

import SellsCreateV3 from '@/Pages/Sells/CreateV3';
import { codigoDeFabrica, LIMITE_DA_CONSULTA, parametrosDaConsulta } from '@/Pages/Sells/_components/v3/consulta-produto-dominio';

const cliente = {
  cod: '0001', nome: 'Consumidor final', padrao: true, doc: '—', ie: '—',
  contrib: 'nao' as const, regime: '—', fone: '—', email: '—', emailNfe: '—',
  contato: 'Consumidor final', endereco: '—', cidade: 'Cidade de teste', uf: 'SC',
  grupo: '—', prazo: 'À vista', tabela: null,
};

/* Uma linha de 10,00: com o desconto zerado, o líquido da comissão é 10,00. */
const linha = {
  k: 1, sku: 'SKU-1', nome: 'Produto de teste', un: 'un', medidas: null,
  qtd: '1', preco: '10,00', desc: '0', acr: '0', estoque: 5,
};

const cena = {
  cliente,
  clientes: [cliente],
  itens: [linha],
  catalogo: [
    { sku: 'LONA-440', nome: 'Lona front-light 440g', un: 'm²', preco: 38, estoque: 120, tipo: 'produto' as const,
      ean: '7890000000011', fabrica: 'FL-440', categoria: 'Lonas' },
    { sku: 'INST-01', nome: 'Instalação em fachada', un: 'h', preco: 90, estoque: null, tipo: 'servico' as const,
      ean: null, fabrica: null, categoria: 'Serviços' },
  ],
  tabelas: ['Balcão — preço padrão'],
  fsm: [
    { key: 'rascunho', label: 'Rascunho', acao: 'Salvar como orçamento', role: 'sell.create', efeitos: [] },
    { key: 'entregue', label: 'Entregue', acao: null, role: null, efeitos: [] },
  ],
  papeisDoUsuario: ['sell.create'],
  executantes: [],
  permissoes: { editarPrecoItem: true },
  transportadoras: [],
};

const gravacao = {
  locationId: 1,
  contactId: 1,
  clienteNome: 'Consumidor final',
  permissoes: { editarPreco: true, editarDesconto: true, descontoMaximo: null, criarCliente: false, registrarPagamento: true },
  prazo: { numero: null, tipo: null },
  config: {
    dataEditavel: false, descontoDaVenda: true, descontoPadrao: 0, impostoDoPedido: true, precoMinimo: false,
    venderSemEstoque: true, comissionado: { tipo: null, obrigatorio: false }, prazoObrigatorio: false,
    rascunho: true, aPrazo: true, recorrente: true, arredondamento: 0, somaNaLinha: false,
  },
  comissionados: [],
  tabelas: [{ id: 0, nome: 'Preço padrão' }],
  tabelaPadraoId: null,
  categorias: [{ id: 31, nome: 'Lonas' }, { id: 32, nome: 'Adesivos' }],
};

afterEach(() => vi.unstubAllGlobals());

const consulta = () => screen.getByRole('dialog', { name: 'Consulta de produtos e serviços' });

/** Abre o seletor de categoria da consulta e escolhe uma opção. */
const escolherCategoria = async (nome: string) => {
  // O Radix usa captura de ponteiro e rolagem, que o jsdom não tem.
  Object.assign(Element.prototype, { hasPointerCapture: () => false, scrollIntoView: () => undefined });
  fireEvent.keyDown(within(consulta()).getByRole('combobox', { name: 'Filtrar por categoria' }), { key: 'ArrowDown' });
  fireEvent.keyDown(await screen.findByRole('option', { name: nome }), { key: 'Enter' });
};

describe('UC-V412 · consultar produto em tabela', () => {
  it('sem gravar, o botão abre a consulta com o catálogo inteiro e as colunas da âncora', () => {
    render(<SellsCreateV3 businessId={1} cena={cena} />);
    fireEvent.click(screen.getByRole('button', { name: 'Consultar produto… F3' }));

    const d = consulta();
    for (const c of ['SKU', 'Produto / serviço', 'Cód. EAN', 'Cód. fábrica', 'Categoria', 'Tipo', 'Unid.', 'Tabela', 'Estoque']) {
      expect(within(d).getByRole('columnheader', { name: c })).toBeTruthy();
    }
    expect(within(d).getByText('7890000000011')).toBeTruthy();
    expect(within(d).getByText('FL-440')).toBeTruthy();
    expect(within(d).getByText('Lonas')).toBeTruthy();
    expect(within(d).getByText('serviço')).toBeTruthy();
  });

  it('F3 abre a consulta e tira o F3 do navegador', async () => {
    render(<SellsCreateV3 businessId={1} cena={cena} />);
    expect(screen.queryByRole('dialog', { name: 'Consulta de produtos e serviços' })).toBeNull();
    const ev = new KeyboardEvent('keydown', { key: 'F3', cancelable: true, bubbles: true });
    act(() => {
      window.dispatchEvent(ev);
    });
    expect(ev.defaultPrevented).toBe(true);
    expect(await screen.findByRole('dialog', { name: 'Consulta de produtos e serviços' })).toBeTruthy();
  });

  it('escolher na consulta abre o mesmo lançamento da busca do passo 2', () => {
    render(<SellsCreateV3 businessId={1} cena={cena} />);
    fireEvent.click(screen.getByRole('button', { name: 'Consultar produto… F3' }));
    fireEvent.click(within(consulta()).getByRole('button', { name: 'Lançar Lona front-light 440g' }));

    expect(screen.queryByRole('dialog', { name: 'Consulta de produtos e serviços' })).toBeNull();
    expect(screen.getByRole('heading', { name: 'Lançar Lona front-light 440g' })).toBeTruthy();
  });

  /* O servidor por rota: `/products/list` devolve a busca; a rota de categorias da V3 devolve
     o nome da categoria por id de produto (UC-V426). */
  const servidor = (categorias: Record<string, string>, extra: Record<string, unknown> = {}, fabricas: Record<string, string[]> = {}, quantos = 1) =>
    vi.fn().mockImplementation(async (url: string) => ({
      ok: true,
      json: async () =>
        String(url).includes('/sells/create-v3/categorias-de-produtos')
          ? { categorias, fabricas }
          : Array.from({ length: quantos }, (_, i) => (
              { product_id: 7 + i, variation_id: 70 + i, name: 'Banner lona', variation: 'DUMMY', type: 'single', enable_stock: 1,
                qty_available: 4, selling_price: 25, sub_sku: `BAN-${i + 1}`, unit: 'un', ...extra }
            )),
    }));

  it('gravando, busca no cadastro a partir de 2 letras e mostra travessão no que o servidor não devolve', async () => {
    const fetchFalso = servidor({});
    vi.stubGlobal('fetch', fetchFalso);
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
    fireEvent.click(screen.getByRole('button', { name: 'Consultar produto… F3' }));

    expect(within(consulta()).getByText('Digite pelo menos 2 letras ou escolha uma categoria.')).toBeTruthy();

    fireEvent.change(within(consulta()).getByRole('textbox', { name: 'Buscar produto' }), { target: { value: 'ban' } });
    const linha = (await within(consulta()).findByText('Banner lona')).closest('tr') as HTMLElement;
    // A primeira chamada pode ser a dos dados do cliente (UC-V428); a busca é a do /products/list.
    expect(fetchFalso.mock.calls.map((c) => String(c[0])).some((u) => u.includes('/products/list?'))).toBe(true);
    // SKU · nome · EAN · fábrica · categoria — as três do meio sem dado do servidor.
    const celulas = within(linha).getAllByRole('cell').map((c) => c.textContent);
    expect(celulas.slice(2, 5)).toEqual(['—', '—', '—']);
  });

  it('gravando, o F3 é o único botão que procura produto, e lança igual ao clique no resultado da busca', async () => {
    vi.stubGlobal('fetch', servidor({}));
    // O "Lançar item" aberto, como o operador o vê: texto e valores dos campos, preço junto.
    const lancamento = () => {
      const d = screen.getByRole('dialog', { name: 'Lançar Banner lona' });
      return { texto: d.textContent, campos: Array.from(d.querySelectorAll('input')).map((i) => i.value) };
    };

    render(<SellsCreateV3 businessId={98} cena={cena} gravacao={gravacao} />);
    expect(screen.queryByRole('button', { name: /Procurar na lista/ })).toBeNull();
    fireEvent.change(screen.getByPlaceholderText(/Buscar produto por nome/), { target: { value: 'ban' } });
    fireEvent.click(await screen.findByRole('option', { name: /Banner lona/ }, { timeout: 2000 }));
    const peloClique = lancamento();
    cleanup();

    render(<SellsCreateV3 businessId={98} cena={cena} gravacao={gravacao} />);
    fireEvent.click(screen.getByRole('button', { name: 'Consultar produto… F3' }));
    fireEvent.change(within(consulta()).getByRole('textbox', { name: 'Buscar produto' }), { target: { value: 'ban' } });
    fireEvent.click(await within(consulta()).findByRole('button', { name: 'Lançar Banner lona' }, { timeout: 2000 }));

    expect(lancamento()).toEqual(peloClique);
    expect(peloClique.campos).toContain('25,00');
  });

  it('UC-V426 · gravando, a categoria vem do cadastro pela rota da V3; sem EAN e sem fábrica, travessão', async () => {
    const fetchFalso = servidor({ 7: 'Lonas e banners' });
    vi.stubGlobal('fetch', fetchFalso);
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
    fireEvent.click(screen.getByRole('button', { name: 'Consultar produto… F3' }));
    fireEvent.change(within(consulta()).getByRole('textbox', { name: 'Buscar produto' }), { target: { value: 'ban' } });

    await within(consulta()).findByText('Lonas e banners');
    const linha = within(consulta()).getByText('Banner lona').closest('tr') as HTMLElement;
    const celulas = within(linha).getAllByRole('cell').map((c) => c.textContent);
    expect(celulas.slice(2, 5)).toEqual(['—', '—', 'Lonas e banners']);

    // A rota de categorias recebe só o id que a busca achou; o preço segue o da busca.
    const urlCategorias = fetchFalso.mock.calls.map((c) => String(c[0])).find((u) => u.includes('categorias-de-produtos'));
    expect(urlCategorias).toContain('ids%5B%5D=7');
  });

  it.each([
    ['o EAN do cadastro', { ean: '4006381333931' }, '4006381333931'],
    ['o SKU que já é um EAN, com o campo em branco', { ean: null, sub_sku: '96385074' }, '96385074'],
    ['travessão, com o campo em branco e o SKU interno', { ean: null }, '—'],
  ])('UC-V453 · gravando, a coluna Cód. EAN mostra %s', async (_caso, extra, esperado) => {
    vi.stubGlobal('fetch', servidor({}, extra));
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
    fireEvent.click(screen.getByRole('button', { name: 'Consultar produto… F3' }));
    fireEvent.change(within(consulta()).getByRole('textbox', { name: 'Buscar produto' }), { target: { value: 'ban' } });
    const linhaDaLona = (await within(consulta()).findByText('Banner lona')).closest('tr') as HTMLElement;
    expect(within(linhaDaLona).getAllByRole('cell')[2]!.textContent).toBe(esperado);
  });

  it('UC-V454 · gravando, mostra o código de fábrica do cadastro e diz quando há mais de um', async () => {
    const fetchFalso = servidor({}, {}, { 70: ['NOVO-9', 'FL-440', 'ANT-1'] });
    vi.stubGlobal('fetch', fetchFalso);
    render(<SellsCreateV3 businessId={98} cena={cena} gravacao={gravacao} />);
    fireEvent.click(screen.getByRole('button', { name: 'Consultar produto… F3' }));
    fireEvent.change(within(consulta()).getByRole('textbox', { name: 'Buscar produto' }), { target: { value: 'fl-44' } });

    // Dos três, o que casa com a busca; os outros ficam na dica da célula.
    const celula = await within(consulta()).findByTitle('NOVO-9 · FL-440 · ANT-1');
    expect(celula.textContent).toBe('FL-440 +2');
    const urls = fetchFalso.mock.calls.map((c) => String(c[0]));
    expect(new URL(urls.find((u) => u.includes('/products/list?'))!, 'http://x').searchParams.getAll('search_fields[]')).toEqual(['name', 'sku', 'ean', 'lot', 'codigo_fabrica']);
    expect(urls.find((u) => u.includes('categorias-de-produtos'))).toContain('variacoes%5B%5D=70');
  });

  it('UC-V455 · gravando, escolher a categoria busca no cadastro sem digitar nada, e fechar tira o filtro', async () => {
    const fetchFalso = servidor({ 7: 'Lonas' });
    vi.stubGlobal('fetch', fetchFalso);
    const buscas = () => fetchFalso.mock.calls.map((c) => String(c[0])).filter((u) => u.includes('/products/list?'));
    render(<SellsCreateV3 businessId={98} cena={cena} gravacao={gravacao} />);
    fireEvent.click(screen.getByRole('button', { name: 'Consultar produto… F3' }));
    await escolherCategoria('Lonas');

    expect(await within(consulta()).findByText('Banner lona')).toBeTruthy();
    expect(buscas()).toHaveLength(1);
    expect(new URL(buscas()[0]!, 'http://x').searchParams.get('categoria_id')).toBe('31');

    // Fechou: o passo 2 não guarda o filtro nem fica com a lista da categoria na tela.
    fireEvent.click(within(consulta()).getByRole('button', { name: 'Fechar' }));
    expect(screen.queryByText('Banner lona')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Consultar produto… F3' }));
    expect(within(consulta()).getByRole('combobox', { name: 'Filtrar por categoria' }).textContent).toContain('Todas as categorias');
  });

  it('UC-V455 · sem gravar, o filtro usa as categorias do catálogo da cena', async () => {
    render(<SellsCreateV3 businessId={98} cena={cena} />);
    fireEvent.click(screen.getByRole('button', { name: 'Consultar produto… F3' }));
    await escolherCategoria('Serviços');
    expect(within(consulta()).getByText('Instalação em fachada')).toBeTruthy();
    expect(within(consulta()).queryByText('Lona front-light 440g')).toBeNull();
  });

  it('UC-V455 · mostra até 50 e avisa quando o cadastro tem mais; a lista do passo 2 segue com 12', async () => {
    vi.stubGlobal('fetch', servidor({}, {}, {}, LIMITE_DA_CONSULTA + 1));
    render(<SellsCreateV3 businessId={98} cena={cena} gravacao={gravacao} />);
    fireEvent.click(screen.getByRole('button', { name: 'Consultar produto… F3' }));
    fireEvent.change(within(consulta()).getByRole('textbox', { name: 'Buscar produto' }), { target: { value: 'ban' } });
    expect(await within(consulta()).findByText('Mostrando os 50 primeiros. Digite mais para achar os outros.')).toBeTruthy();
    expect(within(consulta()).getAllByText('Banner lona')).toHaveLength(50);
    fireEvent.click(within(consulta()).getByRole('button', { name: 'Fechar' }));
    expect(screen.getAllByText('Banner lona')).toHaveLength(12);
  });

  it('UC-V456 · só a tabela rola: a janela é uma coluna e o rodapé fica fora da rolagem', () => {
    // O jsdom não desenha: o que dá para travar aqui é a estrutura. A medida está no casos.md.
    render(<SellsCreateV3 businessId={98} cena={cena} />);
    fireEvent.click(screen.getByRole('button', { name: 'Consultar produto… F3' }));
    const rolagem = within(consulta()).getByRole('table').parentElement!;
    const coluna = rolagem.parentElement!;
    expect(coluna.parentElement).toBe(consulta());
    expect(coluna.className.split(/\s+/)).toEqual(expect.arrayContaining(['flex', 'flex-col', 'max-h-[calc(80vh-50px)]']));
    expect(coluna.contains(within(consulta()).getByRole('button', { name: 'Fechar' }))).toBe(true);
    expect(rolagem.className.split(/\s+/)).toEqual(expect.arrayContaining(['min-h-0', 'flex-1', 'overflow-auto']));
    expect(rolagem.contains(within(consulta()).getByRole('button', { name: 'Fechar' }))).toBe(false);
  });
});

describe('UC-V454 e UC-V455 · o que a consulta pede e mostra', () => {
  it('sem categoria, o parâmetro não vai; com ela, vai junto do limite de um a mais', () => {
    expect(parametrosDaConsulta(' ban ', 1, null, '', ['name']).get('categoria_id')).toBeNull();
    const q = parametrosDaConsulta('', 1, 5, '31', ['name']);
    expect([q.get('term'), q.get('location_id'), q.get('price_group'), q.get('categoria_id'), q.get('limite')]).toEqual(['', '1', '5', '31', '51']);
  });

  it('o código mostrado é o que casa com a busca; sem casar, o mais recente; sem código, nenhum', () => {
    expect(codigoDeFabrica(['NOVO', 'FL-440'], 'lona fl-4')).toBe('FL-440');
    expect(codigoDeFabrica(['NOVO', 'FL-440'], 'lona')).toBe('NOVO');
    expect(codigoDeFabrica([], 'lona')).toBeNull();
  });
});

describe('UC-V451 · peça reservada para outra venda ou OS', () => {
  const reserva = { disponivel: 7, reservado: 3, limite: 7, texto: '7 disponíveis, 3 reservadas', aviso: 'A venda leva mais do que o disponível: parte desta peça está reservada para outra venda ou OS.' };
  const abrirLancamento = async (pecas: Record<string, unknown>) => {
    const fetchFalso = vi.fn().mockImplementation(async (url: string) => ({
      ok: true,
      json: async () => {
        if (String(url).includes('/sells/pecas-reservadas')) return { pecas };
        if (String(url).includes('categorias-de-produtos')) return { categorias: {} };
        return [{ product_id: 7, variation_id: 70, name: 'Banner lona', variation: 'DUMMY', type: 'single', enable_stock: 1, qty_available: 10, selling_price: 25, sub_sku: 'BAN-1', unit: 'un' }];
      },
    }));
    vi.stubGlobal('fetch', fetchFalso);
    render(<SellsCreateV3 businessId={98} cena={cena} gravacao={gravacao} />);
    fireEvent.click(screen.getByRole('button', { name: 'Consultar produto… F3' }));
    fireEvent.change(within(consulta()).getByRole('textbox', { name: 'Buscar produto' }), { target: { value: 'ban' } });
    fireEvent.click(await within(consulta()).findByRole('button', { name: 'Lançar Banner lona' }));
    await screen.findByRole('heading', { name: 'Lançar Banner lona' });
    const chamadas = () => fetchFalso.mock.calls.map((c) => String(c[0])).filter((u) => u.includes('/sells/pecas-reservadas'));
    await vi.waitFor(() => expect(chamadas().length).toBeGreaterThan(0));
    return chamadas;
  };

  it('o lançamento mostra a conta e avisa quando a quantidade passa do disponível', async () => {
    const chamadas = await abrirLancamento({ 70: reserva });
    expect(await screen.findByText('7 disponíveis, 3 reservadas')).toBeTruthy();
    expect(chamadas()[0]).toContain('location_id=1');
    expect(chamadas()[0]).toContain('variacoes%5B%5D=70');
    expect(screen.queryByText(reserva.aviso)).toBeNull();
    fireEvent.change(screen.getByLabelText(/^Quantidade/), { target: { value: '8' } });
    expect(await screen.findByText(reserva.aviso)).toBeTruthy();
  });

  it('sem reserva, nada aparece', async () => {
    await abrirLancamento({});
    expect(screen.queryByText(/reservadas?/)).toBeNull();
  });
});
