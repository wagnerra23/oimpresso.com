// Gaveta do cliente › Operações › Vendas — consulta completa, visual do protótipo (UC-CIDX-50,
// resources/js/Pages/Cliente/Index.casos.md). Decisão [F] 2026-12-16 (G-18): manter filtros, colunas
// Pago/Pendente, totais e paginação; só o visual segue `cliente-drawer760.jsx` (`.cd-table`, `.cd-st`,
// `.cd-empty`).
//
// Mordida: com as pílulas antigas ("Pago"/"A receber", com borda) ou o vazio antigo ("Nenhuma venda
// encontrada."), os casos falham.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/cliente-vendas-visual-prototipo.test.tsx

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children, ...rest }: { href: string; children: ReactNode }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
  router: { visit: vi.fn(), reload: vi.fn() },
}));

import SalesTab from '@/Pages/Cliente/_show/SalesTab';

function venda(id: number, status: string, total: number, pago: number) {
  return {
    id,
    invoice_no: `00${id}`,
    ref_no: null,
    transaction_date: '2026-12-01T10:00:00-03:00',
    final_total: total,
    total_paid: pago,
    total_due: total - pago,
    payment_status: status,
    status: 'final',
    location_name: 'Matriz',
  };
}

function responder(data: unknown[]) {
  vi.stubGlobal(
    'fetch',
    vi.fn().mockResolvedValue(
      new Response(
        JSON.stringify({ data, total: data.length, current_page: 1, last_page: 1, from: data.length ? 1 : null, to: data.length || null, links: [] }),
        { status: 200, headers: { 'Content-Type': 'application/json' } },
      ),
    ),
  );
}

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-CIDX-50 · Vendas na gaveta: consulta completa com o visual do protótipo', () => {
  it('UC-CIDX-50 situação em pílula sem borda e com a palavra do protótipo; colunas e totais seguem', async () => {
    responder([venda(41, 'paid', 300, 300), venda(42, 'due', 500, 0), venda(43, 'partial', 200, 50)]);
    render(<SalesTab contactId={7} jsonEndpoint="/cliente/7/sales-json" />);

    await waitFor(() => expect(screen.getByTestId('sales-row-41')).toBeTruthy());

    const paga = screen.getByText('paga');
    expect(paga.className).toContain('bg-success-soft');
    expect(paga.className).not.toContain('border');
    expect(screen.getByText('em aberto').className).toContain('bg-warning-soft');
    // Parcial deixa o azul cru e usa o tom de "em aberto".
    expect(screen.getByText('parcial').className).toContain('bg-warning-soft');

    // Nº da fatura em fonte mono, como `.cd-mono`.
    expect(screen.getByText('0041').className).toContain('font-mono');

    // A consulta completa segue: colunas Pago/Pendente, totais e filtros.
    for (const coluna of ['Pago', 'Pendente', 'Total']) {
      expect(screen.getByRole('columnheader', { name: coluna })).toBeTruthy();
    }
    expect(screen.getByText(/Totais \(1–3 de 3\)/)).toBeTruthy();
    expect(screen.getByTestId('sales-search')).toBeTruthy();
  });

  it('UC-CIDX-50 sem venda mostra o vazio do protótipo', async () => {
    responder([]);
    render(<SalesTab contactId={7} jsonEndpoint="/cliente/7/sales-json" />);

    const vazio = await screen.findByTestId('sales-empty');
    expect(vazio.textContent).toBe('Nenhuma venda registrada.');
    expect(vazio.className).toContain('border-dashed');
  });
});
