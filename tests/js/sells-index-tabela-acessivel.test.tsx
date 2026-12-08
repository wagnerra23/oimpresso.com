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
