/**
 * Captação · prazos e rótulos das telas de projeto (ADR 0470 · UC-CAPTP-11, UC-CAPTG-08).
 * O servidor manda o próximo prazo em dias (negativo = vencido); a tela só escreve o texto.
 */
import { describe, expect, it } from 'vitest';
import { dataBr, moedaBr, textoPrazo, ROTULO_TIPO, ROTULO_INSTRUMENTO } from '../../Modules/Captacao/Resources/js/Pages/Captacao/_components/rotulos';

describe('Captação · rótulos do projeto', () => {
  it('UC-CAPTP-11 · o texto do prazo diz vencido, hoje ou em N dias', () => {
    expect(textoPrazo({ data: '2026-12-05', rotulo: 'Inscrição no edital', dias: 3, urgente: true })).toBe('vence em 3 dias');
    expect(textoPrazo({ data: '2026-12-02', rotulo: 'Etapa do cronograma', dias: 0, urgente: true })).toBe('vence hoje');
    expect(textoPrazo({ data: '2026-11-30', rotulo: 'Etapa do cronograma', dias: -2, urgente: true })).toBe('venceu há 2 dias');
    expect(textoPrazo({ data: '2026-12-03', rotulo: 'Etapa do cronograma', dias: 1, urgente: true })).toBe('vence em 1 dia');
  });

  it('UC-CAPTP-10 · chamamento público e os três instrumentos do MROSC têm rótulo', () => {
    expect(ROTULO_TIPO.chamamento_mrosc).toBe('Chamamento público (MROSC)');
    expect(Object.keys(ROTULO_INSTRUMENTO)).toEqual(['termo_fomento', 'termo_colaboracao', 'acordo_cooperacao']);
  });

  it('data e moeda saem em pt-BR; vazio vira travessão', () => {
    expect(dataBr('2027-02-10')).toBe('10/02/2027');
    expect(dataBr(null)).toBe('—');
    expect(moedaBr(null)).toBe('—');
    expect(moedaBr(48000)).toContain('48.000,00');
  });
});