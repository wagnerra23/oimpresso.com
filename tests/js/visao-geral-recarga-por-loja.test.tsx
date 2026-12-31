// @covers-us US-DASH-007
// UC-DASH-27 e UC-DASH-28 — trocar a loja ou o período na Visão geral troca TODOS os números que dependem deles.
// O roteador, a recarga parcial e o `<Deferred>` são os de verdade. Só a rede é falsa: ela responde como o Laravel,
// devolvendo apenas as props pedidas no cabeçalho, com um número diferente por loja e por período. Prop que a tela
// esquece de pedir continua com o número antigo, e o teste fica vermelho.

import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { createInertiaApp, http, router } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));

import HomeIndex from '@/Pages/Home/Index';

type Pedido = { url: URL; props: string[]; responder: () => void };
let pedidos: Pedido[] = [];

/** Um número por loja e período, para saber de onde cada painel veio. Loja 0 = todas. */
function propsDoServidor(url: URL): Record<string, unknown> {
  const loja = Number(url.searchParams.get('location_id') ?? 0);
  const preset = url.searchParams.get('preset') ?? (url.searchParams.get('from') ? 'custom' : 'fy');
  const n = loja * 100 + { fy: 1, custom: 2, dia: 3, semana: 4, mes: 5 }[preset]!;
  const daLoja = loja * 100 + 7;
  const comparavel = ['dia', 'semana', 'mes'].includes(preset);
  return {
    errors: {},
    user_name: 'Teste',
    is_admin: true,
    can_dashboard_data: true,
    all_locations: { 1: 'Loja Um', 2: 'Loja Dois' },
    totals: {
      total_sell: n, net: n, invoice_due: n, total_expense: n,
      total_purchase: n, purchase_due: n, total_sell_return: n, total_purchase_return: n,
    },
    period: { from: '2026-12-01', to: '2026-12-31', preset },
    deltas: comparavel ? { net: n, total_sell: n, invoice_due: n, total_expense: n } : null,
    charts: { dia: [{ label: '31/12', value: daLoja }], mes: [{ label: 'dez', value: daLoja }] },
    abas: [{ key: 'venc-venda', label: 'Vencimentos de venda' }],
    aba: 'venc-venda',
    grade: {
      data: [{ id: 1, documento: `NOTA-${daLoja}`, contato: 'Cliente', vencimento: '2026-12-31', situacao: 'due', devido: 1 }],
      total: 1, current_page: 1, last_page: 1, per_page: 10, from: 1, to: 1, links: [],
    },
    pendencias: [{ aba: 'venc-venda', label: 'Vencimentos de venda', total: daLoja }],
    analises: {
      ticket: n, vendas: 1, vencido: { total: n, vendas: 1, faixas: [] }, clientes: null, formas: null, sumidos: null,
    },
    endpoints: {},
  };
}

const pagina = (url: URL, props: Record<string, unknown>) => ({
  component: 'Home/Index', props, url: url.pathname + url.search, version: '1', flash: {}, rememberedState: {},
});

beforeEach(async () => {
  pedidos = [];
  window.scrollTo = () => {};
  window.history.replaceState(null, '', '/home?preset=mes&location_id=1&aba=venc-venda');
  http.setClient({
    request: (config: { url: string; params?: Record<string, unknown>; headers?: Record<string, unknown> }) =>
      new Promise((resolve) => {
        const url = new URL(config.url, window.location.origin);
        Object.entries(config.params ?? {}).forEach(([k, v]) => url.searchParams.set(k, String(v)));
        const cabecalhos = Object.fromEntries(Object.entries(config.headers ?? {}).map(([k, v]) => [k.toLowerCase(), String(v)]));
        const props = (cabecalhos['x-inertia-partial-data'] ?? '').split(',').filter(Boolean);
        pedidos.push({
          url,
          props,
          responder: () => {
            const todas = propsDoServidor(url);
            const pedidas = Object.fromEntries(Object.entries(todas).filter(([k]) => k === 'errors' || props.includes(k)));
            resolve({ status: 200, data: JSON.stringify(pagina(url, pedidas)), headers: { 'x-inertia': 'true' } });
          },
        });
      }),
  } as never);

  const url = new URL(window.location.href);
  let tela: ReactElement | null = null;
  const el = document.createElement('div');
  el.id = 'app';
  document.body.appendChild(el);
  await createInertiaApp({
    page: pagina(url, propsDoServidor(url)) as never,
    resolve: () => HomeIndex as never,
    progress: false,
    setup: ({ App, props }) => {
      tela = <App {...props} />;
    },
  });
  await act(async () => {
    render(tela!);
  });
  // O roteador do Inertia é um só por processo e guarda a página do caso anterior: cada caso começa da mesma.
  await act(async () => {
    router.replace({ component: 'Home/Index', url: url.pathname + url.search, props: propsDoServidor(url) as never });
  });
  await waitFor(() => expect(numeros()).toEqual(daLoja(1, 5)));
});

