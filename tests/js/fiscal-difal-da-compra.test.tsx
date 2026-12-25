import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';

import DifalDaCompra from '@/Pages/Fiscal/_components/DifalDaCompra';

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

it('UC-FDFE-24 · a tela diz que o ICMS da compra é estimativa e que nada foi lançado', async () => {
  vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, json: async () => ({ uf_origem: 'PR', uf_destino: 'SC', interna: 17, base: 'dupla', simples: false, uso: 60.24, revenda: 0, itens: [] }) })));
  render(<DifalDaCompra id={1} emitente="FORNECEDOR DE TESTE" />);
  fireEvent.click(screen.getByRole('button', { name: /Diferença de ICMS/ }));
  expect(await screen.findByText(/Estimativa: nada foi lançado em contas a pagar/)).toBeTruthy();
  expect(screen.getByText(/O contador confirma/)).toBeTruthy();
});
