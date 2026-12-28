// Metas do mês (/loja/metas). A conta é do servidor: tests/Feature/Domain/Loja/MetasDaLojaTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';

const reload = vi.fn();
const get = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null, router: { reload: (...a: unknown[]) => reload(...a), get: (...a: unknown[]) => get(...a) }, usePage: () => ({ props: {} }),
  Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));

import Metas, { type MetasProps } from '@/Pages/Loja/Metas/Index';

const R = { vendas: 2, bruto: 800, devolvido: 200, vendido: 600, ticket: 400, pecas_por_venda: 4, meta: 2000, pct: 30, falta: 1400, por_dia: 140 };
const PROPS: MetasProps = {
  gere: true, faixasUrl: '/hrm/sales-target',
  painel: {
    mes: '2026-11', dias_restantes: 10, total: R,
    vendedoras: [{ ...R, id: 1, nome: 'Ana', comissao: { pct: 1, valor: 6 }, proxima: { pct: 2, falta: 400.01 } },
      { ...R, id: null, nome: 'Vendas sem vendedora', meta: null, pct: null, falta: null, por_dia: null, comissao: { pct: 0, valor: 0 }, proxima: null }],
    lojas: [{ ...R, id: 9, nome: 'Centro', pct: 120, falta: 0, por_dia: null }],
  },
};
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); get.mockReset(); });

describe('Metas do mês', () => {
  it('UC-METAL-01 · mostra quanto falta por dia, o próximo percentual e a meta batida; a barra não passa de cheia', () => {
    render(<Metas {...PROPS} />);
    expect(screen.getByText(/faltam R\$\s1\.400,00 \(R\$\s140,00 por dia\)/)).toBeTruthy();
    expect(screen.getByText(/Mais R\$\s400,01 e passa para 2%/)).toBeTruthy();
    const loja = screen.getByRole('progressbar', { name: 'Meta de Centro' });
    expect((loja.firstChild as HTMLElement).style.width).toBe('100%');
    expect(screen.getByText(/meta batida/)).toBeTruthy();
    expect(screen.getByText(/Escolha a vendedora na venda/)).toBeTruthy();
  });

  it('UC-METAL-02 · a vendedora vê a meta dela, sem lojas e sem mudar meta', () => {
    render(<Metas gere={false} faixasUrl={null} painel={{ ...PROPS.painel, vendedoras: [PROPS.painel.vendedoras[0]!], lojas: [] }} />);
    expect(screen.getByText('Sua meta')).toBeTruthy();
    expect(screen.queryByText('Lojas')).toBeNull();
    expect(screen.queryByRole('button', { name: 'Salvar meta' })).toBeNull();
  });

  it('UC-METAL-03 · grava a meta da loja do mês aberto e troca de mês', async () => {
    const fetch = vi.fn().mockResolvedValue({ ok: true, status: 200, json: () => Promise.resolve({ ok: true }) });
    vi.stubGlobal('fetch', fetch);
    render(<Metas {...PROPS} />);
    const campo = screen.getByLabelText('Meta de Centro no mês, em reais');
    fireEvent.change(campo, { target: { value: '2.500,00' } });
    fireEvent.blur(campo);
    fireEvent.click(screen.getByRole('button', { name: 'Salvar meta' }));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(JSON.parse(fetch.mock.calls[0]![1].body)).toEqual({ location_id: 9, mes: '2026-11', valor: 2500 });
    fireEvent.change(screen.getByLabelText('Mês'), { target: { value: '2026-10' } });
    expect(get).toHaveBeenCalledWith('/loja/metas', { mes: '2026-10' }, { preserveScroll: true });
  });
});
