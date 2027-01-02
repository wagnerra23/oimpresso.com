// UC-S24, UC-S25 e UC-S26: a peça repetida soma na linha certa, a quantidade fracionada aparece inteira e a venda só vai a prazo
// com um sim. Tela inteira, empresa fictícia 98.
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { useState, type ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

type Opcoes = Record<string, (x?: unknown) => unknown>;
const envio = vi.hoisted(() => ({ feitos: [] as { corpo: Record<string, unknown>; opcoes: Record<string, (x?: unknown) => unknown> }[] }));
vi.mock('@inertiajs/react', () => ({
  Head: () => null, router: { visit: vi.fn(), get: vi.fn(), post: vi.fn(), reload: vi.fn(), on: () => () => {} }, Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
  usePage: () => ({ props: { auth: { user: { id: 7 }, can: [] }, business: { id: 98, name: 'Loja Fictícia' } }, url: '/pos/create' }),
  useForm: (inicial: Record<string, unknown>) => {
    const [data, por] = useState(inicial);
    const [troca] = useState<{ f: (d: Record<string, unknown>) => Record<string, unknown> }>({ f: (d) => d });
    return {
      data, errors: {}, processing: false, clearErrors: vi.fn(), transform: (f: typeof troca.f) => { troca.f = f; },
      setData: (k: string | Record<string, unknown>, v?: unknown) => por((d) => (typeof k === 'string' ? { ...d, [k]: v } : k)),
      post: (_u: string, opcoes: Opcoes) => { envio.feitos.push({ corpo: troca.f(data), opcoes }); },
    };
  },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

vi.mock('@/Pages/Sells/_components/ProductSearchAutocomplete', () => ({
  default: ({ onSelect }: { onSelect: (p: unknown) => void }) => <>{[['P', 11], ['G', 12]].map(([tam, v]) => (
    <button key={v} type="button" onClick={() => onSelect({ id: 1, product_id: 1, variation_id: v, name: 'Blusa', variation: tam, sku: `B-${tam}`, sub_sku: `B-${tam}`, type: 'variable', selling_price: 50, qty_available: 9, enable_stock: 1 })}>bipar {tam}</button>
  ))}</>,
}));

import SellsCreate, { type SellsCreatePageProps } from '@/Pages/Sells/Create';

const CHAVE = 'oimpresso.sells.create.draft.98.7';
const peca = (id: number, nome: string, preco: number) => ({ product_id: id, variation_id: id, name: nome, variation: null, sku: `S${id}`, quantity: 1, unit_price: preco, discount: 0, discount_type: 'fixed' });
const props = {
  businessLocations: { 1: 'Loja 1' }, blAttributes: {}, defaultLocation: { id: 1, name: 'Loja 1', selling_price_group_id: null }, walkInCustomer: { id: 3, name: 'Consumidor' },
  paymentTypes: { cash: 'Dinheiro', card: 'Cartão' }, invoiceSchemes: {}, defaultInvoiceScheme: null, taxes: {}, priceGroups: {}, defaultPriceGroupId: null, shippingStatuses: {},
  defaultDatetime: '25/12/2026 12:24', commissionAgents: {}, customerGroups: {}, accounts: {}, typesOfService: {}, users: [], permissions: { editDiscount: true, editPrice: true }, subType: null,
} as unknown as SellsCreatePageProps;
const guardado = () => JSON.parse(localStorage.getItem(CHAVE) ?? 'null') as { data: { products: unknown[]; payments: { amount: number }[] } } | null;
const guardar = (minutos: number, products: unknown[], mais: Record<string, unknown> = {}) => {
  const base = { ...rascunhoVazio, products };
  localStorage.setItem(CHAVE, JSON.stringify({ savedAt: Date.now() - minutos * 60_000, data: base, ...mais }));
};
const rascunhoVazio = {
  location_id: 1, contact_id: 3, transaction_date: '25/12/2026 12:24', status: 'final', payments: [{ amount: 0, method: 'cash', paid_on: '', account_id: null, note: '' }], discount_type: 'percentage', discount_amount: 0,
  rp_redeemed: 0, rp_redeemed_amount: '0.00', notes: '', shipping: { details: '', address: '', cost: 0, status: '', deliver_to: '' }, additional_expenses: [1, 2, 3, 4].map(() => ({ key: '', value: 0 })), price_group_id: null, reparo: undefined,
};
const abrir = (mais: Partial<SellsCreatePageProps> = {}) => render(<QueryClientProvider client={new QueryClient()}><SellsCreate {...props} {...mais} /></QueryClientProvider>);
const texto = () => (document.body.textContent ?? '').replace(/\s/g, ' ');
const recuperar = (products: unknown[]) => { guardar(12, products); abrir(); fireEvent.click(screen.getByRole('button', { name: 'Recuperar' })); };

beforeEach(() => {
  vi.useFakeTimers({ now: new Date('2026-12-25T15:36:00Z') });
  localStorage.clear(); envio.feitos = [];
  class Observador { observe() {} unobserve() {} disconnect() {} }
  vi.stubGlobal('IntersectionObserver', Observador); vi.stubGlobal('ResizeObserver', Observador);
  Element.prototype.scrollIntoView = vi.fn();
  vi.stubGlobal('fetch', vi.fn(() => Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve([]) })));
});
afterEach(() => { cleanup(); vi.useRealTimers(); vi.unstubAllGlobals(); });


const noEnvio = () => (envio.feitos.at(-1)!.corpo.products as { variation_id: number; quantity: number }[]).map((p) => [p.variation_id, p.quantity]);
const salvar = () => fireEvent.click(screen.getByRole('button', { name: 'Salvar venda' }));
const pergunta = () => screen.queryByRole('alertdialog', { name: 'Gravar a prazo?' });
const quantidades = () => screen.getAllByLabelText(/^Quantidade de/).map((c) => (c as HTMLInputElement).value);

describe('UC-S25 · a peça repetida soma na linha da mesma variação', () => {
  it('UC-S25 · bipar P, G, G, G dá duas linhas: 1 P e 3 G', () => {
    abrir();
    for (const t of ['P', 'G', 'G', 'G']) fireEvent.click(screen.getByRole('button', { name: `bipar ${t}` }));
    expect(quantidades()).toEqual(['1', '3']);
    fireEvent.click(screen.getByRole('button', { name: 'Restante em Dinheiro' }));
    salvar();
    expect(noEnvio()).toEqual([[11, 1], [12, 3]]);
    expect(envio.feitos[0]!.corpo.final_total).toBe(200); // 1 × 50 + 3 × 50
  });

  it('UC-S25 · rascunho antigo com a mesma variação em duas linhas: só uma recebe a peça', () => {
    const g = { ...peca(1, 'Blusa', 50), variation_id: 12 };
    recuperar([{ ...g, quantity: 2 }, { ...g, quantity: 5 }]);
    fireEvent.click(screen.getByRole('button', { name: 'bipar G' }));
    expect(quantidades()).toEqual(['3', '5']);
  });
});

it('UC-S26 · a quantidade fracionada aparece como vai ser gravada; a inteira segue sem vírgula', () => {
  recuperar([{ ...peca(1, 'Tecido', 20), quantity: 1.5 }, { ...peca(2, 'Lona', 10), quantity: 2 }]);
  expect(quantidades()).toEqual(['1,5', '2']);
  const campo = screen.getByLabelText('Quantidade de Lona');
  fireEvent.focus(campo); fireEvent.change(campo, { target: { value: '0,125' } }); fireEvent.blur(campo);
  expect(quantidades()).toEqual(['1,5', '0,125']);
  fireEvent.click(screen.getByRole('button', { name: 'Restante em Dinheiro' }));
  salvar();
  expect(noEnvio()).toEqual([[1, 1.5], [2, 0.125]]);
  expect(envio.feitos[0]!.corpo.final_total).toBe(31.25); // 1,5 × 20 + 0,125 × 10
});

describe('UC-S24 · a venda só vai a prazo depois de um sim', () => {
  it('UC-S24 · sem pagamento, salvar pergunta; voltar não grava e confirmar grava uma vez', () => {
    recuperar([peca(1, 'Blusa', 50)]);
    salvar();
    expect(envio.feitos).toHaveLength(0);
    expect(pergunta()?.textContent).toMatch(/Faltam \D+50,00 para fechar/);
    expect(pergunta()?.textContent).toContain('Nenhum cliente foi escolhido');
    expect(document.activeElement?.textContent).toBe('Voltar e receber'); // Enter por reflexo não vira fiado
    fireEvent.click(screen.getByRole('button', { name: 'Voltar e receber' }));
    expect(pergunta()).toBeNull();
    expect(envio.feitos).toHaveLength(0);
    salvar();
    fireEvent.click(screen.getByRole('button', { name: 'Gravar a prazo' }));
    expect(envio.feitos).toHaveLength(1);
  });

  it('UC-S24 · o servidor recusou: salvar de novo não repete a pergunta, a não ser que o que falta mude', () => {
    recuperar([peca(1, 'Blusa', 50)]);
    salvar();
    fireEvent.click(screen.getByRole('button', { name: 'Gravar a prazo' }));
    act(() => { envio.feitos[0]!.opcoes.onError!({ venda: 'Sem estoque' }); });
    salvar();
    expect(envio.feitos).toHaveLength(2);
    fireEvent.click(screen.getByRole('button', { name: 'bipar P' }));
    salvar();
    expect(pergunta()?.textContent).toMatch(/Faltam \D+100,00 para fechar/);
    expect(envio.feitos).toHaveLength(2);
  });

  it('UC-S24 · venda paga, rascunho, orçamento e bonificação não perguntam', () => {
    recuperar([peca(1, 'Blusa', 50)]);
    fireEvent.click(screen.getByRole('button', { name: 'Restante em Dinheiro' }));
    salvar();
    expect(envio.feitos).toHaveLength(1);
    for (const mais of [{ status: 'draft' }, { status: 'quotation' }, { bonificacao: true }]) {
      cleanup(); envio.feitos = [];
      localStorage.setItem(CHAVE, JSON.stringify({ savedAt: Date.now(), data: { ...rascunhoVazio, ...mais, products: [peca(1, 'Blusa', 50)] } }));
      abrir();
      fireEvent.click(screen.getByRole('button', { name: 'Recuperar' }));
      salvar();
      expect([JSON.stringify(mais), pergunta(), envio.feitos.length]).toEqual([JSON.stringify(mais), null, 1]);
    }
  });

  it('UC-S24 · data de outro ano e valor a receber: uma pergunta depois da outra, e grava uma vez', () => {
    localStorage.setItem(CHAVE, JSON.stringify({ savedAt: Date.now(), data: { ...rascunhoVazio, transaction_date: '25/12/2023 12:24', products: [peca(1, 'Blusa', 50)] } }));
    abrir();
    fireEvent.click(screen.getByRole('button', { name: 'Recuperar' }));
    salvar();
    expect(pergunta()).toBeNull();
    const daData = screen.getByRole('alertdialog');
    fireEvent.click(daData.querySelectorAll('button')[1]!);
    expect(envio.feitos).toHaveLength(0);
    fireEvent.click(screen.getByRole('button', { name: 'Gravar a prazo' }));
    expect(envio.feitos).toHaveLength(1);
  });

  it('UC-S24 · Ctrl+Enter salva o que está na tela agora, e não o de quando a primeira peça entrou', () => {
    recuperar([peca(1, 'Blusa', 50)]);
    fireEvent.click(screen.getByRole('button', { name: 'bipar G' }));
    fireEvent.click(screen.getByRole('button', { name: 'Restante em Dinheiro' }));
    fireEvent.keyDown(window, { key: 'Enter', ctrlKey: true });
    expect(pergunta()).toBeNull();
    expect(noEnvio()).toEqual([[1, 1], [12, 1]]);
    expect((envio.feitos[0]!.corpo.payment as { amount: number }[]).map((p) => p.amount)).toEqual([100]);
  });
});
