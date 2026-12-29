// UC-FUNI-44 · a gaveta de lançamento abre com a competência no mês de hoje e envia o mês escolhido.
//
// A mordida: tirar `competencia_mes` do que a gaveta envia derruba o segundo caso.
// NÃO prova o valor na DRE: isso é do Pest (`CompetenciaNoLancamentoContratoTest`).
//
// Comando: npx vitest run tests/js/financeiro-competencia-no-lancamento.test.tsx

import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import { HOJE, noiteEmBrasilia, ultimoEnvio } from './apoio/noite-em-brasilia';

vi.mock('@inertiajs/react', async () => (await import('./apoio/noite-em-brasilia')).inertiaFalso());

import { TituloCreateSheet } from '@/Pages/Financeiro/Unificado/_components/TituloCreateSheet';

describe('UC-FUNI-44 · competência no lançamento', () => {
  noiteEmBrasilia('UC-FUNI-44');

  it('UC-FUNI-44 abre no mês de hoje e envia o mês escolhido', () => {
    render(<TituloCreateSheet open onClose={() => {}} tipo="pagar" categorias={[]} planos={[]} />);
    const mes = screen.getByLabelText('Competência') as HTMLInputElement;
    expect(mes.value).toBe(HOJE.slice(0, 7));
    fireEvent.change(mes, { target: { value: '2026-03' } });
    fireEvent.change(screen.getByLabelText(/Valor \(R\$\)/), { target: { value: '1200' } });
    fireEvent.click(screen.getByRole('button', { name: 'Criar conta a pagar' }));
    expect(ultimoEnvio()?.dados.competencia_mes).toBe('2026-03');
  });
});
