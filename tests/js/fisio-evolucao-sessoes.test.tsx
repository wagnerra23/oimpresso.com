/**
 * Aba Evolução da ficha — grade "Sessões em casa" e números (UC-FPS-47 · UC-FPS-48 · Show.casos.md).
 *
 * Âncora: protótipo `Evolucao.dc.html` e o payload `evolucao` do servidor (`ate`, `itens_programa`,
 * provados em FisioFichaPremiumTest). Aqui só a tela: desenha os 30 dias, separa completo de parcial
 * pelo tamanho do programa e escreve a diferença do questionário sem juízo.
 */
import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import EvolucaoPaciente, { type Evolucao } from '../../Modules/Fisio/Resources/js/Pages/Fisio/_components/EvolucaoPaciente';

const base: Evolucao = {
  dias: 30,
  ate: '2026-10-14',
  adesao_7d: 67,
  sessions_per_week: 3,
  itens_programa: 2,
  pontos: [
    { date: '2026-10-12', pain: 5, feitos: 2, red_flags: [] },
    { date: '2026-10-13', pain: 4, feitos: 1, red_flags: ['febre'] },
  ],
};

describe('Sessões em casa (aba Evolução)', () => {
  it('UC-FPS-47 · desenha os 30 dias da janela: completo, parcial e sem registro, com o alerta marcado', () => {
    render(<EvolucaoPaciente evolucao={base} serieDor={[{ date: '2026-10-12', pain: 5 }, { date: '2026-10-13', pain: 4 }]} />);
    const grade = document.querySelector('[data-contract="fisio-evolucao-sessoes"] ol');
    expect(grade?.children).toHaveLength(30);
    expect(screen.getByLabelText('12/10: todos os exercícios')).toBeTruthy();
    expect(screen.getByLabelText('13/10: parte dos exercícios, sinal de alerta')).toBeTruthy();
    expect(screen.getByLabelText('14/10: sem registro')).toBeTruthy();
    expect(screen.getByLabelText('15/09: sem registro')).toBeTruthy();
  });

  it('UC-FPS-48 · a diferença do questionário sai neutra ("−6 pontos"), sem dizer que melhorou', () => {
    render(
      <EvolucaoPaciente
        evolucao={base}
        serieDor={[]}
        coluna={{
          avaliacao: [{ instrumento: 'RMDQ', rotulo: 'Roland-Morris (RMDQ)', escore: '6', maximo: 24, variacao: -6, respondido_em: '2026-10-13' }],
          dor_casa: null, pacote: null, proxima: null, diario: [], historico: [],
        }}
      />,
    );
    const caixa = document.querySelector('[data-contract="fisio-evolucao-questionario"]');
    expect(caixa?.textContent).toContain('6/24');
    expect(caixa?.textContent).toContain('−6 pontos');
    expect(document.body.textContent).not.toMatch(/melhor/i);
  });
});
