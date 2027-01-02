// Consulta de vendas — a tabela se anuncia para o leitor de tela.
//
// Cobre UC-SIDX-12 (resources/js/Pages/Sells/Index.casos.md). Fonte: scorecard da tela
// (memory/governance/scorecards/screens/sells-index.yaml, gap A11y-WCAG) e WCAG 2.1 1.3.1
// (informação e relações): cabeçalho de tabela de dados declara que é de coluna, a tabela tem
// nome, e a carga é anunciada.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/sells-index-tabela-acessivel.test.tsx

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';

vi.mock('@inertiajs/react', async (original) => ({ ...(await original<object>()), usePage: () => ({ props: {} }) }));

import SellsTabelaUnificada, { COLUMNS_FINANCEIRA, COLUMNS_OPERACIONAL } from '@/Pages/Sells/_components/SellsTabelaUnificada';

afterEach(() => cleanup());

const props = (loading: boolean, filteredCount: number) => ({
  rows: [],
  loading,
  visibleColumns: COLUMNS_OPERACIONAL,
  selectedIds: new Set<number>(),
  favSet: new Set<number>(),
  focusIdx: -1,
  filteredCount,
  rowsRef: { current: [] },
  onToggleSel: () => {},
  onToggleAll: () => {},
  onRowClick: () => {},
  onPaySuccess: () => {},
});

describe('UC-SIDX-12 · Tabela de vendas acessível', () => {
  it('UC-SIDX-12 a tabela tem nome com a contagem e todo cabeçalho é de coluna', () => {
    render(<SellsTabelaUnificada {...props(false, 3)} />);

    const tabela = screen.getByRole('table', { name: 'Vendas — 3 vendas na visão atual' });
    const cabecalhos = tabela.querySelectorAll('thead th');
    expect(cabecalhos.length).toBeGreaterThan(1);
    cabecalhos.forEach((th) => expect(th.getAttribute('scope')).toBe('col'));
    expect(tabela.getAttribute('aria-busy')).toBeNull();
  });

  it('UC-SIDX-12 carregando: a tabela avisa que está ocupada', () => {
    render(<SellsTabelaUnificada {...props(true, 0)} />);

    expect(screen.getByRole('table').getAttribute('aria-busy')).toBe('true');
  });
});

describe('UC-SIDX-50 · O cliente aparece inteiro na lista', () => {
  const venda = {
    id: 9, transaction_date: '2026-12-28 10:00:00', display_date: null, invoice_no: '0009', final_total: 259.5, total_paid: 0,
    payment_status: 'due', status: 'final', shipping_status: null, customer_name: 'Padaria Fictícia Ltda', customer_secondary: null,
    location_name: null, is_overdue: false, fiscal_status: null, fiscal_modelo: null, current_stage_key: null,
    is_grouped_invoice: false, sla_kind: 'paid', days_to_due: null, pay_term_number: null, pay_term_type: null,
    pipeline_step: null, pipeline_total: null, pipeline_label: null, pipeline_color: null, seller_id: 1, seller_name: 'Ana Fictícia',
    seller_abbr: 'AF', seller_origin: 'balcao', items_summary: 'Lona · 5,19 m²', items_count: 1, payment_method_label: null, installments: 1,
    source: 'balcao',
  };
  const abre = (rows = [venda], colunas = COLUMNS_OPERACIONAL) =>
    render(<SellsTabelaUnificada {...props(false, 1)} visibleColumns={colunas} rows={rows as unknown as Parameters<typeof SellsTabelaUnificada>[0]['rows']} />);

  it('UC-SIDX-50 · no computador o nome tem largura mínima; no celular ocupa a linha inteira do cartão', () => {
    abre();
    const nome = screen.getByText('Padaria Fictícia Ltda');
    expect(nome.className).toMatch(/sm:min-w-/);
    expect(nome.closest('td')?.className).toContain('max-sm:basis-full');
    expect(nome.closest('tr')?.className).toContain('max-sm:flex');
  });

  it('UC-SIDX-50 · cliente, total e situação ficam no cartão do celular; quem atendeu e origem saem', () => {
    abre();
    const celula = (t: string | RegExp) => screen.getAllByText(t).map((e) => e.closest('td')).find(Boolean) as HTMLElement;
    for (const t of ['Padaria Fictícia Ltda', /259,50/, 'Pendente', 'Sem pagamento']) expect(celula(t).className.split(' ')).not.toContain('max-sm:hidden');
    for (const t of ['Ana', 'Balcão']) expect(celula(t).className.split(' ')).toContain('max-sm:hidden');
  });

  it('UC-SIDX-50 · número comprido e total alto: só o número quebra, total e menu ficam na primeira linha do cartão', () => {
    abre([{ ...venda, invoice_no: '2026-0001', final_total: 123456.78 }]);
    const numero = document.querySelector('td.vd-id') as HTMLElement;
    for (const c of ['max-sm:flex-1', 'max-sm:min-w-0', 'max-sm:[overflow-wrap:anywhere]']) expect(numero.className.split(' ')).toContain(c);
    expect(numero.querySelector('[data-testid="vd-data-no-celular"]')?.textContent).toContain('28/12');
    expect(document.querySelector('td.vd-date')?.className).toContain('max-sm:hidden');
    expect(document.querySelector('td.vd-total')?.className).toContain('max-sm:whitespace-nowrap');
    cleanup();
    abre([venda], COLUMNS_OPERACIONAL.filter((c) => c !== 'invoice'));
    expect(document.querySelector('td.vd-date')?.className).not.toContain('max-sm:hidden');
  });

  it('UC-SIDX-50 · a visão Financeira leva Pago e A receber ao celular, com o nome de cada valor', () => {
    abre([venda], COLUMNS_FINANCEIRA);
    expect(document.querySelector('.vd-paid')?.className).toContain("max-sm:before:content-['Pago_']");
    expect(document.querySelector('.vd-due')?.className).toContain("max-sm:before:content-['A_receber_']");
  });
});

describe('UC-SH-29 · Quem atendeu fica na linha da venda', () => {
  it('UC-SH-29 a célula de "Atendido por" é uma célula comum da tabela, com o nome dentro', () => {
    const venda = {
      id: 7, transaction_date: '2026-12-28 10:00:00', display_date: null, invoice_no: '0007', final_total: 100, total_paid: 100,
      payment_status: 'paid', status: 'final', shipping_status: null, customer_name: 'Cliente Fictício de Nome Comprido', customer_secondary: null,
      location_name: null, is_overdue: false, fiscal_status: null, fiscal_modelo: null, current_stage_key: null,
      is_grouped_invoice: false, sla_kind: 'paid', days_to_due: null, pay_term_number: null, pay_term_type: null,
      pipeline_step: null, pipeline_total: null, pipeline_label: null, pipeline_color: null, seller_id: 1, seller_name: 'Ana Fictícia',
      seller_abbr: 'AF', seller_origin: 'balcao', items_summary: null, items_count: 1, payment_method_label: null, installments: 1,
      source: 'balcao',
    };
    const linhas = [venda] as unknown as Parameters<typeof SellsTabelaUnificada>[0]['rows'];
    render(<SellsTabelaUnificada {...props(false, 1)} rows={linhas} />);

    const celula = screen.getByText('Ana').closest('td') as HTMLElement;
    // `vd-seller-cell` é flex: no próprio <td> a célula solta da linha, sobe e quebra a borda.
    expect(celula.className).not.toContain('vd-seller-cell');
    expect(celula.querySelector('.vd-seller-cell')?.textContent).toContain('Ana');
  });
});
