// @covers-us US-FISIO-074
/**
 * Portal do paciente no padrão premium (US-FISIO-074) — as telas Hoje e Progresso com a forma do
 * protótipo, sem mudar o que o paciente marca nem o que o servidor manda.
 *
 * Âncora: prototipo-ui/cowork/Wagner/prototipos/fisio/PacienteHoje.dc.html e PacienteProgresso.dc.html;
 * UC-FPP-25 (Hoje mostra dose e o jogo), UC-FPP-68 (ritmo: só dias cumpridos, nunca dor) e
 * UC-FPP-20 (sem série de dor). Props escritas à mão na forma do PortalController@show.
 */
import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

import { TelaHoje } from '../../Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Hoje';
import { TelaProgresso } from '../../Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Progresso';

const item = (id: number, nome: string, extra = {}) => ({
  id, nome, passos: [], cuidados: [], sets: 2, reps: 10, hold_s: null, times_per_day: 1, notes: null, ...extra,
});
const jogo = { xp: 2120, nivel: 8, xp_no_nivel: 1120, xp_para_proximo: 680, sequencia: 13, em_pausa: false, dias_cumpridos: 27 };
const ritmo = {
  meta: 5,
  semana: (['feito', 'hoje', 'futuro', 'futuro', 'futuro', 'futuro', 'futuro'] as const).map((estado, i) => ({ dia: `2026-12-${String(i + 1).padStart(2, '0')}`, estado })),
  semanas: [3, 4, 4, 5, 5, 4, 1].map((dias, i) => ({ inicio: `2026-10-${String(19 + i).padStart(2, '0')}`, dias })),
};

describe('portal do paciente · padrão premium', () => {
  it('UC-FPP-25 · Hoje destaca o próximo exercício com a dose e marcar feito avança a lista', () => {
    const onVezes = vi.fn();
    render(
      <TelaHoje itens={[item(1, 'Gato-camelo'), item(2, 'Perdigueiro', { sets: 3, reps: 8, hold_s: 5, notes: 'Quadril parado.' })]}
        jogo={jogo} vezes={{ 1: 1 }} onVezes={onVezes} registradoHoje={false} temCrise={false}
        onCheckin={() => {}} onCrise={() => {}} ritmo={ritmo} />,
    );

    const proximo = screen.getByLabelText(/Próximo/).closest('section') as HTMLElement;
    expect(proximo.textContent).toContain('Perdigueiro');
    expect(proximo.textContent).toContain('3×8 · segurar 5s');
    expect(proximo.textContent).toContain('Quadril parado.');
    fireEvent.click(screen.getByRole('button', { name: /Marcar como feito/ }));
    expect(onVezes).toHaveBeenCalledWith(2, 1);
    expect(screen.getByText(/1 de 2/)).toBeTruthy();
    expect(screen.queryByRole('button', { name: /Hoje estou em crise/ })).toBeNull();
  });

  it('UC-FPP-68 · semana do Hoje e barras do Progresso mostram só dias cumpridos, contra a meta', () => {
    render(
      <TelaHoje itens={[]} jogo={jogo} vezes={{}} onVezes={() => {}} registradoHoje={false} temCrise
        onCheckin={() => {}} onCrise={() => {}} ritmo={ritmo} />,
    );
    expect(screen.getByLabelText('Esta semana: 1 dia cumprido')).toBeTruthy();
    expect(screen.getByText('Seu programa ainda não começou')).toBeTruthy();

    render(
      <TelaProgresso token="t" jogo={jogo} ritmo={ritmo} laudos={[]} baixarHistorico={false}
        podeEnviarDocumento={false} onEnviarDocumento={() => {}} />,
    );
    expect(screen.getByText('meta 5')).toBeTruthy();
    expect(screen.getAllByLabelText(/dias? cumpridos?$/)).toHaveLength(8); // 7 semanas + a semana do Hoje
    expect(document.body.textContent).not.toMatch(/dor\b/i);
  });
});
