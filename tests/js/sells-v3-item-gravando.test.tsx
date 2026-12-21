/**
 * Venda V3 gravando — o detalhe do item mostra as abas cujo dado a venda grava.
 *
 * @covers-us UC-V433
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

  it('as abas são Geral, Produção e Observação; "Impostos" abre em Geral, sem tributação fixa', () => {
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
    fireEvent.click(screen.getAllByRole('button', { name: 'Impostos' })[0]!);

    expect(rotulosDasAbas()).toEqual(['Geral', 'Produção', 'Observação']);
    expect(within(abas()).getByRole('tab', { name: /^Geral/ }).getAttribute('aria-selected')).toBe('true');
    expect(screen.getByText('Na nova venda, o detalhe mostra só o que é gravado')).toBeTruthy();
    expect(screen.queryByDisplayValue('39199090')).toBeNull();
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

  it('sem a gravação, o detalhe segue com as 7 abas da cena', () => {
    render(<SellsCreateV3 businessId={1} cena={cena} />);
    abrirDetalhe();

    expect(rotulosDasAbas()).toEqual(['Geral', 'Produção', 'Fluxo de produção', 'Tributação', 'Preço', 'Anexos', 'Observação']);
  });
});
