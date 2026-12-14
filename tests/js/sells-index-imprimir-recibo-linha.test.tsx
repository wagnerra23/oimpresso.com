// Consulta de vendas — o ícone "Imprimir recibo (R)" da linha imprime o recibo da venda.
//
// Cobre UC-SIDX-09 (resources/js/Pages/Sells/Index.casos.md). Fonte: teste de usabilidade por tarefa,
// T6 (memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md, conserto 2): o botão não tinha
// onClick e o clique se perdia. A ação é a mesma do detalhe da venda (Show.tsx::handlePrint):
// printSaleReceipt em /sells/{id}/print, com aviso quando o servidor não devolve o recibo.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/sells-index-imprimir-recibo-linha.test.tsx

import { describe, it, expect, afterEach, beforeEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, waitFor } from '@testing-library/react';

const imprimirFalso = vi.fn();
vi.mock('@/Lib/printSaleReceipt', () => ({
  printSaleReceipt: (...args: unknown[]) => imprimirFalso(...args),
}));

import { BotaoImprimirRecibo, type SaleRow } from '@/Pages/Sells/_components/SellsTabelaUnificada';

const VENDA = { id: 42, invoice_no: 'V-0042', status: 'final', payment_status: 'paid' } as unknown as SaleRow;

let alerta: ReturnType<typeof vi.fn>;

beforeEach(() => {
  imprimirFalso.mockReset();
  alerta = vi.fn();
  vi.stubGlobal('alert', alerta);
  vi.spyOn(console, 'error').mockImplementation(() => {});
});

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

describe('UC-SIDX-09 · Ícone de imprimir da linha reimprime o recibo', () => {
  it('UC-SIDX-09 clique no ícone chama a impressão do recibo da venda da linha', async () => {
    imprimirFalso.mockResolvedValue(undefined);

    render(<BotaoImprimirRecibo row={VENDA} />);
    fireEvent.click(screen.getByRole('button', { name: 'Imprimir recibo' }));

    await waitFor(() => expect(imprimirFalso).toHaveBeenCalledTimes(1));
    expect(imprimirFalso).toHaveBeenCalledWith({ printUrl: '/sells/42/print', invoiceNo: 'V-0042' });
    expect(alerta).not.toHaveBeenCalled();
  });

  it('UC-SIDX-09 recibo indisponível: mostra a mensagem do servidor', async () => {
    imprimirFalso.mockRejectedValue(new Error('Recibo indisponível'));

    render(<BotaoImprimirRecibo row={VENDA} />);
    fireEvent.click(screen.getByRole('button', { name: 'Imprimir recibo' }));

    await waitFor(() => expect(alerta).toHaveBeenCalledWith('Recibo indisponível'));
  });
});
