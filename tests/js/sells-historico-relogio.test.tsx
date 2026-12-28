// Histórico da venda — "há 2h" conta pela hora da empresa, não pelo relógio do computador.
//
// Cobre UC-VSHOW-38 (resources/js/Pages/Sells/Show.casos.md). O servidor manda `agora` no formato de `occurred_at`.
// Lane: Vitest do `Frontend / Vite build` (.github/ci-vitest.list).

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, waitFor } from '@testing-library/react';

import SaleTimeline from '@/Pages/Sells/_components/SaleTimeline';

const pagamento = { type: 'payment', occurred_at: '2026-12-20T13:30:00', user: null, icon: 'payment', tone: 'success', title: 'Pagamento', description: null, payload: {} };

function abrir(corpo: Record<string, unknown>) {
  vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ transaction_id: 42, count: 1, events: [pagamento], ...corpo }) })));
  render(<SaleTimeline saleId={42} enabled mode="unified" />);
}

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
});
afterEach(() => {
  cleanup();
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

describe('UC-VSHOW-38 · tempo relativo do histórico', () => {
  it.each(['2026-12-20T18:30:00', '2026-12-20T12:00:00', '2025-01-01T00:00:00'])('com o computador marcando %s, diz há 2h', async (relogio) => {
    vi.setSystemTime(new Date(relogio));
    abrir({ agora: '2026-12-20T15:30:00' });
    await waitFor(() => expect(document.body.textContent).toContain('há 2h'));
  });

  it('servidor que ainda não manda a hora: segue pelo relógio do computador', async () => {
    vi.setSystemTime(new Date('2026-12-20T16:30:00'));
    abrir({});
    await waitFor(() => expect(document.body.textContent).toContain('há 3h'));
  });
});
