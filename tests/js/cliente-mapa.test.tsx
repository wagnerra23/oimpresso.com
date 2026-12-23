// UC-CMAP-03 e UC-CMAP-04 (Cliente/Map.casos.md): a busca é do servidor e a lista avisa que é parcial.
import { describe, it, expect, afterEach, beforeEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, act } from '@testing-library/react';

const get = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { get } }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: unknown }) => children }));
import ClienteMap from '@/Pages/Cliente/Map';

const com = { id: 1, name: 'Ana', position: '-27.5, -48.5', city: 'Florianópolis', state: 'SC', mobile: null };
const sem = { id: 2, name: 'Bruno', position: null, city: null, state: null, mobile: null };
const TOTAIS = { com_posicao: 1, todos: 13111, encontrados: 13111 };
const tela = (p = {}) => <ClienteMap contacts={[com]} all_contacts={[com, sem]} totais={TOTAIS} busca="" {...p} />;

beforeEach(() => { vi.useFakeTimers(); get.mockClear(); });
afterEach(() => { cleanup(); vi.useRealTimers(); });

describe('Mapa de clientes', () => {
  it('UC-CMAP-03 · diz quantos ficaram fora da lista, e só quando ficaram', () => {
    const { rerender } = render(tela());
    expect(screen.getByRole('status').textContent).toContain('Mostrando 2 de 13.111');
    rerender(tela({ totais: { ...TOTAIS, encontrados: 2 } }));
    expect(screen.queryByRole('status')).toBeNull();
  });

  it('UC-CMAP-03 · a busca vai ao servidor uma vez, depois que a pessoa para de digitar', () => {
    render(tela());
    const campo = screen.getByLabelText('Buscar cliente ou cidade');
    fireEvent.change(campo, { target: { value: 'Tu' } });
    fireEvent.change(campo, { target: { value: 'Tubarão' } });
    expect(get).not.toHaveBeenCalled();
    act(() => { vi.advanceTimersByTime(300); });
    expect(get).toHaveBeenCalledTimes(1);
    expect(get.mock.calls[0]?.slice(0, 2)).toEqual(['/contacts/map', { q: 'Tubarão' }]);
  });

  it('UC-CMAP-04 · cliente sem posição pode ser escolhido e a tela explica por que o mapa não abre', () => {
    render(tela());
    expect(screen.getByTitle('Mapa de Ana')).toBeTruthy();
    const linha = screen.getByRole('button', { name: /Bruno/ });
    expect(linha.textContent).toContain('Sem posição');
    fireEvent.click(linha);
    expect(linha.getAttribute('aria-current')).toBe('true');
    expect(screen.getByText('Cliente sem posição registrada')).toBeTruthy();
    expect(screen.queryByTitle(/Mapa de/)).toBeNull();
  });

  it('UC-CMAP-04 · o cliente aberto continua no mapa quando a busca troca a lista', () => {
    const { rerender } = render(tela());
    rerender(tela({ all_contacts: [sem], busca: 'Bruno' }));
    expect(screen.getByTitle('Mapa de Ana')).toBeTruthy();
  });
});
