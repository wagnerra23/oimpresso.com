// Cobre UC-S30, UC-S32 e UC-S33 (resources/js/Pages/Sells/Create.casos.md), na venda comum e no PDV, que são a mesma tela.
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
const feitos = vi.hoisted(() => [] as Record<string, unknown>[]);
const avisos = vi.hoisted(() => [] as string[]);
vi.mock('sonner', async (orig) => {
  const real = await orig<typeof import('sonner')>();
  return { ...real, toast: Object.assign(() => undefined, real.toast, { warning: (m: string) => { avisos.push(m); } }) };
});
vi.mock('@inertiajs/react', async (orig) => {
  const real = await orig<typeof import('@inertiajs/react')>();
  return { ...real, Head: () => null, usePage: () => ({ props: { auth: { user: { id: 7 }, can: [] }, business: { id: 98, name: 'X' } }, url: '/sells/create' }) };
});
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
import { router } from '@inertiajs/react';
import SellsCreate, { type SellsCreatePageProps } from '@/Pages/Sells/Create';
const props = {
  businessLocations: { 1: 'Loja 1' }, blAttributes: {}, defaultLocation: { id: 1, name: 'Loja 1', selling_price_group_id: null }, walkInCustomer: { id: 3, name: 'Consumidor' },
  paymentTypes: { cash: 'Dinheiro', card: 'Cartão' }, invoiceSchemes: {}, defaultInvoiceScheme: null, taxes: {}, priceGroups: {}, defaultPriceGroupId: null, shippingStatuses: {},
  defaultDatetime: '25/12/2026 12:24', commissionAgents: {}, customerGroups: {}, accounts: {}, typesOfService: {}, users: [], permissions: { editDiscount: true, editPrice: true }, subType: null,
} as unknown as SellsCreatePageProps;
const data = { location_id: 1, contact_id: 3, transaction_date: '25/12/2026 12:24', status: 'final', payments: [{ amount: 0, method: 'cash', paid_on: '', account_id: null, note: '' }], discount_type: 'percentage', discount_amount: 0,
  rp_redeemed: 0, rp_redeemed_amount: '0.00', notes: '', shipping: { details: '', address: '', cost: 0, status: '', deliver_to: '' }, additional_expenses: [1, 2, 3, 4].map(() => ({ key: '', value: 0 })), price_group_id: null,
  products: [{ product_id: 1, variation_id: 1, name: 'Blusa', variation: null, sku: 'S1', quantity: 1, unit_price: 200, discount: 0, discount_type: 'fixed' }] };
beforeEach(() => {
  feitos.length = 0; localStorage.clear();
  localStorage.setItem('oimpresso.sells.create.draft.98.7', JSON.stringify({ savedAt: Date.now(), data }));
  class O { observe() {} unobserve() {} disconnect() {} }
  vi.stubGlobal('IntersectionObserver', O); vi.stubGlobal('ResizeObserver', O); Element.prototype.scrollIntoView = vi.fn();
  vi.stubGlobal('fetch', vi.fn(() => Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve([]) })));
  vi.spyOn(router, 'post').mockImplementation(((_u: string, d: Record<string, unknown>) => { feitos.push(d); }) as never);
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); vi.restoreAllMocks(); });

const abrir = async () => {
  render(<QueryClientProvider client={new QueryClient()}><SellsCreate {...props} /></QueryClientProvider>);
  await act(async () => { fireEvent.click(screen.getByRole('button', { name: 'Recuperar' })); });
};
const mudar = (rotulo: string | RegExp, value: string) => act(async () => { fireEvent.change(screen.getByLabelText(rotulo), { target: { value } }); });
// Sem pagamento, a tela pergunta antes (UC-S24): aqui a resposta é sempre sim.
const aPrazo = () => act(async () => { const sim = screen.queryByRole('button', { name: 'Gravar a prazo' }); if (sim) fireEvent.click(sim); });
const atalho = async (init: KeyboardEventInit = {}) => { await act(async () => { fireEvent.keyDown(document.body, { key: 'Enter', ctrlKey: true, ...init }); }); await aPrazo(); };
const enviado = () => feitos[0] as { final_total: number; discount_amount: unknown; transaction_date: string; products: { quantity: number; unit_price: unknown; line_discount_amount?: unknown }[] };

