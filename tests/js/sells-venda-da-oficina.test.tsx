// A venda que nasceu de uma OS: a conta fecha na tela e o caminho de volta abre a OS. Valores fictícios.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Deferred: ({ children }: any) => <>{children}</>,
  Head: () => null,
  Link: ({ href, children, ...rest }: any) => <a href={href} {...rest}>{children}</a>,
  router: { visit: vi.fn(), reload: vi.fn() },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <div>{children}</div> }));
vi.mock('@/Pages/Sells/_components/VdNextActionPanel', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/FsmActionPanel', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/VdNfeEmitModal', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/VdNfseEmitModal', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/SaleReciboPrint80mm', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/SaleOrcamentoA4', () => ({ default: () => null }));
vi.mock('@/Pages/Sells/_components/SaleTimeline', () => ({ default: () => null }));

import Show from '@/Pages/Sells/Show';
import { enderecoDaOs } from '@/Pages/Sells/_components/enderecoDaOs';

const linha = (id: number) => ({ id, product_name: `Peça ${id}`, product_sku: '', quantity: 1, unit_price: 35, discount: 0, subtotal: 35, tax_amount: 0, unit: 'un' });
const venda = (valores: Array<{ nome: string; valor: number }>) => ({
  saleId: 7,
  headline: { id: 7, invoice_no: 'V-7', transaction_date: '2026-12-25 01:00:00', final_total: 440, total_paid: 0, payment_status: 'due', status: 'final', source: 'oficina', current_stage_key: null, customer: null, location: null },
  permissions: { edit: false, delete: false, print: false },
  urls: { edit: '/x', destroy: '/x', print: '/x', sheet_data: '/x', back: '/sells' },
  journey: { show: true, direction: 'oficina', current: 'venda', os_ref: 'SO-117', nodes: [{ key: 'oficina', label: 'Oficina', state: 'done' }] },
  detail: { lines: [linha(1), linha(2)], valores_a_parte: valores, payments: [], taxes: { order_taxes: [], line_taxes: [] }, activities: [], shipping: { details: '', address: '', cost: 0, status: null }, notes: null, sub_type: null, sales_orders: [], statuses: {}, shipping_statuses: {}, is_warranty_enabled: false },
});
afterEach(cleanup);

describe('UC-VSHOW-32 · a venda da oficina mostra tudo o que soma no total', () => {
  it('mão de obra e peça sem cadastro aparecem junto dos produtos', () => {
    render(<Show {...(venda([{ nome: 'Mão de obra da OS', valor: 100 }, { nome: 'Peças sem cadastro da OS', valor: 270 }]) as any)} />);
    const linhas = [...document.querySelectorAll('[data-valor-a-parte]')].map((l) => [...l.children].map((c) => c.textContent?.replace(/^R\$\s*/, '')));
    expect(linhas).toEqual([['Mão de obra da OS', '100,00'], ['Peças sem cadastro da OS', '270,00']]);
  });

  it('venda sem valor à parte fica como estava', () => {
    render(<Show {...(venda([]) as any)} />);
    expect(document.querySelector('[data-valor-a-parte]')).toBeNull();
    expect(screen.getByText('Peça 1')).toBeTruthy();
  });

  it('a origem abre a OS certa', () => {
    render(<Show {...(venda([]) as any)} />);
    expect(screen.getByRole('link', { name: 'OS SO-117' }).getAttribute('href')).toBe('/oficina-auto/ordens-servico/117');
    expect(enderecoDaOs('OS-9')).toBe('/repair/producao-oficina?os=OS-9');
  });
});
