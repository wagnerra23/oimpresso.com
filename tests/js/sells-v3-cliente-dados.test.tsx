/**
 * Venda V3 — o detalhe do destinatário mostra os dados fiscais do cadastro.
 *
 * @covers-us UC-V428
 *
 * A busca de clientes não traz CPF/CNPJ, IE, inscrição municipal, ICMS, e-mails nem ISS retido, e
 * a tela mostrava travessão mesmo com o cadastro preenchido. Gravando, a V3 lê esses campos de uma
 * rota só de leitura (`/sells/create-v3/clientes/{id}/dados`). Os documentos abaixo são fictícios.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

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

import SellsCreateV3 from '@/Pages/Sells/CreateV3';
import { marcadorIss } from '@/Pages/Sells/_components/v3/cliente-consulta-dominio';

const cliente = {
  cod: '0001', nome: 'Cliente de teste', padrao: true, doc: '—', ie: '—',
  contrib: 'nao' as const, regime: '—', fone: '—', email: '—', emailNfe: '—',
  contato: 'Cliente de teste', endereco: '—', cidade: 'Cidade de teste', uf: 'SC',
  grupo: '—', prazo: 'À vista', tabela: null,
};
const cena = {
  cliente, clientes: [cliente], itens: [], catalogo: [], tabelas: ['Balcão — preço padrão'],
  fsm: [{ key: 'rascunho', label: 'Rascunho', acao: 'Salvar como orçamento', role: 'sell.create', efeitos: [] }],
  papeisDoUsuario: ['sell.create'], executantes: [], permissoes: { editarPrecoItem: true }, transportadoras: [],
};
const gravacao = {
  locationId: 1, contactId: 7, clienteNome: 'Cliente de teste',
  permissoes: { editarPreco: true, editarDesconto: true, descontoMaximo: null, criarCliente: false, registrarPagamento: true },
  prazo: { numero: null, tipo: null },
  config: {
    dataEditavel: false, descontoDaVenda: true, descontoPadrao: 0, impostoDoPedido: true, precoMinimo: false,
    venderSemEstoque: true, comissionado: { tipo: null, obrigatorio: false }, prazoObrigatorio: false,
    rascunho: true, aPrazo: true, recorrente: true, arredondamento: 0, somaNaLinha: false,
  },
  comissionados: [], tabelas: [{ id: 0, nome: 'Preço padrão' }], tabelaPadraoId: null,
};

const dados = {
  doc: '11.111.111/0001-11', ie: '000.000.000', im: '12345', contrib: 'sim',
  email: 'compras@exemplo.test', emailNfe: 'nfe@exemplo.test', issRetido: true,
};

afterEach(() => vi.unstubAllGlobals());

describe('UC-V428 · dados fiscais do cliente no detalhe do destinatário', () => {
  it('marcador do ISS: retido, não retido ou sem informação', () => {
    expect(marcadorIss(true)).toBe('ISS retido');
    expect(marcadorIss(false)).toBe('ISS não retido');
    expect(marcadorIss(null)).toBe('—');
  });

  it('gravando, lê os dados do cliente da venda e mostra no detalhe, com o link do cadastro', async () => {
    const fetchFalso = vi.fn().mockResolvedValue({ ok: true, json: async () => dados });
    vi.stubGlobal('fetch', fetchFalso);
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);

    await waitFor(() => expect(fetchFalso).toHaveBeenCalled());
    expect(String(fetchFalso.mock.calls[0][0])).toBe('/sells/create-v3/clientes/7/dados');

    fireEvent.click(screen.getByRole('button', { name: /Detalhes do destinatário/ }));
    expect(await screen.findByText('11.111.111/0001-11')).toBeTruthy();
    expect(screen.getByText('12345')).toBeTruthy();
    expect(screen.getByText('Contribuinte')).toBeTruthy();
    expect(screen.getByText('nfe@exemplo.test')).toBeTruthy();
    expect(screen.getByText('ISS retido')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Abrir cadastro completo' }).getAttribute('href')).toBe('/contacts/7');
  });

  it('se a leitura falha, o detalhe fica com travessão, sem inventar', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, json: async () => ({}) }));
    render(<SellsCreateV3 businessId={1} cena={cena} gravacao={gravacao} />);
    fireEvent.click(screen.getByRole('button', { name: /Detalhes do destinatário/ }));
    expect(screen.queryByText('11.111.111/0001-11')).toBeNull();
    expect(screen.getByText('Marcadores fiscais')).toBeTruthy();
  });

  it('sem gravar, não busca nada (controle)', () => {
    const fetchFalso = vi.fn();
    vi.stubGlobal('fetch', fetchFalso);
    render(<SellsCreateV3 businessId={1} cena={cena} />);
    expect(fetchFalso).not.toHaveBeenCalled();
    expect(screen.queryByRole('link', { name: 'Abrir cadastro completo' })).toBeNull();
  });
});
