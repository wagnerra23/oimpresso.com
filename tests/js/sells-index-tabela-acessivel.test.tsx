// Consulta de vendas — a tabela se anuncia para o leitor de tela.
//
// Cobre UC-SIDX-12 (resources/js/Pages/Sells/Index.casos.md). Fonte: scorecard da tela
// (memory/governance/scorecards/screens/sells-index.yaml, gap A11y-WCAG) e WCAG 2.1 1.3.1
// (informação e relações): cabeçalho de tabela de dados declara que é de coluna, a tabela tem
// nome, e a carga é anunciada.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/sells-index-tabela-acessivel.test.tsx

import { describe, it, expect, afterEach } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';

import SellsTabelaUnificada, { COLUMNS_OPERACIONAL } from '@/Pages/Sells/_components/SellsTabelaUnificada';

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
