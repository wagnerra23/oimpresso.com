/**
 * Venda V3 gravando — o detalhe do item mostra as abas cujo dado a venda grava.
 *
 * @covers-us UC-V433 UC-V449 UC-V450
 *
 * Até aqui, com a gravação ligada, o detalhe do item era só um aviso (UC-V407): nada dele voltava
 * para a linha. Desde o UC-V417 a venda grava tipo de impressão e local da aplicação de cada linha
 * (`producao_linhas`), e o núcleo sempre gravou a observação do item (`sell_line_note`). Este render
 * prova o caminho inteiro: o operador altera no detalhe e o clique em "Finalizar venda" leva a
 * alteração ao `/pos`. Cada caso tem o controle sem a alteração, para o assert não passar por vácuo.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { post: vi.fn(), get: vi.fn(), put: vi.fn() },
  usePage: () => ({ url: '/sells/create-v3', props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => children,
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

import { router } from '@inertiajs/react';
import SellsCreateV3 from '@/Pages/Sells/CreateV3';

const cliente = {
  cod: '0001', nome: 'Cliente de teste', padrao: true, doc: '—', ie: '—',
  contrib: 'nao' as const, regime: '—', fone: '—', email: '—', emailNfe: '—',
  contato: 'Cliente de teste', endereco: '—', cidade: 'Cidade de teste', uf: 'SC',
  grupo: '—', prazo: 'À vista', tabela: null,
};

/* Uma linha com os ids do cadastro e com medidas, como o lançamento a deixa (2 peças de 3 × 2 m). */
const linha = {
  k: 1, sku: 'SKU-1', nome: 'Lona de teste', un: 'm²', medidas: '2× 3,00×2,00m',
  qtd: '12', preco: '10,00', desc: '0', acr: '0', estoque: 5,
  ids: { productId: 5, variationId: 6, enableStock: false, tipoProduto: 'single', precoVenda: 10, termo: 'Lona de teste' },
  dimensoes: { pecas: 2, altura: 3, largura: 2, area: 12 },
};

const cena = {
  cliente,
  clientes: [cliente],
  itens: [linha],
  catalogo: [],
  tabelas: ['Balcão — preço padrão'],
  fsm: [{ key: 'rascunho', label: 'Rascunho', acao: 'Salvar como orçamento', role: 'sell.create', efeitos: [] }],
  papeisDoUsuario: ['sell.create'],
  executantes: [],
  permissoes: { editarPrecoItem: true },
  transportadoras: [],
};

const gravacao = {
  locationId: 1,
  contactId: 1,
  clienteNome: 'Cliente de teste',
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
};

const abrirDetalhe = () => fireEvent.click(screen.getAllByRole('button', { name: 'Detalhes do item' })[0]!);
const abas = () => screen.getByRole('tablist', { name: 'Detalhe do item' });
const drawer = () => within(screen.getByRole('dialog'));
/* O rodapé do drawer tem "Fechar"; o canto tem o × de mesmo nome. Qualquer um fecha. */
const fecharDetalhe = () => fireEvent.click(drawer().getAllByRole('button', { name: 'Fechar' })[0]!);
const irParaAba = (nome: RegExp) => fireEvent.click(within(abas()).getByRole('tab', { name: nome }));
const rotulosDasAbas = () => within(abas()).getAllByRole('tab').map((t) => (t.textContent ?? '').replace(/\d+$/, '').trim());

async function escolher(campo: string, opcao: string) {
  fireEvent.click(screen.getByRole('combobox', { name: campo }));
  fireEvent.click(await screen.findByRole('option', { name: opcao }));
}

function enviado() {
  const chamada = vi.mocked(router.post).mock.calls.find((c) => c[0] === '/pos');
  expect(chamada, 'Finalizar venda não chamou o /pos').toBeTruthy();
  return chamada![1] as unknown as Record<string, unknown>;
}
const produtos = () => enviado().products as Record<string, unknown>[];
const producao = () => enviado().producao_linhas as (Record<string, unknown> | null)[];

