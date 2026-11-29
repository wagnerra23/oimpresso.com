/**
 * Questionários de fibromialgia na ficha (etapa 07, P-03 · UC-FPS-41 em
 * Modules/Fisio/Resources/js/Pages/Fisio/Pacientes/Show.casos.md).
 *
 * Âncora: ADR 0458 D7 (US-DFIB-014) — o Fisio só registra as respostas do ACR 2016: sem soma, sem
 * limiar e sem conclusão. A verificação do critério é SaMD classe II e mora no Modules/DiagnosticoFibro.
 * Aqui se confere que a ficha não mostra WPI, SSS nem "Critérios ACR 2016", mesmo se um payload antigo
 * ainda trouxer esses números.
 */
import { describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  useForm: () => ({ data: {}, setData: vi.fn(), post: vi.fn(), errors: {}, processing: false, transform: vi.fn(), reset: vi.fn(), clearErrors: vi.fn() }),
}));

import { HistoricoQuestionarios, type Instrumento, type RespostaQuestionario } from '../../Modules/Fisio/Resources/js/Pages/Fisio/_components/Questionarios';

const acr: Instrumento = {
  codigo: 'acr2016', nome: 'ACR 2016 — áreas com dor e sintomas (registro das respostas)', tipo: 'acr2016', itens: [], faixa_item: [0, 3],
  pontuacao: 'nenhuma no Fisio', faixa_escore: null, direcao: null, versao: 'acr2016-fsq-brasil-2020',
  texto_pendente: true, referencias: [],
};

const resposta = (score: number | null, detalhe: Record<string, number>): RespostaQuestionario => ({
  id: 1, instrumento: 'acr2016', versao: 'acr2016-fsq-brasil-2020', score, detalhe, answered_at: '2026-11-11T10:00:00-03:00',
});

describe('HistoricoQuestionarios · ACR 2016 só registrado', () => {
  it('UC-FPS-41 · mostra que as respostas foram registradas, com a versão, sem pontuação', () => {
    render(<HistoricoQuestionarios instrumentos={[acr]} respostas={[resposta(null, {})]} />);

    expect(document.querySelector('[data-contract="fisio-questionario-so-registro"]')?.textContent).toBe('Respostas registradas, sem pontuação');
    expect(screen.getByText(/acr2016-fsq-brasil-2020/)).toBeTruthy();
    expect(document.body.textContent).not.toContain('Critérios ACR 2016');
  });

  it('UC-FPS-41 · payload antigo com WPI, SSS e critérios não aparece na ficha', () => {
    render(<HistoricoQuestionarios instrumentos={[acr]} respostas={[resposta(12, {
      wpi: 7, sss: 5, regioes_com_dor: 5, criterio_wpi_sss: 1, dor_generalizada: 1, sintomas_3_meses: 1, criterios_acr2016_atendidos: 1,
    })]} />);

    const texto = document.body.textContent ?? '';
    expect(texto).not.toContain('WPI');
    expect(texto).not.toContain('SSS');
    expect(texto).not.toContain('Regiões com dor');
    expect(texto).not.toContain('Critérios ACR 2016');
    expect(document.querySelector('[data-contract="fisio-acr2016-criterios"]')).toBeNull();
  });
});
