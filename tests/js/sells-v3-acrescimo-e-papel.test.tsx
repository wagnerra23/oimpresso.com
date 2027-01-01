/**
 * Venda V3 — o acréscimo da venda e o papel que sai sozinho (Sells/CreateV3.casos.md · UC-V476 e UC-V477).
 *
 * @covers-us US-SELL-081
 *
 * Conta à mão: 3 × 20,00 = 60,00; com 10,00 de frete e 12,50 de acréscimo, 82,50. O que o banco grava, o papel e as duas
 * notas estão em tests/Feature/Sells/GraficaVendaComMedidaTest.php.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const { post, put, pdf, recibo } = vi.hoisted(() => ({ post: vi.fn(), put: vi.fn(), pdf: vi.fn(), recibo: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { post, put, get: vi.fn() },
  usePage: () => ({ url: '/sells/create-v3', props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => children,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/Lib/imprimirPdf', () => ({ imprimirPdf: pdf }));
vi.mock('@/Lib/printSaleReceipt', () => ({ printSaleReceipt: recibo }));

import SellsCreateV3 from '@/Pages/Sells/CreateV3';

const cliente = {
  cod: '0001', nome: 'Consumidor final', padrao: true, doc: '—', ie: '—', contrib: 'nao' as const, regime: '—', fone: '—', email: '—',
  emailNfe: '—', contato: 'Consumidor final', endereco: '—', cidade: 'Cidade de teste', uf: 'SC', grupo: '—', prazo: 'À vista', tabela: null,
};
const linha = {
  k: 51, sku: 'SKU-1', nome: 'Produto de teste', un: 'un', medidas: null, qtd: '3', preco: '20,00', desc: '0', descTipo: 'fixo' as const,
  acr: '0', estoque: null, sellLineId: 51, ids: { productId: 7, variationId: 8, enableStock: false, tipoProduto: 'single', precoVenda: 20, termo: 'SKU-1' },
};
const cena = {
  cliente, clientes: [cliente], itens: [linha], catalogo: [], tabelas: [], fsm: [], papeisDoUsuario: [], executantes: [],
  permissoes: { editarPrecoItem: true }, transportadoras: [],
};
const gravacao = {
  locationId: 1, contactId: 1, clienteNome: 'Consumidor final',
  permissoes: { editarPreco: true, editarDesconto: true, descontoMaximo: null, criarCliente: false, registrarPagamento: true },
  prazo: { numero: null, tipo: null },
  config: {
    dataEditavel: false, descontoDaVenda: true, descontoPadrao: 0, impostoDoPedido: true, precoMinimo: false, venderSemEstoque: true,
    comissionado: { tipo: null, obrigatorio: false }, prazoObrigatorio: false, rascunho: true, aPrazo: true, recorrente: true, arredondamento: 0, somaNaLinha: false,
  },
  comissionados: [], tabelas: [{ id: 0, nome: 'Preço padrão' }], tabelaPadraoId: null,
};
const escrever = (rotulo: string, value: string) => fireEvent.change(screen.getByLabelText(rotulo), { target: { value } });
const abrirAcrescimo = () => fireEvent.click(screen.getByRole('button', { name: '+ Acréscimo' }));
const gravar = () => fireEvent.keyDown(document.body, { key: 'Enter', ctrlKey: true });
const enviado = (f: typeof post) => f.mock.calls[0]?.[1] as Record<string, unknown>;

beforeEach(() => {
  globalThis.fetch = vi.fn(() => Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve({}) })) as unknown as typeof fetch;
  localStorage.clear();
  sessionStorage.clear();
  pdf.mockResolvedValue(undefined);
  recibo.mockResolvedValue(undefined);
});
afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

describe('UC-V477 · acréscimo da venda', () => {
  const nova = () => render(<SellsCreateV3 businessId={98} cena={cena as never} gravacao={gravacao as never} />);

  it('entra no total e vai com o nome que a pessoa deu', () => {
    nova();
    escrever('Frete', '10,00');
    abrirAcrescimo();
    escrever('Acréscimo', '12,50');
    escrever('O que é o acréscimo', 'Urgência');
    expect(document.body.textContent).toContain('Urgência+ 12,50');
    gravar();
    expect(enviado(post)).toMatchObject({ final_total: 82.5, shipping_charges: 10, additional_expense_key_1: 'Urgência', additional_expense_value_1: 12.5 });
  });

  it('na linha não há acréscimo para preencher; na demonstração, a coluna segue', () => {
    nova();
    expect(screen.queryByText('Acrésc. %')).toBeNull();
    expect(screen.getByRole('button', { name: 'Colunas (5)' })).toBeTruthy();
    cleanup();
    render(<SellsCreateV3 businessId={98} cena={cena as never} />);
    expect(screen.getByText('Acrésc. %')).toBeTruthy();
  });

  it('controle: sem acréscimo, o envio é o de sempre; negativo não grava', () => {
    nova();
    gravar();
    expect(enviado(post)).toMatchObject({ final_total: 60 });
    expect(enviado(post)).not.toHaveProperty('additional_expense_value_1');
    post.mockClear();
    abrirAcrescimo();
    escrever('Acréscimo', '-5,00');
    gravar();
    expect(post).not.toHaveBeenCalled();
    expect(document.body.textContent).toContain('O acréscimo não pode ser negativo');
  });
});

describe('UC-V477 · acréscimo na venda reaberta', () => {
  const reabrir = (acrescimo: { valor: string; motivo: string } | null, despesas: { nome: string; valor: number }[], total: number) =>
    render(
      <SellsCreateV3
        businessId={98}
        cena={cena as never}
        gravacao={gravacao as never}
        edicao={{
          saleId: 1, numero: 'ORC-1', status: 'quotation', podeConverter: true,
          base: { status: 'quotation', discount_type: 'fixed', discount_amount: '0,0000', shipping_charges: '0,0000', additional_expense_key_1: 'Urgência', additional_expense_value_1: '12,5000', additional_expense_key_2: 'Taxa', additional_expense_value_2: '5,0000' },
          valores: { total, arredondamento: 0, imposto: null, embalagem: null, despesas, pontos: 0, icmsSt: 0 },
          inicio: { descTipo: 'fixo', descVal: '0,00', frete: '0,00', acrescimo, notaVenda: '', notaInterna: '', comissionadoId: null },
        } as never}
      />,
    );
  const salvar = () => fireEvent.click(screen.getByRole('button', { name: /Salvar orçamento/ }));
  const duas = [{ nome: 'Urgência', valor: 12.5 }, { nome: 'Taxa', valor: 5 }];

  it('sem mexer, tudo volta como estava e o valor não soma duas vezes', () => {
    reabrir({ valor: '12,50', motivo: 'Urgência' }, duas, 77.5);
    salvar();
    expect(enviado(put)).toMatchObject({ final_total: 77.5, additional_expense_key_1: 'Urgência', additional_expense_value_1: '12,5000', additional_expense_value_2: '5,0000' });
  });

  it('mudado, só o primeiro valor à parte muda; zerado, ele sai', () => {
    reabrir({ valor: '12,50', motivo: 'Urgência' }, duas, 77.5);
    escrever('Acréscimo', '20,00');
    salvar();
    expect(enviado(put)).toMatchObject({ final_total: 85, additional_expense_key_1: 'Urgência', additional_expense_value_1: 20, additional_expense_value_2: '5,0000' });
    put.mockClear();
    escrever('Acréscimo', '0,00');
    salvar();
    expect(enviado(put)).toMatchObject({ final_total: 65, additional_expense_key_1: '', additional_expense_value_1: 0, additional_expense_value_2: '5,0000' });
  });

  it('valor que veio da OS só aparece: não há campo para mudar', () => {
    reabrir(null, [{ nome: 'Mão de obra da OS', valor: 12.5 }], 72.5);
    expect(screen.queryByRole('button', { name: '+ Acréscimo' })).toBeNull();
    expect(screen.queryByLabelText('Acréscimo')).toBeNull();
    expect(document.body.textContent).toContain('Mão de obra da OS');
  });
});

describe('UC-V476 · o papel sai sozinho, se a pessoa quiser', () => {
  const salva = { id: 34, numero: '0034', total: 82.5, ordemDeEntrega: '/sells/34/ordem-de-entrega.pdf' as string | null, recibo: '/sells/34/print' };
  const voltar = (mais: Partial<typeof salva> = {}) =>
    render(<SellsCreateV3 businessId={98} cena={{ ...cena, itens: [] } as never} gravacao={gravacao as never} vendaSalva={{ ...salva, ...mais }} />);
  const caixa = () => screen.getByRole('checkbox', { name: 'Imprimir sozinho nas próximas' });

  it('nasce desligado; ligado, a venda seguinte imprime uma vez, e voltar no navegador não repete', async () => {
    voltar();
    expect(pdf).not.toHaveBeenCalled();
    fireEvent.click(caixa());
    expect(pdf).not.toHaveBeenCalled(); // vale para a próxima
    cleanup();
    voltar({ id: 35, ordemDeEntrega: '/sells/35/ordem-de-entrega.pdf' });
    await waitFor(() => expect(pdf).toHaveBeenCalledTimes(1));
    expect(pdf).toHaveBeenCalledWith('/sells/35/ordem-de-entrega.pdf');
    cleanup();
    voltar({ id: 35, ordemDeEntrega: '/sells/35/ordem-de-entrega.pdf' });
    expect(pdf).toHaveBeenCalledTimes(1);
    fireEvent.click(caixa());
    cleanup();
    voltar({ id: 36 });
    expect(pdf).toHaveBeenCalledTimes(1);
  });

  it('sem ordem de entrega, imprime o recibo da empresa; pelo botão também', async () => {
    voltar({ ordemDeEntrega: null });
    fireEvent.click(screen.getByRole('button', { name: 'Imprimir' }));
    await waitFor(() => expect(recibo).toHaveBeenCalledWith({ printUrl: '/sells/34/print', invoiceNo: '0034' }));
    expect(pdf).not.toHaveBeenCalled();
  });

  it('se o navegador não deixar, a tela diz e o papel continua à mão', async () => {
    pdf.mockRejectedValue(new Error('x'));
    voltar();
    fireEvent.click(screen.getByRole('button', { name: 'Imprimir' }));
    expect(await screen.findByText(/Não deu para imprimir daqui/)).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Ordem de entrega' })).toBeTruthy();
  });
});
