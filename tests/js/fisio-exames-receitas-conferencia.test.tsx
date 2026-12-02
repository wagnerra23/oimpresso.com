// Exames e receitas do Fisio — conferência da transcrição e medicamentos em uso (US-FISIO-063).
// Casos: memory/requisitos/Fisio/_telas/exames-e-receitas.casos.md (UC-FER-22, UC-FER-24, UC-FER-25).
// O que NÃO prova: a normalização no servidor (Pest: TranscricaoNormalizacaoTest e
// FisioTranscricaoDocumentoTest) nem o visual medido (px, cores) — jsdom não resolve CSS.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn() } }));

import ExamesReceitas, { type DocumentoFicha } from '../../Modules/Fisio/Resources/js/Pages/Fisio/_components/ExamesReceitas';
import MedicamentosEmUso, { type Medicamento } from '../../Modules/Fisio/Resources/js/Pages/Fisio/_components/MedicamentosEmUso';

const TIPOS = { receita: 'Receita', exame_imagem: 'Exame de imagem' };

const receita = (id: number, extra: Partial<DocumentoFicha> = {}): DocumentoFicha => ({
  id, tipo: 'receita', data_documento: null, observacao: null, origem: 'clinica', status: 'prontuario', formato: 'foto',
  url: `/fisio/documentos/${id}/arquivo`, anexado_por: 'Profissional fictício', anexado_em: '2026-12-02', transcrevivel: true,
  transcricao: {
    id: id * 10, status: 'pendente', confirmado: null, corrigidos: [], conferido_por: null, conferido_em: null,
    sugestao: { data: null, medico: 'Dra. Fixture', crm: 'null', medicamentos: [{ nome: 'Pregabalina', dose: 'null', frequencia: 'None' }] },
  },
  ...extra,
});

const med = (extra: Partial<Medicamento> = {}): Medicamento => ({
  id: 1, nome: 'Dipirona', dose: '1 g', frequencia: 'se dor', desde: null, ate: null, em_uso: true,
  origem: 'manual', documento_id: null, conferido_por: null, conferido: false, ...extra,
});

afterEach(() => cleanup());

describe('Exames e receitas · conferência', () => {
  it('UC-FER-24 · aviso "N receitas para conferir" e conferências recolhidas, uma aberta por vez, com a miniatura ao lado', () => {
    render(<ExamesReceitas pacienteId={3} tipos={TIPOS} documentos={[receita(1), receita(2)]} medicamentos={[]} podeEditar transcricaoIa />);

    expect(screen.getByRole('status').textContent).toContain('2 receitas para conferir');
    expect(document.querySelectorAll('[data-contract="fisio-transcricao-conferir"]')).toHaveLength(0);

    const botoes = screen.getAllByRole('button', { name: 'Conferir transcrição da receita' });
    fireEvent.click(botoes[0]);
    expect(document.querySelectorAll('[data-contract="fisio-transcricao-conferir"]')).toHaveLength(1);
    expect(document.querySelectorAll('[data-contract="fisio-transcricao-miniatura"]')).toHaveLength(1);

    fireEvent.click(screen.getByRole('button', { name: 'Conferir transcrição da receita' })); // a segunda
    expect(document.querySelectorAll('[data-contract="fisio-transcricao-conferir"]')).toHaveLength(1);
    expect(document.getElementById('conferir-2')).not.toBeNull();
    expect(document.getElementById('conferir-1')).toBeNull();
  });

  it('UC-FER-22 · a sugestão com o texto "null" ou "None" aparece como campo vazio, nunca "null"', () => {
    render(<ExamesReceitas pacienteId={3} tipos={TIPOS} documentos={[receita(1)]} medicamentos={[]} podeEditar transcricaoIa />);
    fireEvent.click(screen.getByRole('button', { name: 'Conferir a primeira' }));

    const caixa = document.querySelector('[data-contract="fisio-transcricao-conferir"]') as HTMLElement;
    const valores = Array.from(caixa.querySelectorAll('input')).map((i) => (i as HTMLInputElement).value);
    expect(valores).not.toContain('null');
    expect(valores).not.toContain('None');
    expect((within(caixa).getByLabelText('Dose') as HTMLInputElement).value).toBe('');
    expect((within(caixa).getByLabelText('Medicamento') as HTMLInputElement).value).toBe('Pregabalina');
  });
});

describe('Medicamentos em uso', () => {
  it('UC-FER-25 · origem diz "não conferido" ou "Conferido"; ações ficam num menu ⋯ por linha', () => {
    render(
      <MedicamentosEmUso pacienteId={3} podeEditar medicamentos={[
        med(),
        med({ id: 2, nome: 'Pregabalina', dose: 'null', origem: 'transcricao', documento_id: 9, conferido_por: 'Dra. Fixture', conferido: true }),
      ]} receitas={{ 9: '2026-11-03' }} />,
    );

    expect(screen.getByText('Lançado pela clínica/paciente (não conferido)')).toBeTruthy();
    expect(screen.getByText('Receita de 03/11/2026 · Conferido por Dra. Fixture')).toBeTruthy();
    expect(screen.queryByText('Digitado')).toBeNull();
    expect(screen.queryByText('null')).toBeNull();

    expect(screen.queryByRole('button', { name: 'Encerrar hoje' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Tirar da lista' })).toBeNull();
    expect(screen.getAllByRole('button', { name: /^Ações de / })).toHaveLength(2);
  });
});
