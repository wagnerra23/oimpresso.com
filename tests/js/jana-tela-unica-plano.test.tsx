// UC-JUNICA-49 — Ajustes › Plano da tela única da Jana (resources/js/Pages/Jana/TelaUnica.casos.md).
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import PlanoDaJana from '@/Pages/Jana/_components/unica/PlanoDaJana';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));
vi.mock('@inertiajs/react', () => ({ usePage: () => pagina }));

describe('UC-JUNICA-49 · Ajustes › Plano', () => {
  afterEach(cleanup);
  beforeEach(() => {
    pagina.props = { jana: { pro: false } };
  });

  it('UC-JUNICA-49 · sem o Pro no pacote: plano básico, uso do mês e o que fica no Pro', () => {
    render(<PlanoDaJana uso={{ respostas: 1234 }} />);

    expect(screen.getByText('Jana no seu plano')).toBeTruthy();
    expect(screen.getByTestId('jana-plano-respostas').textContent).toBe('1.234');
    expect(screen.getByText('Escreve e manda cobrança, lembrete e recado')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Conhecer o Jana Pro' })).toBeTruthy();
  });

  it('UC-JUNICA-49 · o comparativo abre ali mesmo e "Agora não" volta', () => {
    render(<PlanoDaJana uso={{ respostas: 3 }} />);
    fireEvent.click(screen.getByRole('button', { name: 'Conhecer o Jana Pro' }));

    const comp = screen.getByTestId('jana-plano-comparativo');
    expect(within(comp).getByRole('columnheader', { name: 'No seu plano' })).toBeTruthy();
    expect(within(comp).getByRole('columnheader', { name: 'Jana Pro' })).toBeTruthy();
    expect(within(comp).getAllByRole('row')).toHaveLength(7);
    expect(within(comp).getByText('Do seu pacote')).toBeTruthy();
    expect(within(comp).getByText('a empresa toda')).toBeTruthy();

    fireEvent.click(within(comp).getByRole('button', { name: 'Agora não' }));
    expect(screen.queryByTestId('jana-plano-comparativo')).toBeNull();
    expect(screen.getByRole('button', { name: 'Conhecer o Jana Pro' })).toBeTruthy();
  });

  it('UC-JUNICA-49 · não promete o que o sistema não tem: sem teste grátis, sem franquia', () => {
    render(<PlanoDaJana uso={{ respostas: 3 }} />);
    fireEvent.click(screen.getByRole('button', { name: 'Conhecer o Jana Pro' }));

    expect(screen.queryByRole('button', { name: /grátis/i })).toBeNull();
    expect(screen.queryByText(/1\.000/)).toBeNull();
    expect(screen.queryByText(/100 por mês/)).toBeNull();
  });

  it('UC-JUNICA-49 · com o Pro no pacote: diz Jana Pro e não oferece o Pro de novo', () => {
    pagina.props = { jana: { pro: true } };
    render(<PlanoDaJana uso={{ respostas: 0 }} />);

    expect(screen.getAllByText('Jana Pro').length).toBeGreaterThan(0);
    expect(screen.queryByText('Jana no seu plano')).toBeNull();
    expect(screen.queryByRole('button', { name: 'Conhecer o Jana Pro' })).toBeNull();
  });

  it('UC-JUNICA-49 · enquanto o uso chega, não mostra número', () => {
    render(<PlanoDaJana />);

    expect(screen.queryByTestId('jana-plano-respostas')).toBeNull();
  });
});
