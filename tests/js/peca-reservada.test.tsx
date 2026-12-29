// @covers-us US-SELL-088
// UC-SRES-11: a linha da venda mostra o disponível e o reservado, e avisa só quando passa. Sem reserva, nada aparece.
import { cleanup, render, renderHook, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import AvisoPecaReservada from '@/Components/shared/AvisoPecaReservada';
import { enderecoDasReservas, usePecasReservadas, type ReservaDaPeca } from '@/Components/shared/usePecasReservadas';

const reserva: ReservaDaPeca = { disponivel: 7, reservado: 3, limite: 7, texto: '7 disponíveis, 3 reservadas', aviso: 'A venda leva mais do que o disponível.' };
const responder = (corpo: unknown, ok = true) => vi.fn(() => Promise.resolve({ ok, json: () => Promise.resolve(corpo) }));

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('UC-SRES-11 · peça reservada na tela de venda', () => {
  it('sem reserva a linha fica como hoje', () => {
    const { container } = render(<AvisoPecaReservada reserva={undefined} pedida={50} />);
    expect(container.innerHTML).toBe('');
  });

  it('até o disponível só informa; acima dele avisa', () => {
    const { rerender } = render(<AvisoPecaReservada reserva={reserva} pedida={7} />);
    expect(screen.getByText('7 disponíveis, 3 reservadas')).toBeTruthy();
    expect(screen.queryByRole('status')).toBeNull();
    rerender(<AvisoPecaReservada reserva={reserva} pedida={8} />);
    expect(screen.getByRole('status').textContent).toContain('mais do que o disponível');
  });

  it('pergunta da loja e das peças do carrinho, dizendo de quem é a venda', () => {
    const url = new URL(enderecoDasReservas(5, [70, 71], { venda: 9, os: 4, origem: 'loja_separacao:2' }), 'http://x');
    expect(url.pathname).toBe('/sells/pecas-reservadas');
    expect(url.searchParams.getAll('variacoes[]')).toEqual(['70', '71']);
    expect(['location_id', 'venda_id', 'os_id', 'origem'].map((k) => url.searchParams.get(k))).toEqual(['5', '9', '4', 'loja_separacao:2']);
  });

  it('carrinho vazio não consulta; mudar a loja descarta a resposta da anterior; falha não aparece', async () => {
    const busca = responder({ pecas: { 70: reserva } });
    vi.stubGlobal('fetch', busca);
    const { result, rerender } = renderHook(({ loja, ids }: { loja: number; ids: Array<number | null> }) => usePecasReservadas(loja, ids), { initialProps: { loja: 5, ids: [null] as Array<number | null> } });
    expect(busca).not.toHaveBeenCalled();
    rerender({ loja: 5, ids: [70, 70] });
    await waitFor(() => expect(result.current['70']).toEqual(reserva));
    expect(busca).toHaveBeenCalledTimes(1);

    vi.stubGlobal('fetch', vi.fn(() => Promise.reject(new Error('sem internet'))));
    rerender({ loja: 6, ids: [70] });
    expect(result.current).toEqual({});
    await waitFor(() => expect(result.current).toEqual({}));
  });
});