describe('UC-S30 · o Ctrl+Enter grava o que está na tela', () => {
  it('3 × R$ 200,00 depois de mudar a quantidade grava R$ 600,00, igual ao botão', async () => {
    await abrir(); await mudar('Quantidade de Blusa', '3'); await atalho();
    expect(feitos).toHaveLength(1);
    const pelaTecla = enviado();
    expect(pelaTecla.final_total).toBe(600);
    cleanup(); feitos.length = 0; localStorage.clear();
    localStorage.setItem('oimpresso.sells.create.draft.98.7', JSON.stringify({ savedAt: Date.now(), data }));
    await abrir(); await mudar('Quantidade de Blusa', '3');
    await act(async () => { fireEvent.click(screen.getByRole('button', { name: 'Salvar venda' })); });
    await aPrazo();
    const semIdDoEnvio = (v: object) => ({ ...v, envio_uuid: undefined });
    expect(semIdDoEnvio(pelaTecla)).toEqual(semIdDoEnvio(enviado()));
  });
  it('duas mudanças seguidas, e a última vale', async () => {
    await abrir(); await mudar('Quantidade de Blusa', '3'); await mudar('Quantidade de Blusa', '2'); await atalho({ ctrlKey: false, metaKey: true });
    expect(enviado().final_total).toBe(400);
  });
  it('segurar a tecla grava uma vez só', async () => {
    await abrir(); await atalho({ repeat: true });
    expect(feitos).toHaveLength(0);
  });
  it('com o foco numa caixa de marcar ou numa lista, a tecla grava do mesmo jeito', async () => {
    await abrir(); await mudar('Quantidade de Blusa', '3');
    const caixa = document.createElement('button');
    caixa.addEventListener('keydown', (e) => e.preventDefault()); // a caixa de marcar e a lista ficam com o Enter
    document.body.append(caixa);
    await act(async () => { fireEvent.keyDown(caixa, { key: 'Enter', ctrlKey: true }); });
    await aPrazo();
    caixa.remove();
    expect(enviado().final_total).toBe(600);
  });
  it('UC-S32 · no celular cada item é um quadro com o nome de cada campo; o computador segue em tabela', async () => {
    await abrir();
    const celula = (rotulo: string) => screen.getByLabelText(rotulo).closest('td')!.className;
    expect(celula('Quantidade de Blusa')).toContain("max-sm:before:content-['Quantidade']");
    expect(screen.getByLabelText('Quantidade de Blusa').closest('tr')!.className).toContain('max-sm:grid');
    expect(screen.getByLabelText('Quantidade de Blusa').closest('table')!.querySelector('thead')!.className).toContain('max-sm:hidden');
  });
  it('UC-S33 · com um cliente digitado e não escolhido, a tecla avisa e não grava; apagado o texto, grava', async () => {
    await abrir();
    const busca = screen.getByLabelText('Buscar cliente') as HTMLInputElement;
    await act(async () => { fireEvent.change(busca, { target: { value: 'mar' } }); });
    await act(async () => { fireEvent.keyDown(busca, { key: 'Enter', ctrlKey: true }); });
    expect(feitos).toHaveLength(0);
    expect(avisos.at(-1)).toMatch(/Escolha o cliente na lista/);
    await act(async () => { fireEvent.click(screen.getByRole('button', { name: 'Limpar cliente' })); });
    await atalho();
    expect(feitos).toHaveLength(1);
  });
  it('com uma janela aberta, a tecla não grava a venda por baixo', async () => {
    await abrir();
    const janela = document.createElement('div'); janela.setAttribute('role', 'dialog'); document.body.append(janela);
    await atalho();
    expect(feitos).toHaveLength(0);
    janela.remove(); await atalho();
    expect(feitos).toHaveLength(1);
  });
});
