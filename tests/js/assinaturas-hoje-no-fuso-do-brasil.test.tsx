// Assinaturas — "hoje" é o dia de Brasília, também depois das 21h.
//
// Cobre UC-RBSUB-20 (RecurringBilling/Index.casos.md). A 1ª cobrança da assinatura nova era sugerida um dia depois.
// O relógio e o porquê estão em ./apoio/noite-em-brasilia.
//
// Comando: npx vitest run tests/js/assinaturas-hoje-no-fuso-do-brasil.test.tsx

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import { HOJE, noiteEmBrasilia } from './apoio/noite-em-brasilia';

vi.mock('@inertiajs/react', async () => (await import('./apoio/noite-em-brasilia')).inertiaFalso());
vi.mock('@/Layouts/AppShellV2', async () => (await import('./apoio/noite-em-brasilia')).shellFalso());

import RecurringBillingIndex from '@/Pages/RecurringBilling/Index';

vi.setConfig({ testTimeout: 20_000 });

const KPIS = {
  mrr: 0, mrr_delta: 0, churn_count: 0, churn_rate: 0, next_charge_when: null, next_charge_value: 0, next_charge_count: 0,
  failed_count: 0, retrying_count: 0, active_count: 0, paying_count: 1, trialing_count: 0, paused_count: 0, total_ltv: 0,
  status_counts: { em_dia: 0, retentando: 0, falhou: 0, pausada: 0, cancelada: 0 },
};

describe('UC-RBSUB-20 · às 22h de Brasília, "hoje" ainda é hoje', () => {
  noiteEmBrasilia('UC-RBSUB-20');
  beforeEach(() => {
    localStorage.setItem('oimpresso.rec.tour-done', '1');
    vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ data: [] }), { status: 200 })));
  });

  it('UC-RBSUB-20 a assinatura nova sugere a 1ª cobrança um mês depois de hoje e aceita hoje como mínimo', () => {
    render(
      <RecurringBillingIndex
        {...({
          filters: { status_visual: '', when: 'any', busca: '' }, tab: 'assinaturas', kpis: KPIS, plans: [],
          subscriptions: { data: [], meta: { current_page: 1, last_page: 1, per_page: 50, total: 0 } },
        } as never)}
      />,
    );
    fireEvent.click(screen.getAllByRole('button', { name: /Nova assinatura/ })[0]!);
    const data = document.querySelector<HTMLInputElement>('input[type="date"][min]')!;
    expect(data.value).toBe('2027-01-20');
    expect(data.min).toBe(HOJE);
  });
});
