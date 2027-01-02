// Vendas — "hoje" é o dia de Brasília, também depois das 21h.
//
// Cobre UC-SIDX-18 (resources/js/Pages/Sells/Index.casos.md). `new Date().toISOString()` dá o dia
// em UTC: das 21h à meia-noite de Brasília já é o dia seguinte. O pagamento nascia com a data de
// amanhã, o "Faturado hoje" zerava e a cobrança contava um dia a mais.
//
// O relógio fica em 20/12/2026 22h de Brasília = 21/12/2026 01h UTC, e o fuso do processo é fixado:
// sem isso o teste passaria no código errado num runner em UTC.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/sells-hoje-no-fuso-do-brasil.test.tsx

import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { auth: { user: { id: 1, business_id: 98 } } }, url: '/sells' }),
  router: { get: vi.fn(), visit: vi.fn(), post: vi.fn(), reload: vi.fn(), on: () => () => {} },
  Link: ({ href, children, ...resto }: { href: string; children: ReactNode }) => <a href={href} {...resto}>{children}</a>,
  Head: () => null,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import SellsIndex from '@/Pages/Sells/Index';
import CobrancaChip, { type CobrancaState } from '@/Pages/Sells/_components/CobrancaChip';
import CobrancaDrawer from '@/Pages/Sells/_components/CobrancaDrawer';
import QuickPaymentDialog from '@/Pages/Sells/_components/QuickPaymentDialog';
import QuickPaymentPopover from '@/Pages/Sells/_components/QuickPaymentPopover';
import SaleSheet from '@/Pages/Sells/_components/SaleSheet';
import VdNfseEmitModal from '@/Pages/Sells/_components/VdNfseEmitModal';

// A lista e a gaveta inteiras demoram a montar em máquina carregada.
vi.setConfig({ testTimeout: 20_000 });

const HOJE = '2026-12-20';
const AMANHA = '2026-12-21';
const fusoAntes = process.env.TZ;

beforeAll(() => {
  process.env.TZ = 'America/Sao_Paulo';
});
afterAll(() => {
  if (fusoAntes === undefined) delete process.env.TZ;
  else process.env.TZ = fusoAntes;
});
beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(new Date('2026-12-20T22:00:00-03:00'));
  vi.spyOn(console, 'error').mockImplementation(() => {});
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

const resposta = (corpo: unknown) => ({ ok: true, status: 200, json: async () => corpo });
const campoData = () => document.querySelector('input[type="date"]') as HTMLInputElement;

/** Corpo do POST que a tela mandou para `trecho`. */
function enviado(trecho: string): Record<string, unknown> {
  const chamadas = (fetch as unknown as ReturnType<typeof vi.fn>).mock.calls as [string, RequestInit][];
  const c = chamadas.find(([url, init]) => String(url).includes(trecho) && init?.method === 'POST');
  return JSON.parse(String(c?.[1].body ?? '{}'));
}

const venda = { id: 42, invoice_no: 'V-42', customer_name: 'Cliente Fictício', final_total: 100 };
const vencida = (vencimento: string): CobrancaState => ({
  kind: 'overdue',
  cob: { id: 7, valor: 100, tipo: 'boleto', gateway: 'inter', vencimento, paga_em: null, emitida_em: null, erro_msg: null },
});

