// Consulta de vendas: "Devolução" no menu da linha só para quem pode devolver.
//
// Cobre UC-DVREG-28 (resources/js/Pages/SellReturn/Ocorrencias/Registrar.casos.md).
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/sells-index-devolucao-permissao.test.tsx

import { describe, it, expect, afterEach } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';
import { AcoesDaVenda, type SaleRow } from '@/Pages/Sells/_components/SellsTabelaUnificada';

function abrirMenu(extra: Partial<SaleRow>) {
  const linha = { id: 42, invoice_no: 'V-0042', status: 'final', payment_status: 'paid', ...extra } as unknown as SaleRow;
  render(<AcoesDaVenda row={linha} onView={() => {}} onChange={() => {}} />);
  fireEvent.keyDown(screen.getByRole('button', { name: 'Ações da venda' }), { key: 'Enter' });
}

afterEach(cleanup);

describe('UC-DVREG-28 · Devolução no menu da linha', () => {
  it('UC-DVREG-28 sem a permissão, o menu abre sem "Devolução"', () => {
    abrirMenu({ pode_devolver: false });
    expect(screen.getByRole('menuitem', { name: 'Excluir' })).toBeTruthy();
    expect(screen.queryByRole('menuitem', { name: 'Devolução' })).toBeNull();
  });

  it('UC-DVREG-28 com a permissão, "Devolução" leva ao registro da venda', () => {
    abrirMenu({ pode_devolver: true });
    expect(screen.getByRole('menuitem', { name: 'Devolução' }).getAttribute('href')).toBe('/vendas/devolucoes/venda/42');
  });
});
