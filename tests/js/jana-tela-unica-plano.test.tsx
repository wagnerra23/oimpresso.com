// UC-JUNICA-49 — Ajustes › Plano da tela única da Jana (resources/js/Pages/Jana/TelaUnica.casos.md).
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import PlanoDaJana, { type UsoDaIa } from '@/Pages/Jana/_components/unica/PlanoDaJana';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));
vi.mock('@inertiajs/react', () => ({ usePage: () => pagina }));

// Números diferentes dos do protótipo de propósito: prova que a tela usa os do servidor.
const uso = (respostas: number, trabalhosLongos = 0): UsoDaIa => ({
  respostas,
  trabalhosLongos,
  franquia: { respostas: 2000, trabalhosLongos: 150 },
});

describe('UC-JUNICA-49 · Ajustes › Plano', () => {
  afterEach(cleanup);
  beforeEach(() => {
    pagina.props = { jana: { pro: false } };
  });

  it('UC-JUNICA-49 · sem o Pro no pacote: plano básico, uso do mês e o que fica no Pro', () => {
    render(<PlanoDaJana uso={uso(1234)} />);

    expect(screen.getByText('Jana no seu plano')).toBeTruthy();
    expect(screen.getByTestId('jana-plano-respostas').textContent).toBe('1.234');
    expect(screen.getByText('Escreve e manda cobrança, lembrete e recado')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Conhecer o Jana Pro' })).toBeTruthy();
  });

  it('UC-JUNICA-49 · o comparativo abre ali mesmo, com a franquia do servidor, e "Agora não" volta', () => {
    render(<PlanoDaJana uso={uso(3)} />);
    fireEvent.click(screen.getByRole('button', { name: 'Conhecer o Jana Pro' }));

    const comp = screen.getByTestId('jana-plano-comparativo');
    expect(within(comp).getByRole('columnheader', { name: 'No seu plano' })).toBeTruthy();
    expect(within(comp).getByRole('columnheader', { name: 'Jana Pro' })).toBeTruthy();
    expect(within(comp).getAllByRole('row')).toHaveLength(7);
    expect(within(comp).getByText('Trabalhos longos (150 por mês)')).toBeTruthy();
    expect(within(comp).getByText('Do seu pacote')).toBeTruthy();
    expect(within(comp).getByText('a empresa toda')).toBeTruthy();
    expect(within(comp).getByText('2.000')).toBeTruthy();

    fireEvent.click(within(comp).getByRole('button', { name: 'Agora não' }));
    expect(screen.queryByTestId('jana-plano-comparativo')).toBeNull();
    expect(screen.getByRole('button', { name: 'Conhecer o Jana Pro' })).toBeTruthy();
  });

  it('UC-JUNICA-49 · sem teste grátis e sem franquia escrita na tela', () => {
    render(<PlanoDaJana uso={uso(3)} />);
    fireEvent.click(screen.getByRole('button', { name: 'Conhecer o Jana Pro' }));

    expect(screen.queryByRole('button', { name: /grátis/i })).toBeNull();
    expect(screen.queryByText(/1\.000/)).toBeNull();
    expect(screen.queryByText(/100 por mês/)).toBeNull();
  });

  it('UC-JUNICA-49 · com o Pro no pacote: uso contra a franquia e sem oferecer o Pro de novo', () => {
    pagina.props = { jana: { pro: true } };
    render(<PlanoDaJana uso={uso(412, 63)} />);

    expect(screen.getAllByText('Jana Pro').length).toBeGreaterThan(0);
    expect(screen.getByTestId('jana-plano-respostas').textContent).toBe('412 de 2.000');
    expect(screen.getByTestId('jana-plano-trabalhos-longos').textContent).toBe('63 de 150');
    expect(screen.queryByText('Jana no seu plano')).toBeNull();
    expect(screen.queryByRole('button', { name: 'Conhecer o Jana Pro' })).toBeNull();
  });

  it('UC-JUNICA-49 · sem o Pro, o contador de trabalhos longos não aparece (é recurso do Pro)', () => {
    render(<PlanoDaJana uso={uso(5, 2)} />);

    expect(screen.queryByTestId('jana-plano-trabalhos-longos')).toBeNull();
  });

  it('UC-JUNICA-49 · enquanto o uso chega, não mostra número', () => {
    render(<PlanoDaJana />);

    expect(screen.queryByTestId('jana-plano-respostas')).toBeNull();
  });
});
