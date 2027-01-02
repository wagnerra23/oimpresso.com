/**
 * Venda V3 em tela de 720 px — o que as fotos mostraram fora da vista de quem vende.
 *
 * @covers-us UC-V475, UC-V479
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
const buscas: string[] = [];
let saldoDaLoja = 3;
beforeEach(() => {
  buscas.length = 0;
  saldoDaLoja = 3;
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    buscas.push(String(url));
    const lista = String(url).startsWith('/products/list')
      ? [{ product_id: 7, variation_id: 8, name: 'Lona 440 g', sub_sku: 'LONA', enable_stock: 1, qty_available: saldoDaLoja, selling_price: 70, variation_group_price: 70, unit: 'm²', type: 'single' }]
      : String(url).startsWith('/contacts/customers')
        ? [{ id: 44, text: 'Padaria de teste', contact_id: 'CLI-44', mobile: '', city: 'Cidade nova', state: 'SC', cpf_cnpj: '111.444.777-35' }, { id: 45, text: 'Walk-In Customer (CO0001)', contact_id: 'CO0001', mobile: '' }]
        : {};
    return { ok: true, json: async () => lista } as Response;
  }));
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
  [put, post, get].forEach((f) => f.mockClear());
});

describe('UC-V475 · os itens e o botão da vez à vista', () => {
  it('trocar o cliente não abre os detalhes por cima dos itens; um clique abre', async () => {
    render(tela());
    fireEvent.click(screen.getByRole('button', { name: /Consultar cadastro/ }));
    fireEvent.change(screen.getByPlaceholderText(/Buscar por nome, CNPJ/), { target: { value: 'Padaria' } });
    fireEvent.click(await screen.findByRole('button', { name: /Escolher Padaria de teste/ }));

    expect((await screen.findByText(/Cliente trocado — Padaria de teste/)).parentElement!.className).toContain('z-40'); // abaixo das janelas (z-50)
    const detalhes = screen.getByRole('button', { name: /Detalhes do destinatário/ });
    expect(detalhes.getAttribute('aria-expanded')).toBe('false');
    expect(detalhes.textContent).toContain('Cidade nova/SC');
    fireEvent.click(detalhes);
    expect(detalhes.getAttribute('aria-expanded')).toBe('true');
  });

  it('bonificação não diz que falta receber', () => {
    render(tela());
    expect(screen.getAllByText('Falta receber').length).toBeGreaterThan(0);
    fireEvent.click(screen.getByRole('checkbox', { name: /Bonificação/ }));
    expect(screen.queryByText('Falta receber')).toBeNull();
  });

  it('UC-V478 venda sem item não diz "A receber" nem "Pagamento exato"; com item, diz uma vez só no computador', () => {
    const vazia = render(<SellsCreateV3 businessId={98} cena={{ ...cena, itens: [] }} gravacao={base} />);
    expect(screen.getByText('Sem itens')).toBeTruthy();
    for (const t of ['A receber', 'Pagamento exato', 'Falta receber']) expect(screen.queryByText(t)).toBeNull();
    vazia.unmount();

    render(tela());
    expect(screen.getByText('A receber')).toBeTruthy();
    // A do botão fica para a coluna única, onde a faixa do recebimento está longe.
    const repetida = screen.getAllByText('Falta receber').filter((n) => !n.closest('.lg\\:hidden'));
    expect(repetida).toHaveLength(1);
    expect(screen.getByText('3 peças de 0,73 × 2,37 m')).toBeTruthy();
  });

  it('lançando um item, o Adicionar fica preso à base da janela', async () => {
    render(tela());
    fireEvent.change(screen.getByLabelText('Buscar produto'), { target: { value: 'LONA' } });
    fireEvent.click((await screen.findAllByText(/Lona 440 g/, { selector: '[role=listbox] *' }))[0]!);
    const adicionar = await screen.findByRole('button', { name: 'Adicionar à venda' });
    expect(adicionar.closest('[data-slot=dialog-footer]')!.className).toMatch(/sticky -bottom-6/);
  });

  it('usuário sem loja liberada lê o que pedir, e não "Preview de design"', () => {
    render(<SellsCreateV3 businessId={98} cena={cena} semLoja />);
    expect(screen.getByRole('alert').textContent).toMatch(/não tem loja liberada/);
    expect(screen.queryByText(/não é a tela de produção/)).toBeNull();
  });
});

describe('UC-V479 · o que a tela promete, ela faz', () => {
  const f2 = (alvo: Element | Window = window) => {
    const ev = new KeyboardEvent('keydown', { key: 'F2', cancelable: true, bubbles: true });
    alvo.dispatchEvent(ev);
    return ev;
  };

  it('F2 abre a consulta de clientes; com janela aberta a tecla é da janela', async () => {
    render(tela());
    let ev!: KeyboardEvent;
    act(() => { ev = f2(); });
    expect(ev.defaultPrevented).toBe(true);
    expect(screen.getByText('Consulta de clientes')).toBeTruthy();
    act(() => { ev = f2(); });
    expect(ev.defaultPrevented).toBe(false);
  });

  it('a consulta diz que está buscando, e só depois que não achou; mostra o documento e o cliente padrão em português', async () => {
    let responder!: (v: unknown) => void;
    const pedidos: string[] = [];
    vi.stubGlobal('fetch', vi.fn((url: string) => {
      pedidos.push(String(url));
      return new Promise((ok) => { responder = (lista) => ok({ ok: true, json: async () => lista } as Response); });
    }));
    render(tela());
    act(() => { f2(); });
    const campo = screen.getByPlaceholderText(/Buscar por nome, CNPJ/);
    fireEvent.change(campo, { target: { value: 'zzz' } });
    expect(screen.getByText('Buscando…')).toBeTruthy();
    expect(screen.queryByText(/Nenhum cliente encontrado/)).toBeNull();
    await waitFor(() => expect(pedidos.some((u) => u.startsWith('/contacts/customers') && u.includes('documento=1'))).toBe(true));
    await act(async () => { responder([]); });
    expect(await screen.findByText(/Nenhum cliente encontrado para “zzz”/)).toBeTruthy();

    fireEvent.change(campo, { target: { value: 'pad' } });
    expect(screen.getByText('Buscando…')).toBeTruthy();
    await waitFor(() => expect(pedidos.filter((u) => u.includes('q=pad'))).toHaveLength(1));
    await act(async () => { responder([{ id: 44, text: 'Padaria de teste (CLI-44)', contact_id: 'CLI-44', cpf_cnpj: '111.444.777-35' }, { id: 45, text: 'Walk-In Customer (CO0001)', contact_id: 'CO0001' }]); });
    // No computador, na coluna; no celular, embaixo do nome.
    const documento = await screen.findAllByText('111.444.777-35');
    expect(documento.map((e) => [e.tagName, /max-sm:hidden|sm:hidden/.exec(e.className)?.[0]])).toEqual([['SMALL', 'sm:hidden'], ['TD', 'max-sm:hidden']]);
    expect(screen.queryByText(/Digite 2 letras/)).toBeNull();
    expect(screen.getByRole('button', { name: 'Escolher Consumidor final' })).toBeTruthy();
    expect(screen.queryByText(/Walk-In/)).toBeNull();
  });

  it('o total do item fica preso ao lado das ações, e a tabela segura o texto invisível', () => {
    render(tela());
    const total = screen.getByRole('columnheader', { name: 'R$ total' });
    expect(total.className).toContain('sm:sticky');
    expect(total.closest('.overflow-x-auto')!.className).toContain('relative');
    expect(screen.getByRole('button', { name: 'Impostos' })).toBeTruthy();
  });

  it('gravou: a faixa vem para a vista e o cursor volta à busca; no toque o teclado não abre', () => {
    const rolar = vi.fn();
    Element.prototype.scrollIntoView = rolar;
    const salva = { id: 9, numero: 'V-0009', total: 100 };
    for (const mouse of [true, false]) {
      vi.stubGlobal('matchMedia', (q: string) => ({ matches: q.includes('pointer: fine') && mouse, addEventListener: () => {}, removeEventListener: () => {}, addListener: () => {}, removeListener: () => {} }));
      const r = render(<SellsCreateV3 businessId={98} cena={{ ...cena, itens: [] }} gravacao={base} vendaSalva={salva as never} />);
      expect(rolar).toHaveBeenCalled();
      expect(document.activeElement === screen.getByLabelText('Buscar produto')).toBe(mouse);
      r.unmount();
    }
  });

  // scrollIntoView devolve promessa em navegador novo; devolvida pelo efeito, o React a chamaria ao tirar a faixa.
  it.each([['nada', undefined], ['uma promessa', Promise.resolve()]])('o primeiro item da venda seguinte tira a faixa e a tela continua, com a rolagem devolvendo %s', async (_nome, volta) => {
    Element.prototype.scrollIntoView = vi.fn(() => volta) as never;
    const salva = { id: 9, numero: 'V-0009', total: 100, ordemDeEntrega: null, recibo: null };
    render(<SellsCreateV3 businessId={98} cena={{ ...cena, itens: [] }} gravacao={base} vendaSalva={salva} />);
    expect(screen.getByText('V-0009')).toBeTruthy();
    fireEvent.change(screen.getByLabelText('Buscar produto'), { target: { value: 'LONA' } });
    fireEvent.click((await screen.findAllByText(/Lona 440 g/, { selector: '[role=listbox] *' }))[0]!);
    await screen.findByRole('button', { name: 'Adicionar à venda' });
    for (const medida of ['Altura', 'Largura']) fireEvent.change(screen.getByLabelText(medida), { target: { value: '1' } });
    fireEvent.click(screen.getByRole('button', { name: 'Adicionar à venda' }));
    await waitFor(() => expect(screen.queryByText('V-0009')).toBeNull());
    expect(screen.getByLabelText('Buscar produto')).toBeTruthy();
    expect(screen.queryByText('Sem itens')).toBeNull();
  });
});
