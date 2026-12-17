/**
 * Venda V3 — o prazo de pagamento começa no do cliente e o vendedor pode trocar só nesta venda.
 *
 * @covers-us UC-V427
 *
 * Como na tela de venda atual (`Create.tsx`, `pay_term_number`/`pay_term_type`): o prazo é a data
 * de vencimento do que ficar a receber. A V3 mostrava o prazo do cadastro e não deixava trocar.
 * Prova por dois caminhos: o domínio (`montarPayloadVenda` com o prazo) e a tela (o que o clique em
 * "Finalizar venda" manda para o `/pos`).
 */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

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
import { textoDoPrazo } from '@/Pages/Sells/_components/v3/config-business-dominio';
import { montarPayloadVenda } from '@/Pages/Sells/_components/v3/gravacao-dominio';

const cliente = {
  cod: '0001', nome: 'Cliente de teste', padrao: true, doc: '—', ie: '—',
  contrib: 'nao' as const, regime: '—', fone: '—', email: '—', emailNfe: '—',
  contato: 'Cliente de teste', endereco: '—', cidade: 'Cidade de teste', uf: 'SC',
  grupo: '—', prazo: '28 dias', tabela: null,
};

const cena = {
  cliente,
  clientes: [cliente],
  itens: [],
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
  prazo: { numero: 28, tipo: 'days' },
  config: {
    dataEditavel: false, descontoDaVenda: true, descontoPadrao: 0, impostoDoPedido: true, precoMinimo: false,
    venderSemEstoque: true, comissionado: { tipo: null, obrigatorio: false }, prazoObrigatorio: false,
    rascunho: true, aPrazo: true, recorrente: true, arredondamento: 0, somaNaLinha: false,
  },
  comissionados: [],
  tabelas: [{ id: 0, nome: 'Preço padrão' }],
  tabelaPadraoId: null,
};

const abrirObservacoes = () => fireEvent.click(screen.getByRole('button', { name: /Observações e produção/ }));
const campoPrazo = () => screen.getByRole('textbox', { name: 'Prazo de pagamento' }) as HTMLInputElement;

describe('UC-V427 · prazo de pagamento editável na venda', () => {
  beforeEach(() => vi.mocked(router.post).mockClear());

  it('domínio: o prazo da venda vai no payload como pay_term_number/type', () => {
    const venda = {
      locationId: 1, contactId: 2, transactionDate: '17/12/2026 10:00',
      itens: [{ productId: 5, variationId: 6, nome: 'X', sku: 'X', qtd: '1', preco: '10,00', desc: '0', acr: '0', enableStock: false, tipoProduto: 'single' }],
      descTipo: 'percentual' as const, descVal: '0', acr: '0', frete: '0', pagamentos: [],
    };
    const r = montarPayloadVenda({ ...venda, prazo: { numero: 14, tipo: 'days' } });
    expect(r.ok && r.payload.pay_term_number).toBe(14);
    expect(r.ok && r.payload.pay_term_type).toBe('days');
    const meses = montarPayloadVenda({ ...venda, prazo: { numero: 2, tipo: 'months' } });
    expect(meses.ok && meses.payload.pay_term_type).toBe('months');
  });

  it('texto do prazo: número com dias ou meses; sem número é à vista', () => {
    expect(textoDoPrazo({ numero: 28, tipo: 'days' })).toBe('28 dias');
    expect(textoDoPrazo({ numero: 1, tipo: 'months' })).toBe('1 mês');
    expect(textoDoPrazo({ numero: null, tipo: 'days' })).toBe('À vista');
  });

  it('gravando, o campo começa no prazo do cliente', () => {
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
    abrirObservacoes();
    expect(campoPrazo().value).toBe('28');
  });

  it('o vendedor troca o prazo e a troca vale só para esta venda; o campo aceita só dígitos', () => {
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
    abrirObservacoes();
    fireEvent.change(campoPrazo(), { target: { value: '14a' } });
    expect(campoPrazo().value).toBe('14');
    fireEvent.change(campoPrazo(), { target: { value: '' } });
    expect(campoPrazo().value).toBe('');
  });

  /* Uma linha já com os ids do cadastro: é o que a gravação manda em products[]. */
  const comItem = {
    ...cena,
    itens: [{
      k: 1, sku: 'SKU-1', nome: 'Produto de teste', un: 'un', medidas: null, qtd: '1', preco: '10,00', desc: '0', acr: '0', estoque: 5,
      ids: { productId: 5, variationId: 6, enableStock: false, tipoProduto: 'single', precoVenda: 10, termo: 'Produto de teste' },
    }],
  };
  const enviado = () => {
    const chamada = vi.mocked(router.post).mock.calls.find((c) => c[0] === '/pos');
    expect(chamada, 'Finalizar venda não chamou o /pos').toBeTruthy();
    return chamada![1] as unknown as Record<string, unknown>;
  };

  it('tela: sem trocar, "Finalizar venda" manda o prazo do cliente (controle)', () => {
    render(<SellsCreateV3 businessId={1} cena={comItem} gravacao={gravacao} />);
    fireEvent.click(screen.getByRole('button', { name: 'Finalizar venda' }));
    expect(enviado().pay_term_number).toBe(28);
    expect(enviado().pay_term_type).toBe('days');
  });

  it('tela: trocado para 2 meses, "Finalizar venda" manda 2 meses', async () => {
    render(<SellsCreateV3 businessId={1} cena={comItem} gravacao={gravacao} />);
    abrirObservacoes();
    fireEvent.change(campoPrazo(), { target: { value: '2' } });
    fireEvent.click(screen.getByRole('combobox', { name: 'Prazo em dias ou meses' }));
    fireEvent.click(await screen.findByRole('option', { name: 'meses' }));
    fireEvent.click(screen.getByRole('button', { name: 'Finalizar venda' }));
    expect(enviado().pay_term_number).toBe(2);
    expect(enviado().pay_term_type).toBe('months');
  });

  it('sem gravar, o prazo segue só como texto do cadastro', () => {
    render(<SellsCreateV3 businessId={1} cena={cena} />);
    abrirObservacoes();
    expect(screen.queryByRole('textbox', { name: 'Prazo de pagamento' })).toBeNull();
  });
});
