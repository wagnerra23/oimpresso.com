// UC-VLOJ-801, 803 e 804: o rascunho da venda (hora, venda já gravada) e o pagamento que acompanha o total. Tela inteira.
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

// Sem pagamento, a tela pergunta antes (UC-S24): aqui a resposta é sempre sim.
const salvarAPrazo = () => {
  fireEvent.click(screen.getByRole('button', { name: 'Salvar venda' }));
  const sim = screen.queryByRole('button', { name: 'Gravar a prazo' });
  if (sim) fireEvent.click(sim);
};

beforeEach(() => {
  vi.useFakeTimers({ now: new Date('2026-12-25T15:36:00Z') });
  localStorage.clear(); envio.feitos = [];
  class Observador { observe() {} unobserve() {} disconnect() {} }
  vi.stubGlobal('IntersectionObserver', Observador); vi.stubGlobal('ResizeObserver', Observador);
  Element.prototype.scrollIntoView = vi.fn();
  vi.stubGlobal('fetch', vi.fn(() => Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve([]) })));
});
afterEach(() => { cleanup(); vi.useRealTimers(); vi.unstubAllGlobals(); });

describe('rascunho da venda', () => {
  it('UC-VLOJ-801 · diz há quanto tempo foi salvo, igual em qualquer fuso do computador', () => {
    guardar(12, [peca(1, 'Blusa', 50)]);
    abrir();
    expect(texto()).toContain('salvo automaticamente há 12 minutos');
    expect(texto()).not.toMatch(/às \d\d:\d\d/);
  });

  it('UC-VLOJ-803 · a pergunta aberta não perde o rascunho para a tela vazia', () => {
    guardar(12, [peca(1, 'Blusa', 50)]);
    abrir();
    act(() => { vi.advanceTimersByTime(2000); });
    expect(guardado()?.data.products).toHaveLength(1);
  });

  it('UC-VLOJ-803 · venda gravada não volta como rascunho, nem quando o sistema recarrega a página em vez de responder à tela', () => {
    recuperar([peca(1, 'Blusa', 50)]);
    act(() => { vi.advanceTimersByTime(600); });
    expect(guardado()).not.toBeNull();
    salvarAPrazo();
    expect(envio.feitos).toHaveLength(1);
    act(() => { vi.advanceTimersByTime(2000); });
    expect(guardado()).toBeNull(); // nenhum retorno chegou à tela: a página foi recarregada
  });

  it.each([['recusa', 'onError', { venda: 'Sem estoque' }], ['queda da rede', 'onNetworkError', new Error('rede')], ['erro do servidor', 'onHttpException', {}], ['cancelamento', 'onCancel', undefined],
    ['sessão vencida', 'onSuccess', { component: 'Site/Login' }], ['plano no limite', 'onSuccess', { component: 'Sells/Create' }]])('UC-VLOJ-803 · %s: não gravou, e o rascunho volta', (_n, retorno, valor) => {
    recuperar([peca(1, 'Blusa', 50)]);
    salvarAPrazo();
    expect(guardado()).toBeNull();
    act(() => { envio.feitos[0]!.opcoes[retorno]!(valor); });
    expect(guardado()?.data.products).toHaveLength(1);
  });

  it('UC-VLOJ-803 · resposta normal de venda gravada: o rascunho segue apagado', () => {
    recuperar([peca(1, 'Blusa', 50)]);
    salvarAPrazo();
    act(() => { envio.feitos[0]!.opcoes.onSuccess!({ component: 'Sells/Index' }); vi.advanceTimersByTime(2000); });
    expect(guardado()).toBeNull();
  });
});

it('UC-S18 · o rodapé só fala em saldo devedor quando a venda é de verdade', () => {
  for (const [status, diz, naoDiz] of [['draft', 'Ainda não é venda: nada a receber por enquanto.', 'saldo devedor'], ['quotation', 'Ainda não é venda: nada a receber por enquanto.', 'saldo devedor'], ['final', 'saldo devedor R$ 50,00', 'Ainda não é venda']] as const) {
    localStorage.setItem(CHAVE, JSON.stringify({ savedAt: Date.now(), data: { ...rascunhoVazio, status, products: [peca(1, 'Blusa', 50)] } }));
    abrir();
    fireEvent.click(screen.getByRole('button', { name: 'Recuperar' }));
    expect(texto()).toContain(diz);
    expect(texto()).not.toContain(naoDiz);
    cleanup();
  }
});