describe('UC-V433 · gravando, o detalhe do item mostra só o que a venda grava', () => {
  beforeEach(() => {
    window.localStorage.clear();
    vi.mocked(router.post).mockClear();
  });

  it('as abas são Geral, Produção, Tributação e Observação; "Impostos" abre a Tributação do cadastro, só para conferir (UC-V407)', async () => {
    const previa = {
      produto: { id: 5, nome: 'Lona de teste' }, ncm: '77090001', ncm_padrao_usado: false, cfop: '5102', nivel: 3,
      uf_origem: 'SC', uf_destino: 'SC', base: 120,
      tributos: [
        { tributo: 'ICMS', aliquota: 0.12, valor: 14.4, codigo: '102' },
        { tributo: 'PIS', aliquota: 0.0165, valor: 1.98, codigo: '01' },
      ],
      total_destacado: 16.38,
    };
    const urls: string[] = [];
    const fetchOriginal = globalThis.fetch;
    globalThis.fetch = vi.fn(async (url: RequestInfo | URL) => {
      urls.push(String(url));
      const corpo = String(url).includes('/impostos') ? previa : {};
      return new Response(JSON.stringify(corpo), { status: 200, headers: { 'Content-Type': 'application/json' } });
    }) as typeof fetch;
    try {
      render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
      fireEvent.click(screen.getAllByRole('button', { name: 'Impostos' })[0]!);

      expect(rotulosDasAbas()).toEqual(['Geral', 'Produção', 'Tributação', 'Observação']);
      expect(within(abas()).getByRole('tab', { name: /^Tributação/ }).getAttribute('aria-selected')).toBe('true');

      // O número vem da rota da venda, para o produto da linha, na UF do cliente.
      expect(await drawer().findByText('77090001')).toBeTruthy();
      const pedido = urls.find((u) => u.includes('/sells/create-v3/produtos/5/impostos'));
      expect(pedido, 'a aba não pediu a prévia do produto da linha').toBeTruthy();
      expect(pedido).toContain('quantidade=12');
      expect(pedido).toContain('valor_unitario=10');
      expect(pedido).toContain('uf_destino=SC');

      // Só leitura: nenhum campo editável, nenhum "Confirmar item", e o caminho para o cadastro.
      expect(drawer().queryAllByRole('textbox')).toHaveLength(0);
      expect(drawer().queryByRole('button', { name: 'Confirmar item' })).toBeNull();
      expect(drawer().getByRole('link', { name: 'Corrigir no cadastro do produto' }).getAttribute('href')).toBe('/products/5/edit');
      // Os valores fixos da cena não aparecem.
      expect(screen.queryByDisplayValue('39199090')).toBeNull();
      expect(screen.queryByText('39199090')).toBeNull();
    } finally {
      globalThis.fetch = fetchOriginal;
    }
  });

  it('a Tributação acusa o produto sem NCM no cadastro (a nota usaria o NCM padrão)', async () => {
    const fetchOriginal = globalThis.fetch;
    globalThis.fetch = vi.fn(async (url: RequestInfo | URL) => {
      const corpo = String(url).includes('/impostos')
        ? { ncm: '77099999', ncm_padrao_usado: true, cfop: '5102', uf_origem: 'SC', uf_destino: 'SC', base: 120, tributos: [], total_destacado: 0 }
        : {};
      return new Response(JSON.stringify(corpo), { status: 200, headers: { 'Content-Type': 'application/json' } });
    }) as typeof fetch;
    try {
      render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
      fireEvent.click(screen.getAllByRole('button', { name: 'Impostos' })[0]!);
      expect(await drawer().findByText('produto sem NCM')).toBeTruthy();
    } finally {
      globalThis.fetch = fetchOriginal;
    }
  });

  it('UC-V474 · item que o Fiscal decidiu como serviço diz que sai na NFS-e, sem ICMS nem NCM na aba', async () => {
    const fetchOriginal = globalThis.fetch;
    globalThis.fetch = vi.fn(async (url: RequestInfo | URL) => {
      const corpo = String(url).includes('/impostos') ? { natureza: 'servico', codigo_servico: '24.01' } : {};
      return new Response(JSON.stringify(corpo), { status: 200, headers: { 'Content-Type': 'application/json' } });
    }) as typeof fetch;
    try {
      render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
      fireEvent.click(screen.getAllByRole('button', { name: 'Impostos' })[0]!);
      expect(await drawer().findByText(/nota de serviço \(NFS-e\), item 24\.01 da lista/)).toBeTruthy();
      expect(drawer().queryByRole('table', { name: 'Impostos do item' })).toBeNull();
      expect(drawer().queryByText('CFOP')).toBeNull();
    } finally {
      globalThis.fetch = fetchOriginal;
    }
  });

  it('controle: com NCM no cadastro, a Tributação não acusa falta de NCM', async () => {
    const fetchOriginal = globalThis.fetch;
    globalThis.fetch = vi.fn(async (url: RequestInfo | URL) => {
      const corpo = String(url).includes('/impostos')
        ? { ncm: '77090001', ncm_padrao_usado: false, cfop: '5102', uf_origem: 'SC', uf_destino: 'SC', base: 120, tributos: [], total_destacado: 0 }
        : {};
      return new Response(JSON.stringify(corpo), { status: 200, headers: { 'Content-Type': 'application/json' } });
    }) as typeof fetch;
    try {
      render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
      fireEvent.click(screen.getAllByRole('button', { name: 'Impostos' })[0]!);
      expect(await drawer().findByText('77090001')).toBeTruthy();
      expect(drawer().queryByText('produto sem NCM')).toBeNull();
    } finally {
      globalThis.fetch = fetchOriginal;
    }
  });

  it('Geral mostra as medidas e os valores da linha só para leitura, sem a comissão por item', () => {
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
    abrirDetalhe();

    const d = drawer();
    expect((d.getByDisplayValue('2') as HTMLInputElement).readOnly).toBe(true);
    expect((d.getByDisplayValue('3,00') as HTMLInputElement).readOnly).toBe(true);
    expect((d.getByDisplayValue('12') as HTMLInputElement).readOnly).toBe(true);
    expect(d.queryByText('Comissão deste item')).toBeNull();
    expect(d.queryByText('Espessura')).toBeNull();
  });

  it('controle: sem alterar nada, a venda sai sem observação do item e com a produção que já tinha', () => {
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
    fireEvent.click(screen.getByRole('button', { name: 'Finalizar venda' }));

    expect(produtos()[0]).not.toHaveProperty('sell_line_note');
    expect(producao()[0]).toMatchObject({ tipo_impressao: null, local_aplicacao: null, pecas: 2, area: 12 });
  });

  it('tipo de impressão e local escolhidos na aba Produção vão em producao_linhas', async () => {
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
    abrirDetalhe();
    irParaAba(/^Produção/);
    await escolher('Tipo de impressão', 'Offset');
    await escolher('Local de aplicação', 'Fachada');
    fecharDetalhe();
    fireEvent.click(screen.getByRole('button', { name: 'Finalizar venda' }));

    expect(producao()[0]).toMatchObject({ tipo_impressao: 'Offset', local_aplicacao: 'Fachada', pecas: 2, area: 12 });
    // Nada disso mexe em valor: quantidade e preço da linha seguem os do lançamento.
    expect(produtos()[0]).toMatchObject({ quantity: 12, unit_price: 10 });
  }, 20_000);

  it('a observação do item vai como sell_line_note; apagada, a chave sai', () => {
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
    abrirDetalhe();
    irParaAba(/^Observação/);
    fireEvent.change(screen.getByRole('textbox', { name: 'Observação do item' }), { target: { value: '  Sangria de 5cm  ' } });
    fecharDetalhe();
    fireEvent.click(screen.getByRole('button', { name: 'Finalizar venda' }));
    expect(produtos()[0]!.sell_line_note).toBe('Sangria de 5cm');

    // A nota ficou na linha: reaberto o detalhe, ela está lá; apagada, a chave sai do envio.
    vi.mocked(router.post).mockClear();
    abrirDetalhe();
    irParaAba(/^Observação/);
    const obs = screen.getByRole('textbox', { name: 'Observação do item' }) as HTMLTextAreaElement;
    expect(obs.value).toBe('  Sangria de 5cm  ');
    fireEvent.change(obs, { target: { value: '' } });
    fecharDetalhe();
    fireEvent.click(screen.getByRole('button', { name: 'Finalizar venda' }));
    expect(produtos()[0]).not.toHaveProperty('sell_line_note');
  }, 20_000);

  it('UC-V449 · acabamento, equipamento, prioridade, estoque, prazos, observação de produção e arte vão em producao_linhas', async () => {
    const comListas = {
      ...gravacao,
      postos: [{ id: 41, nome: 'Látex HP 3600 · Impressão' }, { id: 42, nome: 'Solda de lona HF · Acabamento' }],
      locaisEstoque: [{ id: 7, nome: 'Matriz' }, { id: 8, nome: 'Filial' }],
    };
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={comListas} />);
    abrirDetalhe();
    irParaAba(/^Produção/);
    await escolher('Acabamento', 'Ilhós a cada 50cm');
    await escolher('Equipamento / setor', 'Solda de lona HF · Acabamento');
    await escolher('Prioridade', 'Urgente');
    await escolher('Requisitar do estoque', 'Filial');
    const d = drawer();
    fireEvent.change(d.getAllByPlaceholderText('dd/mm/aaaa')[0]!, { target: { value: '29/12/2026' } });
    fireEvent.change(d.getAllByPlaceholderText('dd/mm/aaaa')[1]!, { target: { value: '31/02/2026' } });
    expect(d.getByText('Use dd/mm/aaaa; assim não é gravado.')).toBeTruthy();
    fireEvent.change(d.getByRole('textbox', { name: 'Observação de produção' }), { target: { value: ' Sangria de 5cm ' } });
    fireEvent.change(d.getByRole('textbox', { name: 'Caminho do arquivo na rede' }), { target: { value: 'servidor/arte/lona.pdf' } });
    fecharDetalhe();
    fireEvent.click(screen.getByRole('button', { name: 'Finalizar venda' }));

    expect(producao()[0]).toMatchObject({
      pecas: 2, area: 12,
      acabamento: 'Ilhós a cada 50cm', posto_id: 42, prioridade: 'urgente', local_estoque_id: 8,
      prazo_equipe: '2026-12-29', prazo_etapa: null, obs_producao: 'Sangria de 5cm', arquivo_arte: 'servidor/arte/lona.pdf',
      obs_interna: null,
    });
    // Instrução não é valor: quantidade e preço seguem os do lançamento.
    expect(produtos()[0]).toMatchObject({ quantity: 12, unit_price: 10 });
  }, 30_000);

  it('UC-V449 · sem postos da Produção, o "Equipamento / setor" não aparece; os demais campos sim', () => {
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
    abrirDetalhe();
    irParaAba(/^Produção/);
    expect(screen.queryByRole('combobox', { name: 'Equipamento / setor' })).toBeNull();
    expect(screen.getByRole('combobox', { name: 'Prioridade' })).toBeTruthy();
    expect(screen.getByRole('combobox', { name: 'Requisitar do estoque' })).toBeTruthy();
    expect(screen.queryByText(/ainda não são gravados pela nova venda/)).toBeNull();
    // O aviso do topo não pode dizer que a produção "não é gravada" na aba em que ela é.
    expect(screen.getByText(/As instruções de produção e\s+a observação do item são gravadas/)).toBeTruthy();
    expect(screen.queryByText(/Fluxo de produção, preço e/)).toBeNull();
  });

  it('UC-V450 · a observação interna vai em producao_linhas e não vira sell_line_note', () => {
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
    abrirDetalhe();
    irParaAba(/^Observação/);
    fireEvent.change(screen.getByRole('textbox', { name: 'Observação interna' }), { target: { value: 'Conferir perfil ICC' } });
    fecharDetalhe();
    fireEvent.click(screen.getByRole('button', { name: 'Finalizar venda' }));

    expect(producao()[0]).toMatchObject({ obs_interna: 'Conferir perfil ICC', pecas: 2 });
    expect(produtos()[0]).not.toHaveProperty('sell_line_note');
  });

  it('UC-V450 · controle: item sem medida e sem nada preenchido não manda linha de produção; com a observação interna, manda', () => {
    const semMedida = { ...linha, dimensoes: null, medidas: '' };
    const { unmount } = render(<SellsCreateV3 businessId={1} cena={{ ...cena, itens: [semMedida] }} gravacao={gravacao} />);
    fireEvent.click(screen.getByRole('button', { name: 'Finalizar venda' }));
    expect(enviado().producao_linhas ?? [null]).toEqual([null]);
    unmount();

    vi.mocked(router.post).mockClear();
    render(<SellsCreateV3 businessId={1} cena={{ ...cena, itens: [{ ...semMedida, instrucoes: { obsInterna: 'Só interna' } }] }} gravacao={gravacao} />);
    fireEvent.click(screen.getByRole('button', { name: 'Finalizar venda' }));
    expect(producao()[0]).toMatchObject({ obs_interna: 'Só interna', pecas: 1, altura: null });
  });

  it('sem a gravação, o detalhe segue com as 7 abas da cena', () => {
    render(<SellsCreateV3 businessId={1} cena={cena} />);
    abrirDetalhe();

    expect(rotulosDasAbas()).toEqual(['Geral', 'Produção', 'Fluxo de produção', 'Tributação', 'Preço', 'Anexos', 'Observação']);
  });
});