describe('UC-SIDX-18 · às 22h de Brasília, "hoje" ainda é hoje', () => {
  it('UC-SIDX-18 controle: neste relógio o dia em UTC já virou e o local não', () => {
    expect(new Date().toISOString().slice(0, 10)).toBe(AMANHA);
    expect(new Date().getDate()).toBe(20);
  });

  it('UC-SIDX-18 pagamento rápido da linha sugere e grava a data de hoje', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => resposta({ success: true })));
    render(<QuickPaymentPopover saleId={42} invoiceNo="V-42" dueAmount={100} onSuccess={() => {}} trigger={<button>Pagar</button>} />);
    fireEvent.click(screen.getByRole('button', { name: 'Pagar' }));
    await waitFor(() => expect(campoData()).toBeTruthy());
    expect(campoData().value).toBe(HOJE);
    fireEvent.submit(campoData().closest('form')!);
    await waitFor(() => expect(enviado('/quick-payment').paid_on).toBe(HOJE));
  });

  it('UC-SIDX-18 o diálogo de pagamento sugere a data de hoje', () => {
    render(<QuickPaymentDialog saleId={42} invoiceNo="V-42" dueAmount={100} open onClose={() => {}} onSuccess={() => {}} />);
    expect(campoData().value).toBe(HOJE);
  });

  it('UC-SIDX-18 o pagamento pela gaveta da venda sugere a data de hoje', async () => {
    const dados = {
      id: 42, invoice_no: 'V-42', transaction_date: '2026-12-20T21:30:00', final_total: 100, total_paid: 0,
      tax_amount: 0, discount_amount: 0, discount_type: 'fixed', shipping_charges: 0, payment_status: 'due',
      shipping_status: null, status: 'final', additional_notes: null,
      customer: { name: 'Cliente Fictício', secondary: null, mobile: null, email: null },
      location: { name: 'Loja 1' }, lines: [], payments: [],
      urls: { edit: '/sells/42/edit', print: '/sells/42/print', sell_return_add: null, editar_v3: null },
      duplicated_from: null, duplicated_into: [], cobranca: null, fiscal_liberado: true,
    };
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      if (String(url).includes('/sheet-data')) return resposta(dados);
      if (String(url).includes('fsm-actions')) return resposta({ transaction_id: 42, in_pipeline: false, current_stage: null, stages: [], actions: [] });
      if (String(url).includes('timeline-unified')) return resposta({ transaction_id: 42, count: 0, events: [] });
      return resposta({});
    }));
    render(<SaleSheet saleId={42} open onOpenChange={() => {}} />);
    const abas = await screen.findByRole('tablist', { name: 'Abas da venda' });
    fireEvent.click(within(abas).getByRole('tab', { name: /Pagamento/ }));
    fireEvent.click(within(screen.getByRole('tabpanel')).getByRole('button', { name: /Adicionar/ }));
    expect(campoData().value).toBe(HOJE);
  });

  it('UC-SIDX-18 a cobrança vencida ontem está vencida há 1 dia, na linha e na gaveta', () => {
    const { unmount } = render(<CobrancaChip venda={venda} state={vencida('2026-12-19')} />);
    expect(document.body.textContent).toContain('vencida · 1d');
    unmount();
    render(<CobrancaDrawer venda={venda} state={vencida('2026-12-19')} onClose={() => {}} />);
    expect(document.body.textContent).toContain('Vencida há 1d');
  });

  it('UC-SIDX-18 a cobrança nova sugere vencimento daqui a 7 dias, contados de hoje', () => {
    render(<CobrancaDrawer venda={venda} state={{ kind: 'none' }} onClose={() => {}} />);
    expect(campoData().value).toBe('2026-12-27');
  });

  it('UC-SIDX-18 no último dia do mês, a prévia da NFS-e sai na competência do mês corrente', () => {
    vi.setSystemTime(new Date('2026-12-31T22:00:00-03:00'));
    const servico = { id: 1, servico: 'Instalação', qtd: 1, unit: 100, subtotal: 100 };
    render(<VdNfseEmitModal open venda={{ ...venda, itemsList: [servico], total: 100 }} onClose={() => {}} />);
    fireEvent.click(document.querySelector('.vd-emit-btn') as HTMLElement);
    expect(document.querySelector('.vd-emit-xml')?.textContent).toContain('<CompetenciaServico>2026-12<');
  });

  it('UC-VSHOW-44 sem a alíquota da empresa, a janela da NFS-e não inventa 5% nem o código 1.01', () => {
    const servico = { id: 1, servico: 'Instalação', qtd: 1, unit: 100, subtotal: 100 };
    render(<VdNfseEmitModal open venda={{ ...venda, itemsList: [servico], total: 100 }} onClose={() => {}} />);
    expect(screen.getAllByText('Da configuração')).toHaveLength(2);
    expect(document.body.textContent).not.toContain('5.00%');
    fireEvent.click(document.querySelector('.vd-emit-btn') as HTMLElement);
    const xml = document.querySelector('.vd-emit-xml')?.textContent ?? '';
    expect(xml).toContain('<ValorServicos>100.00<');
    expect(xml).not.toMatch(/Aliquota|ValorIss|1\.01/);
  });

  it('UC-SIDX-44 com a lista filtrada, os cartões do dia seguem o servidor: o número e a comparação falam do mesmo total', async () => {
    vi.stubGlobal('fetch', vi.fn(async (url: string) =>
      resposta(String(url).includes('/sells-list-json') ? { data: [], total: 0, current_page: 1, last_page: 1, per_page: 50 } : {})));
    const coworkAggregates = { sparkline: [], deltaRevenueVsYesterday: 86, deltaTicketVsLastWeek: null, topSeller: null, pixHojeTotal: 0, faturadoHojeTotal: 352.95,
      hoje: { vendas: 3, pagas: 2, pagasTotal: 300, porOrigem: { balcao: 352.95, oficina: 0, online: 0 } } };
    render(<SellsIndex {...({ sellKpis: {}, permissions: { create: false, view: true }, coworkAggregates } as unknown as Parameters<typeof SellsIndex>[0])} />);
    fireEvent.click(await screen.findByRole('button', { name: /^Pendente/ }));
    const cartoes = [...document.querySelectorAll('.vd-kpis .os-kpi')].map((c) => (c.textContent ?? '').replace(/\s+/g, ' '));
    expect(cartoes[0]).toContain('352,95');
    expect(cartoes[0]).toContain('+86% vs ontem · 3 vendas');
    expect(cartoes[1]).toContain('117,65');
    expect(cartoes[3]).toContain('300,00');
    expect(cartoes[3]).toContain('2 pagos hoje');
  });

  it('UC-SIDX-51 a aba Pendente pede tudo o que não está pago, e a barra usa o que falta', async () => {
    const linha = (id: number, total: number, pago: number, dias: number) => ({ id, invoice_no: `V${id}`, transaction_date: '2026-12-01 10:00:00', final_total: total, total_paid: pago, payment_status: 'partial', status: 'final', days_to_due: dias, sla_kind: 'overdue' });
    const pedidos: string[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string) => { pedidos.push(String(url)); return String(url).includes('/sells-list-json') ? resposta({ data: [linha(1, 100, 70, -10), linha(2, 10, 0, -40)], totals: null }) : resposta({}); }));
    render(<SellsIndex {...({ sellKpis: {}, permissions: { create: false, view: true } } as unknown as Parameters<typeof SellsIndex>[0])} />);
    // Faltam 30,00 com até 30 dias e 10,00 de 31 a 60: três quartos e um quarto.
    await waitFor(() => expect([...document.querySelectorAll<HTMLElement>('.vd-ag-bar > div')].map((b) => b.style.width)).toEqual(['75%', '25%', '0%']));
    fireEvent.click(screen.getByRole('button', { name: /^Pendente/ }));
    await waitFor(() => expect(pedidos.some((u) => u.includes('payment_status=open'))).toBe(true));
  });
  it('UC-SIDX-45 e UC-SIDX-46 "A receber" e "Notas fiscais" dizem o filtro inteiro, as abas também, e em "Rascunhos" seguem os das vendas', async () => {
    const totais = (n: number, cartoes?: object) => ({ count: n, sum_final_total: 9000, sum_total_paid: 1000, sum_due: 1000 * n, cartoes });
    const cartoes = { abas: { todas: 88, paga: 30, pendente: 58, faturada: 61, cancelada: 4 }, prazos: { em_dia: 40, atrasando: 5, estourado: 13 }, por_atraso: { ate_30: 500, ate_60: 250, mais_de_60: 250 }, notas: { autorizadas: 61, processando: 2, rejeitadas: 3 } };
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      if (!String(url).includes('/sells-list-json')) return resposta({});
      const rascunho = String(url).includes('status=draft');
      return resposta({ data: [], drafts_count: 2, totals: rascunho ? totais(2) : totais(8, cartoes) });
    }));
    render(<SellsIndex {...({ sellKpis: {}, permissions: { create: false, view: true } } as unknown as Parameters<typeof SellsIndex>[0])} />);
    const cartao = (nome: string) => [...document.querySelectorAll<HTMLElement>('.vd-kpis .os-kpi')].find((c) => c.querySelector('.os-kpi-label')?.textContent === nome);
    const texto = (nome: string) => (cartao(nome)?.textContent ?? '').replace(/\s+/g, ' ');
    await waitFor(() => expect(texto('A receber')).toContain('8.000'));
    expect(texto('A receber')).toMatch(/13 estourados.*5 atrasando.*40 em dia/);
    const barras = [...cartao('A receber')!.querySelectorAll<HTMLElement>('.vd-ag-bar > div')].map((b) => b.style.width);
    expect(barras).toEqual(['50%', '25%', '25%']);

    const abas = () => [...document.querySelectorAll('.os-tab')].map((a) => a.textContent);
    expect(abas()).toEqual(['Todas88', 'Paga30', 'Pendente58', 'Faturada61', 'Cancelada4', 'Rascunhos2']);

    fireEvent.click(screen.getByRole('button', { name: /^Rascunhos/ }));
    await waitFor(() => expect((fetch as unknown as ReturnType<typeof vi.fn>).mock.calls.some(([u]) => String(u).includes('status=draft'))).toBe(true));
    expect(texto('A receber')).toContain('8.000');
    expect(abas()[0]).toBe('Todas88');
  });

  it('UC-SIDX-18 o "Faturado hoje" soma as vendas de hoje', async () => {
    const linha = (id: number, dia: string) => ({
      id, transaction_date: `${dia} 21:30:00`, display_date: null, invoice_no: `V-${id}`, final_total: 100, total_paid: 100,
      payment_status: 'paid', status: 'final', shipping_status: null, customer_name: 'Cliente Fictício', customer_secondary: null,
      location_name: null, is_overdue: false, fiscal_status: null, fiscal_modelo: null, current_stage_key: null,
      is_grouped_invoice: false, sla_kind: 'paid', days_to_due: null, pay_term_number: null, pay_term_type: null,
      pipeline_step: null, pipeline_total: null, pipeline_label: null, pipeline_color: null, seller_id: null, seller_name: null,
      seller_abbr: null, seller_origin: 'balcao', items_summary: null, items_count: 1, payment_method_label: null, installments: 1,
      source: 'balcao',
    });
    // 2 vendas de hoje e 1 de ontem: contar "tudo" daria 3, contar o dia de UTC daria 0.
    const data = [linha(1, HOJE), linha(2, HOJE), linha(3, '2026-12-19')];
    vi.stubGlobal('fetch', vi.fn(async (url: string) =>
      resposta(String(url).includes('/sells-list-json') ? { data, total: 3, current_page: 1, last_page: 1, per_page: 50 } : {})));
    const props = { sellKpis: {}, permissions: { create: false, view: true } } as Parameters<typeof SellsIndex>[0];
    render(<SellsIndex {...props} />);
    const cartao = document.querySelector('.vd-kpi-hero') as HTMLElement;
    await waitFor(() => expect(cartao.textContent).toContain('2 vendas'));
  });
});
