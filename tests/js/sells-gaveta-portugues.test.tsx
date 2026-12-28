// Vendas — a gaveta da venda em português e o botão de cobrança no tema.
//
// Cobre UC-SIDX-21 (resources/js/Pages/Sells/Index.casos.md).
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { visit: vi.fn(), reload: vi.fn() }, usePage: () => ({ props: {} }) }));

import CobrancaChip, { type CobrancaState } from '@/Pages/Sells/_components/CobrancaChip';
import FsmActionPanel from '@/Pages/Sells/_components/FsmActionPanel';
import { ABAS_VENDA } from '@/Pages/Sells/_components/sale-sheet/abasDaVenda';

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const venda = { id: 42, invoice_no: 'V-42', customer_name: 'Cliente Fictício', final_total: 100 };
const cob = { id: 7, valor: 100, tipo: 'boleto', gateway: 'inter', vencimento: '2026-12-10', paga_em: '2026-12-09', emitida_em: '2026-12-01', erro_msg: 'recusada' };

describe('UC-SIDX-21 · gaveta da venda', () => {
  it('UC-SIDX-21 venda fora das etapas explica em português', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ in_pipeline: false, actions: [] }), { status: 200 })));
    const { container } = render(<FsmActionPanel saleId={42} enabled />);
    expect(await screen.findByRole('button', { name: 'Iniciar etapas' })).toBeTruthy();
    expect(container.textContent).toContain('ainda não segue as etapas');
    expect(container.textContent).not.toMatch(/FSM|pipeline|timeline/i);
  });

  it('UC-SIDX-21 as abas não têm nome em inglês', () => {
    expect(ABAS_VENDA.map(a => a.label)).toEqual(['Itens', 'Fiscal', 'Pagamento', 'Histórico', '✦ IA']);
  });

  it.each([
    ['none', /Emitir cobrança/], ['paid', /Cobrança #7 paga/], ['pending', /vence 10\/12\/26/],
    ['overdue', /vencida/], ['error', /Cobrança erro · recusada/],
  ] as const)('UC-SIDX-21 botão de cobrança (%s) é o Button do DS, sem cor fixa', (kind, nome) => {
    render(<CobrancaChip venda={venda} state={{ kind, cob: kind === 'none' ? undefined : cob } as CobrancaState} />);
    const botao = screen.getByRole('button', { name: nome });
    expect(botao.getAttribute('data-slot')).toBe('button');
    expect(botao.className).not.toMatch(/vd-cob|bg-white|-stone-/);
  });
});
