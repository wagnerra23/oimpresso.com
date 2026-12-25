// Motivo do ajuste de estoque (UC-VLOJ-237). Gravação e total por motivo: tests/Feature/Domain/Loja/MotivoDoAjusteTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null, Link: 'a', router: { visit: vi.fn(), get: vi.fn() }, usePage: () => ({ props: {} }),
  useForm: (inicial: Record<string, unknown>) => {
    const [data, set] = useState(inicial);
    return { data, setData: (k: string, v: unknown) => set((d) => ({ ...d, [k]: v })), transform: vi.fn(), post: () => post(data), processing: false, errors: {} };
  },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));
vi.mock('@/Pages/Estoque/_components/LinhasDeEstoque', () => ({ default: () => null }));

import Create from '@/Pages/StockAdjustment/Create';

afterEach(cleanup);

describe('Novo ajuste de estoque · motivo', () => {
  it('UC-AJCRT-07 · o motivo é opcional, vem da lista do servidor e fica escolhido', () => {
    render(<Create business_locations={{ 1: 'Centro' }} default_datetime="2026-11-10 10:00:00" motivos={{ furto: 'Furto', avaria: 'Avaria' }} permissions={{ view_purchase_price: true, edit_price: true }} />);
    const motivo = screen.getByLabelText('Motivo (opcional)') as HTMLSelectElement;
    expect([...motivo.options].map((o) => o.text)).toEqual(['Sem motivo', 'Furto', 'Avaria']);
    expect([motivo.value, motivo.required]).toEqual(['', false]);
    fireEvent.change(motivo, { target: { value: 'furto' } });
    expect(motivo.value).toBe('furto');
  });
});
