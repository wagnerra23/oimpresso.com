// Remarcação programada. Conta, agenda e preço são do servidor: tests/Feature/Domain/Loja/RemarcacaoProgramadaTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';

const reload = vi.fn();
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { reload: (...a: unknown[]) => reload(...a) }, usePage: () => ({ props: {} }), Link: 'a' }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));
vi.mock('@/Components/shared/DeferredComErro', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import RemarcacaoProgramada, { type RemarcacaoProgramadaProps, type Sugerida } from '@/Pages/Loja/RemarcacaoProgramada/Index';

const peca = (m: Partial<Sugerida>): Sugerida => ({ product_id: 1, peca: 'Vestido', dias: 70, vendido: 2, saldo: 8, giro: 20, desconto: 20, preco_agora: 100, preco_novo: 80, ja_agendada: false, ...m });
const PROPS: RemarcacaoProgramadaProps = {
  hoje: '2026-12-24', faixas: [{ dias: 60, giro_ate: 40, desconto: 20 }], sugestoes: [peca({}), peca({ product_id: 2, peca: 'Blusa', ja_agendada: true })],
  agenda: [{ id: 5, nome: 'Natal', dia: '2026-12-26', status: 'aprovada', pecas: 3, puladas: 0, motivo: null, quem: 'Ana' }, { id: 4, nome: 'Verão', dia: '2026-12-20', status: 'aplicada', pecas: 2, puladas: 1, motivo: null, quem: 'Ana' }],
};
const ok = () => vi.fn((_u: string, _o?: RequestInit) => Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve({ ok: true }) }));
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); });

describe('Remarcação programada', () => {
  it('UC-REMPL-01 · só aprova com peça marcada e nome; manda o dia e o desconto da faixa; a já agendada não entra', async () => {
    const fetch = ok();
    vi.stubGlobal('fetch', fetch);
    render(<RemarcacaoProgramada {...PROPS} />);
    const botao = () => screen.getByRole('button', { name: /^Aprovar/ }) as HTMLButtonElement;
    expect(botao().disabled).toBe(true);
    fireEvent.click(screen.getByRole('button', { name: 'Marcar todas' }));
    fireEvent.change(screen.getByLabelText('Nome'), { target: { value: 'Liquida' } });
    fireEvent.change(screen.getByLabelText('Muda no dia'), { target: { value: '2026-12-27' } });
    expect(botao().textContent).toBe('Aprovar e agendar (1)');
    fireEvent.click(botao());
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(JSON.parse(fetch.mock.calls[0]![1]!.body as string)).toEqual({ nome: 'Liquida', dia: '2026-12-27', pecas: [{ product_id: 1, desconto: 20 }] });
  });

  it('UC-REMPL-02 · só a que ainda não aconteceu pode ser cancelada, e a feita diz o que foi pulado', async () => {
    const fetch = ok();
    vi.stubGlobal('fetch', fetch);
    render(<RemarcacaoProgramada {...PROPS} />);
    expect(screen.queryByRole('button', { name: 'Cancelar Verão' })).toBeNull();
    expect(screen.getByText(/1 sem mudar, porque o preço mudou depois da aprovação/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar Natal' }));
    await waitFor(() => expect(fetch.mock.calls[0]![0]).toBe('/loja/remarcacao-programada/5/cancelar'));
  });
});