describe('UC-VLOJ-804 · pagamento pelo atalho acompanha o total', () => {
  const pagos = () => { act(() => { vi.advanceTimersByTime(600); }); return guardado()!.data.payments.map((p) => p.amount); };
  const tirarPrimeira = () => fireEvent.click(screen.getAllByRole('button', { name: 'Remover Blusa' })[0]!);

  it('"Restante em Dinheiro" de 140,00 vira 90,00 quando a peça de 50,00 sai, e a venda não abre a prazo', () => {
    recuperar([peca(1, 'Blusa', 50), peca(2, 'Vestido', 90)]);
    fireEvent.click(screen.getByRole('button', { name: 'Restante em Dinheiro' }));
    expect(pagos()).toEqual([140]);
    tirarPrimeira();
    expect(pagos()).toEqual([90]);
    expect(texto()).toContain('Total pago confere com a venda');
    expect(texto()).not.toContain('Venda a prazo');
  });

  it('valor digitado à mão não muda', () => {
    recuperar([peca(1, 'Blusa', 50), peca(2, 'Vestido', 90)]);
    fireEvent.click(screen.getByRole('button', { name: 'Restante em Dinheiro' }));
    const campo = screen.getByLabelText('Valor do pagamento 1');
    fireEvent.change(campo, { target: { value: '100,00' } });
    fireEvent.blur(campo);
    tirarPrimeira();
    expect(pagos()).toEqual([100]);
    expect(texto()).toContain('Troco de R$ 10,00');
  });
});

describe('UC-VLOJ-821 · venda com internet numa tela que ficou para trás', () => {
  const ping = (mais: Record<string, unknown>) => vi.stubGlobal('fetch', vi.fn((u: string) => Promise.resolve({ ok: true, status: 200, redirected: false, text: () => Promise.resolve(''),
    json: () => Promise.resolve(u.startsWith('/loja/venda-sem-internet') ? { token: 't', empresa: 98, pessoa: 7, ...mais } : []) })));
  const vender = async (rascunho: Record<string, unknown>, mais: Partial<SellsCreatePageProps>) => {
    guardar(12, [peca(1, 'Blusa', 50)], rascunho);
    abrir(mais);
    fireEvent.click(screen.getByRole('button', { name: 'Recuperar' }));
    salvarAPrazo();
    await act(async () => { await vi.advanceTimersByTimeAsync(100); });
    return envio.feitos.map((f) => f.corpo);
  };
  afterEach(() => { document.head.querySelector('meta[name="oimpresso-copia"]')?.remove(); });

  it('a cópia de ontem aberta e a rede de volta: a tela mostra hoje e a venda pede a hora do servidor', async () => {
    ping({});
    const marca = document.createElement('meta'); marca.name = 'oimpresso-copia'; document.head.append(marca);
    const [corpo] = await vender({ dataAutomatica: true }, { vendaSemInternet: true, defaultDatetime: '24/12/2026 12:24' });
    expect(corpo).toMatchObject({ data_automatica: true });
    expect(corpo!.transaction_date).toMatch(/^25\/12\/2026 /);
    expect(corpo!.envio_uuid).toBeTruthy();
  });

  it('a data que a pessoa escolheu vai como está; sem a regra, o envio é o de sempre', async () => {
    ping({});
    const [escolhida] = await vender({}, { vendaSemInternet: true, defaultDatetime: '26/12/2026 09:05' });
    expect(escolhida).toMatchObject({ data_automatica: false, transaction_date: '25/12/2026 12:24' });
    cleanup(); envio.feitos = [];
    const [semRegra] = await vender({ dataAutomatica: true }, { defaultDatetime: '26/12/2026 09:05' });
    expect(semRegra).not.toHaveProperty('data_automatica');
    expect(semRegra!.transaction_date).toBe('25/12/2026 12:24');
  });

  it('[T0] outra pessoa, ou outra empresa, entrou em outra aba: a venda desta tela não sai no nome dela', async () => {
    ping({ pessoa: 8 });
    expect(await vender({}, { vendaSemInternet: true })).toHaveLength(0);
    cleanup();
    ping({ empresa: 99 });
    expect(await vender({}, { vendaSemInternet: true })).toHaveLength(0);
  });
});
