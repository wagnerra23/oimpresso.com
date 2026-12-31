// Essentials — a tarefa ligada a uma Ordem de Serviço, no formulário.
//
// Cobre UC-ETDC-08 e UC-ETDE-05.
// Comando: npx vitest run tests/js/essentials-os-da-tarefa.test.tsx

import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import OsDaTarefa, { type OsLigada } from '@/Pages/Essentials/_components/OsDaTarefa';

const os = (id: number, numero: string, cliente: string | null): OsLigada => ({ tipo: 'cv', id, numero, cliente, href: `/comunicacao-visual/ordens/${id}` });
const ordens = [os(1, 'OS-100', 'Padaria Pão Dourado'), os(2, 'OS-200', 'Clínica Sorriso')];

describe('UC-ETDC-08 escolher a OS no formulário', () => {
  it('UC-ETDC-08 busca pelo cliente sem acento e devolve a OS escolhida', () => {
    const onChange = vi.fn();
    render(<OsDaTarefa ordens={ordens} escolhida={null} onChange={onChange} />);
    fireEvent.change(screen.getByRole('combobox', { name: 'Buscar Ordem de Serviço' }), { target: { value: 'clinica' } });
    expect(screen.queryByText(/OS-100/)).toBeNull();
    fireEvent.click(screen.getByText('OS-200 · Clínica Sorriso'));
    expect(onChange).toHaveBeenCalledWith(ordens[1]);
  });

  it('UC-ETDC-08 empresa sem OS em aberto não vê o campo', () => {
    const { container } = render(<OsDaTarefa ordens={[]} escolhida={null} onChange={vi.fn()} />);
    expect(container.textContent).toBe('');
  });
});

describe('UC-ETDE-05 a OS já ligada na edição', () => {
  it('UC-ETDE-05 OS concluída, fora da lista de abertas, continua escolhida e pode ser desligada', () => {
    const onChange = vi.fn();
    render(<OsDaTarefa ordens={[]} escolhida={os(9, 'OS-900', null)} onChange={onChange} />);
    expect(screen.getByText('OS-900')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: /Desligar da OS/ }));
    expect(onChange).toHaveBeenCalledWith(null);
  });

  it('UC-ETDE-05 OS que a pessoa não vê aparece como ligada, sem botão para mexer', () => {
    render(<OsDaTarefa ordens={ordens} escolhida={null} oculta onChange={vi.fn()} />);
    expect(screen.getByText(/A ligação continua ao salvar/)).toBeTruthy();
    expect(screen.queryByRole('button')).toBeNull();
    expect(screen.queryByRole('combobox')).toBeNull();
  });
});