afterEach(() => {
  cleanup();
  document.body.innerHTML = '';
});

/** O número que cada parte da tela está mostrando agora. */
function numeros() {
  const texto = (nome: string) => screen.getByRole('region', { name: nome }).textContent ?? '';
  const tudo = document.body.textContent ?? '';
  return {
    compras: texto('Contrapartidas').match(/Compras\D*(\d+),/)?.[1],
    variacao: tudo.match(/\+(\d+)% vs anterior/)?.[1],
    ticket: tudo.match(/ticket médio\D*(\d+),/)?.[1],
    vencido: texto('Vencido').match(/(\d+),00/)?.[1],
    graficoDoDia: texto('Vendas por dia').match(/total de\D*(\d+),/)?.[1],
    graficoDoMes: texto('Vendas por mês').match(/total de\D*(\d+),/)?.[1],
    pendencias: texto('Pendências').match(/venda(\d+)/)?.[1],
    grade: tudo.match(/NOTA-(\d+)/)?.[1],
  };
}

const daLoja = (loja: number, doPeriodo: number) => {
  const p = String(loja * 100 + doPeriodo);
  const l = String(loja * 100 + 7);
  return { compras: p, variacao: p, ticket: p, vencido: p, graficoDoDia: l, graficoDoMes: l, pendencias: l, grade: l };
};

const responder = async () => {
  await waitFor(() => expect(pedidos).toHaveLength(1));
  await act(async () => pedidos[0]!.responder());
};
const carregando = () => screen.queryAllByRole('status').map((e) => e.getAttribute('aria-label')).filter((n) => n?.startsWith('Carregando'));

describe('Visão geral · troca de loja e de período', () => {
  it('UC-DASH-27 · trocar a loja troca todos os números, e a variação do período continua', async () => {
    expect(numeros()).toEqual(daLoja(1, 5));

    fireEvent.change(screen.getByLabelText('Loja'), { target: { value: '2' } });
    await responder();

    await waitFor(() => expect(numeros()).toEqual(daLoja(2, 5)));
  });

  it('UC-DASH-27 · trocar o período troca os números do período e mantém a loja escolhida', async () => {
    fireEvent.click(within(screen.getByRole('group', { name: 'Período' })).getByRole('button', { name: 'Semana' }));
    await responder();

    await waitFor(() => expect(numeros()).toEqual(daLoja(1, 4)));
    expect(pedidos[0]!.url.searchParams.get('location_id')).toBe('1');
    // O que não depende do período não é consultado de novo.
    expect(pedidos[0]!.props).not.toEqual(expect.arrayContaining(['charts']));
  });

  it('UC-DASH-27 · enquanto a loja nova não chega, os painéis dizem que estão carregando', async () => {
    fireEvent.change(screen.getByLabelText('Loja'), { target: { value: '2' } });

    await waitFor(() =>
      expect(carregando()).toEqual([
        'Carregando Pendências',
        'Carregando Vendas por dia',
        'Carregando Vendas por mês',
        'Carregando Análises',
        'Carregando a grade',
      ]),
    );
    expect(document.body.textContent).not.toContain('NOTA-107');

    await responder();
    await waitFor(() => expect(carregando()).toEqual([]));
  });

  it('UC-DASH-28 · aberta por um endereço com loja, o seletor mostra essa loja, e dá para voltar a todas', async () => {
    const seletor = screen.getByLabelText<HTMLSelectElement>('Loja');
    expect(seletor.value).toBe('1');

    fireEvent.change(seletor, { target: { value: '' } });
    expect(seletor.value).toBe('');
    await responder();

    await waitFor(() => expect(numeros()).toEqual(daLoja(0, 5)));
    expect(pedidos[0]!.url.searchParams.has('location_id')).toBe(false);
    expect(seletor.value).toBe('');
  });
});
